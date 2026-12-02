<?php

namespace MediaWiki\Extension\SemanticSchemas\Generator;

use InvalidArgumentException;
use MediaWiki\Extension\SemanticSchemas\Schema\CategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\EffectiveCategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\FieldModel;
use MediaWiki\Extension\SemanticSchemas\Schema\InheritanceResolver;
use MediaWiki\Extension\SemanticSchemas\Schema\PropertyModel;
use MediaWiki\Extension\SemanticSchemas\Store\PageCreator;
use MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore;
use MediaWiki\Extension\SemanticSchemas\Util\Constants;
use MediaWiki\Extension\SemanticSchemas\Util\NamingHelper;
use MediaWiki\Language\Language;
use MediaWiki\Title\Title;

/**
 * Generates core templates for proper Semantic MediaWiki functioning.
 *
 * Responsibilities:
 *   - Semantic template: Template:<Category>/semantic (stores data via #set)
 *   - Dispatcher template: Template:<Category> (coordinates form, storage, and display)
 *   - Display template: Template:<Category>/display (shows the data; users may customize it)
 *   - Subobject templates: Template:<Name>/subobject (for nested data via #subobject)
 */
class TemplateGenerator {

	/**
	 * Marks a display template that regeneration may overwrite. Removing it
	 * from the page marks the template as customized.
	 */
	public const DISPLAY_MARKER =
		'<!-- SemanticSchemas:auto-regenerate - Remove this line to prevent automatic updates -->';

	private PageCreator $pageCreator;
	private WikiPropertyStore $propertyStore;
	private Language $language;

	public function __construct(
		PageCreator $pageCreator,
		WikiPropertyStore $propertyStore,
		Language $language
	) {
		$this->pageCreator = $pageCreator;
		$this->propertyStore = $propertyStore;
		$this->language = $language;
	}

	/* =====================================================================
	 * PROPERTY VALUE EXPRESSION HELPER
	 * ===================================================================== */

	/**
	 * Generate the property line for a semantic template's #set block.
	 *
	 * For Page-type properties with allowedNamespace, this adds the namespace
	 * prefix to ensure SMW correctly interprets values as page references.
	 *
	 * This is necessary because Page Forms autocomplete returns bare page names
	 * without namespace prefixes (e.g. "MyPage" instead of "Project:MyPage").
	 * The template must re-add the prefix so SMW stores the fully qualified
	 * page reference.
	 *
	 * @param string $propertyName The SMW property name
	 * @param string $param The template parameter name
	 * @return string The wikitext for the property line
	 */
	private function generatePropertyLine( string $propertyName, string $param ): string {
		$propModel = $this->propertyStore->readProperty( $propertyName );

		// Default: simple property = value
		if ( !$propModel instanceof PropertyModel ) {
			return ' | ' . $propertyName . ' = {{{' . $param . '|}}}';
		}

		$allowedNamespace = $propModel->getAllowedNamespace();

		// Non-Page or no namespace restriction: simple assignment
		if ( !$propModel->isPageType() || $allowedNamespace === null || $allowedNamespace === '' ) {
			if ( $propModel->allowsMultipleValues() ) {
				return ' | ' . $propertyName . ' = {{{' . $param . '|}}} |+sep=,';
			}
			return ' | ' . $propertyName . ' = {{{' . $param . '|}}}';
		}

		if ( $propModel->allowsMultipleValues() ) {
			// Multi-value Page property with namespace: prefix each value via #arraymap.
			// Only add namespace when the value has none (FULLPAGENAME == PAGENAME).
			return ' | ' . $propertyName . ' = {{#arraymap:{{{' . $param .
				'|}}}|,|@@item@@|{{#ifeq:{{FULLPAGENAME:@@item@@}}|{{PAGENAME:@@item@@}}|'
				. $allowedNamespace . ':}}@@item@@|,}} |+sep=,';
		}

		// Single value: add namespace only when the value has none.
		// If the user typed a namespace explicitly, preserve it as-is.
		return ' | ' . $propertyName . ' = {{#if:{{{' . $param . '|}}}|'
			. '{{#ifeq:{{FULLPAGENAME:{{{' . $param . '|}}}}}|{{PAGENAME:{{{' . $param . '|}}}}}'
			. '|' . $allowedNamespace . ':}}{{{' . $param . '|}}}|}}';
	}

	/* =====================================================================
	 * SEMANTIC TEMPLATE  (Template:<Category>/semantic)
	 * ===================================================================== */

	/**
	 * Generate content for the semantic template.
	 *
	 * Each semantic template calls its direct parents' semantic templates
	 * (forwarding effective props) and stores its own properties via #set.
	 *
	 * @param CategoryModel $category The raw (own-properties-only) category
	 * @param array<string,EffectiveCategoryModel> $parentEffectives Parent name → effective model
	 * @return string
	 */
	public function generateSemanticTemplate(
		CategoryModel $category,
		array $parentEffectives = []
	): string {
		$name = trim( $category->getName() );
		if ( $name === '' ) {
			throw new InvalidArgumentException( "Category name cannot be empty" );
		}

		$fields = $category->getPropertyFields();
		self::sortFieldsByName( $fields );

		$out = [];
		$out[] = '<noinclude>';
		$out[] = '<!-- AUTO-GENERATED by SemanticSchemas - DO NOT EDIT MANUALLY -->';
		$out[] = 'Semantic template for Category:' . $name;
		// Strip-newline wrap: each parser-function/template call below is bracketed
		// with HTML strip comments (<!--\n-->) so the source's structural newlines
		// don't leak into the page when transcluded. Without this, the inheritance
		// chain (e.g. Meeting -> Event -> Activity) accumulates one blank line per
		// level above any visible content on every page in that category.
		$out[] = '</noinclude><includeonly><!--';

		/* Embed parent semantic templates */
		foreach ( $parentEffectives as $parentName => $parentEffective ) {
			$parentFields = $parentEffective->getPropertyFields();
			self::sortFieldsByName( $parentFields );
			$callLines = $this->generateTemplateCall( $parentName . '/semantic', $parentFields );
			$callLines[0] = '-->' . $callLines[0];
			$callLines[count( $callLines ) - 1] .= '<!--';
			$out = array_merge( $out, $callLines );
		}

		/* Own property storage */
		$out[] = '-->{{#set:';

		foreach ( $fields as $field ) {
			$out[] = $this->generatePropertyLine(
				$field->getName(), $field->getParameterName()
			);
		}

		$out[] = '}}<!--';

		$out[] = '--></includeonly>';

		return implode( "\n", $out );
	}

	/* =====================================================================
	 * DISPATCHER TEMPLATE (Template:<Category>)
	 * ===================================================================== */

	/**
	 * Generate a template call with property parameter passthrough.
	 *
	 * @param string $templateName Template name to call
	 * @param FieldModel[] $fields
	 * @return array Lines of wikitext
	 */
	private function generateTemplateCall( string $templateName, array $fields ): array {
		$out = [];
		$out[] = '{{' . $templateName;
		foreach ( $fields as $field ) {
			$param = $field->getParameterName();
			$out[] = ' | ' . $param . ' = {{{' . $param . '|}}}';
		}
		$out[] = '}}';
		return $out;
	}

	/**
	 * Generate content for the dispatcher template.
	 *
	 * The dispatcher sets the page's default form, stores the page's data
	 * through `<Category>/semantic`, shows it through the category's display
	 * template (see getDisplayTemplateName), lists the page's subobjects,
	 * and adds the page to the category.
	 *
	 * @param EffectiveCategoryModel $effective The fully merged category
	 * @param InheritanceResolver $resolver Resolves the categories of this
	 *        category's subobject fields
	 * @return string
	 */
	public function generateDispatcherTemplate(
		EffectiveCategoryModel $effective,
		InheritanceResolver $resolver
	): string {
		$name = trim( $effective->getName() );
		if ( $name === '' ) {
			throw new InvalidArgumentException( "Category name cannot be empty" );
		}

		$allFields = $effective->getPropertyFields();
		self::sortFieldsByName( $allFields );

		$out = [];
		$out[] = '<noinclude>';
		$out[] = '<!-- AUTO-GENERATED by SemanticSchemas - DO NOT EDIT MANUALLY -->';
		$out[] = 'Dispatcher template for Category:' . $name;
		$out[] = '</noinclude><includeonly>{{#default_form:' . $name . '}}';

		$out = array_merge( $out, $this->generateTemplateCall( $name . '/semantic', $allFields ) );

		$display = self::getDisplayTemplateName( $effective );
		if ( $display !== null ) {
			$out = array_merge( $out, $this->generateTemplateCall( $display, $allFields ) );
		}

		$out = array_merge( $out, $this->generateSubobjectSections( $effective, $resolver ) );

		/* Category membership */
		// FIXME: Temporary special-case hack to exclude Category:Category membership -
		// prevent categories from inheriting the metacategory fields.
		$categoryPrefix = $this->language->getFormattedNsText( NS_CATEGORY );
		if ( $name !== $categoryPrefix ) {
			$out[] = '[[' . $categoryPrefix . ':' . $name . ']]';
		}
		$out[] = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';

		$out[] = '</includeonly>';

		return implode( "\n", $out );
	}

	/**
	 * The template that displays a page of this category, without the
	 * `Template:` prefix, or null when the page has no display.
	 *
	 * `Has display template` wins when set. Otherwise the category uses its
	 * generated `<Category>/display` template, unless its display format
	 * is `none`.
	 */
	public static function getDisplayTemplateName( EffectiveCategoryModel $effective ): ?string {
		$custom = $effective->getDisplayTemplate();
		if ( $custom !== null ) {
			return preg_replace( '/^Template:/', '', $custom );
		}
		if ( ( $effective->getDisplayFormat() ?? 'table' ) === 'none' ) {
			return null;
		}
		return $effective->getName() . '/display';
	}

	/* =====================================================================
	 * DISPLAY TEMPLATE (Template:<Category>/display)
	 * ===================================================================== */

	/**
	 * Generate content for the display template.
	 *
	 * The display is a table (or a sidebox) with one row per visible field
	 * and, when the category declares `Show backlinks for`, a Backlinks
	 * section. It receives the same parameters as the dispatcher. The rows
	 * come from shared base-config templates (`Category/<format>-header`,
	 * `Category/property-row`, `Category/backlinks`,
	 * `Category/<format>-footer`), so their markup lives in one place.
	 *
	 * The page carries DISPLAY_MARKER. Regeneration overwrites the page
	 * while the marker is present and leaves it alone once someone removes
	 * the marker to customize it.
	 */
	public function generateDisplayTemplate( EffectiveCategoryModel $effective ): string {
		$name = trim( $effective->getName() );
		if ( $name === '' ) {
			throw new InvalidArgumentException( "Category name cannot be empty" );
		}
		$format = $effective->getDisplayFormat() ?? 'table';
		if ( !in_array( $format, [ 'table', 'sidebox' ], true ) ) {
			$format = 'table';
		}

		$fields = $effective->getPropertyFields();
		self::sortFieldsByName( $fields );

		$out = [];
		$out[] = '<noinclude>' . self::DISPLAY_MARKER;
		$out[] = 'Display template for Category:' . $name . '. SemanticSchemas regenerates this page'
			. ' while the line above is present. Remove that line to customize the display;'
			. ' regeneration then leaves this page alone.';
		$out[] = '</noinclude><includeonly>{{Category/' . $format . '-header';
		$out[] = ' | category=' . $name;
		$out[] = ' | label=' . $effective->getLabel();
		$out[] = '}}';
		$out = array_merge( $out, $this->buildPropertyRowLines( $fields ) );
		// The footer places the Backlinks section just before the table closes.
		$backlinks = $this->buildBacklinkSection( $effective );
		$out[] = '{{Category/' . $format . '-footer'
			. ( $backlinks === '' ? '' : ' | backlink_section=' . $backlinks )
			. '}}</includeonly>';

		return implode( "\n", $out );
	}

	/**
	 * Write `Template:<Category>/display` unless someone has customized it.
	 *
	 * @return string One of 'created', 'updated', 'preserved', 'none' (the
	 *         category does not use a generated display) or 'error'.
	 */
	public function generateDisplayTemplateIfAllowed( EffectiveCategoryModel $effective ): string {
		$name = $effective->getName();
		if ( self::getDisplayTemplateName( $effective ) !== $name . '/display' ) {
			return 'none';
		}
		$title = Title::makeTitleSafe( NS_TEMPLATE, $name . '/display' );
		if ( !$title ) {
			return 'error';
		}
		$existed = $title->exists();
		if ( $existed && !$this->isDisplayRegenerable( $title ) ) {
			return 'preserved';
		}
		$ok = $this->pageCreator->createOrUpdatePage(
			$title,
			$this->generateDisplayTemplate( $effective ),
			'SemanticSchemas: Auto-generated display template'
		);
		if ( !$ok ) {
			return 'error';
		}
		return $existed ? 'updated' : 'created';
	}

	/**
	 * Whether regeneration may overwrite an existing display template.
	 */
	public function isDisplayRegenerable( Title $title ): bool {
		$content = $this->pageCreator->getPageContent( $title );
		return $content !== null && str_contains( $content, self::DISPLAY_MARKER );
	}

	/**
	 * Emit one `{{Category/property-row | label=... | value=... }}` line
	 * per visible field. Skips fields whose property is marked
	 * `Is hidden = true`.
	 *
	 * @param FieldModel[] $fields
	 * @return string[]
	 */
	private function buildPropertyRowLines( array $fields ): array {
		$lines = [];
		foreach ( $fields as $field ) {
			$propName = $field->getName();
			$prop = $this->propertyStore->readProperty( $propName );
			if ( $prop instanceof PropertyModel && $prop->isHidden() ) {
				continue;
			}
			$param = $field->getParameterName();
			$label = $this->resolvePropertyLabel( $propName );
			$value = $this->buildDisplayValueExpression( $propName, $param );
			if ( $prop instanceof PropertyModel && $prop->isPageType() ) {
				$value = '{{Property/Page | value=' . $value . ' }}';
			}
			$lines[] = '{{Category/property-row | label=' . $label . ' | value=' . $value . '}}';
		}
		return $lines;
	}

	/**
	 * Build the Backlinks section: one row per `Show backlinks for`
	 * property, listing the pages that point here through it. Empty when
	 * the category declares none.
	 *
	 * Each row runs a single `#ask`. `Category/backlinks` shows the section
	 * header only when at least one row has values; MediaWiki expands its
	 * `rows` parameter once, so the queries are not repeated.
	 */
	private function buildBacklinkSection( EffectiveCategoryModel $effective ): string {
		$props = $effective->getBacklinksFor();
		if ( $props === [] ) {
			return '';
		}
		$lines = [ '{{Category/backlinks | rows=' ];
		foreach ( $props as $propName ) {
			$lines[] = '{{Category/property-row | label=' . $this->resolveInversePropertyLabel( $propName )
				. ' | value={{#ask: [[' . $propName . '::{{FULLPAGENAME}}]] | format=list }}}}';
		}
		$lines[] = '}}';
		return implode( "\n", $lines );
	}

	/**
	 * Emit one `#ask` section per subobject field of this category.
	 *
	 * Each section lists the page's subobjects of that category, one row
	 * per instance, rendered by the subobject category's display template
	 * with the instance's values as named parameters. The section is
	 * sorted by `Has sort order` when the subobject category declares it
	 * (SMW drops results that lack a sort value).
	 *
	 * A subobject category's `Has subobject display template`, when set,
	 * replaces the whole section: the template receives `category=` and
	 * `page=` and runs its own query.
	 *
	 * @return string[]
	 */
	private function generateSubobjectSections(
		EffectiveCategoryModel $effective,
		InheritanceResolver $resolver
	): array {
		$out = [];
		$categoryPrefix = $this->language->getFormattedNsText( NS_CATEGORY );

		foreach ( $effective->getSubobjectFields() as $subField ) {
			$subName = $subField->getName();
			if ( !$resolver->hasCategory( $subName ) ) {
				continue;
			}
			$sub = $resolver->getEffectiveCategory( $subName );

			$custom = $sub->getSubobjectDisplayTemplate();
			if ( $custom !== null ) {
				$out[] = '{{' . $custom
					. ' | category=' . $subName
					. ' | page={{FULLPAGENAME}}'
					. ' }}';
				continue;
			}

			$rowTemplate = self::getDisplayTemplateName( $sub );
			if ( $rowTemplate === null ) {
				continue;
			}

			$fields = $sub->getPropertyFields();
			self::sortFieldsByName( $fields );

			$hasSortOrder = false;
			$projections = [];
			foreach ( $fields as $f ) {
				if ( $f->getName() === 'Has sort order' ) {
					$hasSortOrder = true;
				}
				$prop = $this->propertyStore->readProperty( $f->getName() );
				if ( $prop instanceof PropertyModel && $prop->isHidden() ) {
					continue;
				}
				$projections[] = ' | ?' . $f->getName() . '=' . $f->getParameterName();
			}

			$out[] = '{{#ask: [[-Has subobject::{{FULLPAGENAME}}]] [['
				. $categoryPrefix . ':' . $subName . ']]';
			$out = array_merge( $out, $projections );
			$out[] = ' | format=template';
			$out[] = ' | template=' . $rowTemplate;
			$out[] = ' | named args=yes';
			$out[] = ' | link=none';
			$out[] = ' | mainlabel=-';
			// intro renders only when the query has results, so empty
			// subobject types get no heading. A raw <h3> avoids the section
			// [edit] link a wikitext heading inside a template would get.
			$out[] = ' | intro=<h3>' . $sub->getLabel() . '</h3>';
			if ( $hasSortOrder ) {
				$out[] = ' | sort=Has sort order';
				$out[] = ' | order=asc';
			}
			$out[] = '}}';
		}

		return $out;
	}

	/**
	 * Resolve a property's display label, falling back to a generated
	 * label when the property has no wiki page yet.
	 */
	private function resolvePropertyLabel( string $propertyName ): string {
		$prop = $this->propertyStore->readProperty( $propertyName );
		if ( $prop instanceof PropertyModel ) {
			return $prop->getLabel();
		}
		return NamingHelper::generatePropertyLabel( $propertyName );
	}

	/**
	 * Resolve a property's inverse-label (used in backlink headings),
	 * falling back to the property name when no Inverse property label
	 * is set.
	 */
	private function resolveInversePropertyLabel( string $propertyName ): string {
		$prop = $this->propertyStore->readProperty( $propertyName );
		if ( $prop instanceof PropertyModel && $prop->getInverseLabel() !== '' ) {
			return $prop->getInverseLabel();
		}
		return $propertyName;
	}

	/**
	 * Build the display-value expression for a field. For Page-typed
	 * properties with an allowed namespace, re-adds the namespace prefix
	 * when the value lacks one so links resolve. Values arrive bare from
	 * forms and prefixed from #ask, so the expression leaves values that
	 * already have a namespace unchanged.
	 */
	private function buildDisplayValueExpression( string $propertyName, string $paramName ): string {
		$prop = $this->propertyStore->readProperty( $propertyName );
		if ( !$prop instanceof PropertyModel ) {
			return '{{{' . $paramName . '|}}}';
		}

		$allowedNamespace = $prop->getAllowedNamespace();
		if ( !$prop->isPageType() || $allowedNamespace === null || $allowedNamespace === '' ) {
			return '{{{' . $paramName . '|}}}';
		}

		if ( $prop->allowsMultipleValues() ) {
			return '{{#arraymap:{{{' . $paramName . '|}}}|,|@@item@@|'
				. '{{#ifeq:{{FULLPAGENAME:@@item@@}}|{{PAGENAME:@@item@@}}|'
				. $allowedNamespace . ':}}@@item@@|,&#32;}}';
		}

		return '{{#if:{{{' . $paramName . '|}}}|'
			. '{{#ifeq:{{FULLPAGENAME:{{{' . $paramName . '|}}}}}|{{PAGENAME:{{{' . $paramName . '|}}}}}'
			. '|' . $allowedNamespace . ':}}{{{' . $paramName . '|}}}|}}';
	}

	/* =====================================================================
	 * SUBOBJECT TEMPLATES  (Template:<Name>/subobject)
	 *
	 * Subobject types are categories. The generator reads the category schema
	 * via WikiCategoryStore and produces templates that use SMW's @category
	 * mechanism for typing instead of a custom property.
	 * ===================================================================== */

	private function generateSubobjectTemplate( EffectiveCategoryModel $sub ): string {
		$name = $sub->getName();

		$out = [];
		$out[] = '<noinclude>';
		$out[] = '<!-- AUTO-GENERATED by SemanticSchemas - DO NOT EDIT MANUALLY -->';
		$out[] = 'Subobject template for Category:' . $name;
		// Strip-newline wrap: the #subobject call returns empty but the
		// surrounding source newlines would otherwise leak one blank line
		// per call into the page. Pages with N subobject instances
		// (e.g. timeline steps) accumulated N blank lines above any
		// content rendered after them.
		$out[] = '</noinclude><includeonly><!--';

		$idPrefix = NamingHelper::propertyToParameter( $name );
		$out[] = '-->{{#subobject:';
		$out[] = ' |@category=' . $name;
		$out[] = ' | Has sort order = {{#s2counter:' . $idPrefix . '}}';

		foreach ( $sub->getPropertyFields() as $field ) {
			$out[] = $this->generatePropertyLine(
				$field->getName(), $field->getParameterName()
			);
		}

		$out[] = '}}<!--';
		$out[] = '--></includeonly>';

		return implode( "\n", $out );
	}

	/* =====================================================================
	 * PUBLIC: FULL TEMPLATE GENERATION ENTRYPOINT
	 * ===================================================================== */

	/**
	 * Generate all templates for a category: semantic, dispatcher, subobject
	 * and display.
	 *
	 * @param CategoryModel $category The raw (own-properties-only) category
	 * @param InheritanceResolver $resolver
	 * @return array{success: bool, errors: string[], display: string, warnings: string[]}
	 *         `display` is the result of generateDisplayTemplateIfAllowed.
	 */
	public function generateAllTemplates(
		CategoryModel $category,
		InheritanceResolver $resolver
	): array {
		$errors = [];
		$name = $category->getName();
		$effective = $resolver->getEffectiveCategory( $name );

		/* Semantic template — own declared properties only */
		try {
			$parentEffectives = $resolver->getParentEffectiveModels( $name );
			$content = $this->generateSemanticTemplate( $category, $parentEffectives );
			$this->updateTemplate( $name . '/semantic', $content );
		} catch ( \Exception $e ) {
			$errors[] = "Error generating semantic template for $name: " . $e->getMessage();
		}

		/* Dispatcher */
		try {
			$content = $this->generateDispatcherTemplate( $effective, $resolver );
			$this->updateTemplate( $name, $content );
		} catch ( \Exception $e ) {
			$errors[] = "Error generating dispatcher template for $name: " . $e->getMessage();
		}

		/* Subobject template — every category gets one */
		try {
			$content = $this->generateSubobjectTemplate( $effective );
			$this->updateTemplate( $name . '/subobject', $content );
		} catch ( \Exception $e ) {
			$errors[] = "Error generating subobject template for $name: " . $e->getMessage();
		}

		/* Display template — skipped once someone customizes it */
		$display = 'error';
		$warnings = [];
		try {
			$display = $this->generateDisplayTemplateIfAllowed( $effective );
			if ( $display === 'preserved' ) {
				$warnings[] = "Template:$name/display was not updated because it has been customized. "
					. 'It may not show fields added to the category since.';
			} elseif ( $display === 'error' ) {
				$errors[] = "Error generating display template for $name";
			}
		} catch ( \Exception $e ) {
			$errors[] = "Error generating display template for $name: " . $e->getMessage();
		}

		return [
			'success' => !$errors,
			'errors' => $errors,
			'display' => $display,
			'warnings' => $warnings,
		];
	}

	/**
	 * Sort FieldModel[] alphabetically by name (in place).
	 *
	 * @param FieldModel[] &$fields
	 */
	private static function sortFieldsByName( array &$fields ): void {
		usort( $fields, static fn ( FieldModel $a, FieldModel $b ) =>
			strcmp( $a->getName(), $b->getName() )
		);
	}

	/* =====================================================================
	 * BASIC UPDATE WRAPPER
	 * ===================================================================== */

	private function updateTemplate( string $name, string $content ): bool {
		if ( trim( $name ) === '' ) {
			throw new InvalidArgumentException( "Template name cannot be empty" );
		}

		$title = Title::makeTitleSafe( NS_TEMPLATE, $name );
		if ( !$title ) {
			wfLogWarning( "SemanticSchemas: Failed to create Title for template '$name'" );
			return false;
		}

		return $this->pageCreator->createOrUpdatePage(
			$title,
			$content,
			'SemanticSchemas: Auto-generated template'
		);
	}

	/**
	 * Check if the semantic template exists for a category.
	 *
	 * @param string $categoryName
	 * @return bool
	 */
	public function semanticTemplateExists( string $categoryName ): bool {
		$templateName = trim( $categoryName ) . '/semantic';
		$title = Title::makeTitleSafe( NS_TEMPLATE, $templateName );
		return $title && $title->exists();
	}
}
