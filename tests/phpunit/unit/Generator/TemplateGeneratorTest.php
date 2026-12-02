<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Unit\Generator;

use InvalidArgumentException;
use MediaWiki\Extension\SemanticSchemas\Generator\TemplateGenerator;
use MediaWiki\Extension\SemanticSchemas\Schema\CategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\EffectiveCategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\FieldModel;
use MediaWiki\Extension\SemanticSchemas\Schema\InheritanceResolver;
use MediaWiki\Extension\SemanticSchemas\Schema\PropertyModel;
use MediaWiki\Extension\SemanticSchemas\Store\PageCreator;
use MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore;
use MediaWiki\Language\Language;
use PHPUnit\Framework\TestCase;

/**
 * @covers \MediaWiki\Extension\SemanticSchemas\Generator\TemplateGenerator
 */
class TemplateGeneratorTest extends TestCase {

	private TemplateGenerator $generator;

	protected function setUp(): void {
		parent::setUp();

		$language = $this->createMock( Language::class );
		$language->method( 'getFormattedNsText' )
			->willReturn( 'Category' );

		$this->generator = new TemplateGenerator(
			$this->createMock( PageCreator::class ),
			$this->createMock( WikiPropertyStore::class ),
			$language
		);
	}

	/* =========================================================================
	 * SEMANTIC TEMPLATE GENERATION
	 * ========================================================================= */

	public function testGenerateSemanticTemplateReturnsString(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $this->generator->generateSemanticTemplate( $category );
		$this->assertIsString( $result );
	}

	public function testGenerateSemanticTemplateContainsNoInclude(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generator->generateSemanticTemplate( $category );

		$this->assertStringContainsString( '<noinclude>', $result );
		$this->assertStringContainsString( '</noinclude>', $result );
	}

	public function testGenerateSemanticTemplateContainsIncludeOnly(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generator->generateSemanticTemplate( $category );

		$this->assertStringContainsString( '<includeonly>', $result );
		$this->assertStringContainsString( '</includeonly>', $result );
	}

	public function testGenerateSemanticTemplateContainsSetParser(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $this->generator->generateSemanticTemplate( $category );
		$this->assertStringContainsString( '{{#set:', $result );
		$this->assertStringContainsString( '}}', $result );
	}

	public function testGenerateSemanticTemplateContainsPropertyMappings(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has email', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $this->generator->generateSemanticTemplate( $category );
		// Should contain property to parameter mappings
		$this->assertStringContainsString( 'Has name', $result );
		$this->assertStringContainsString( 'Has email', $result );
		$this->assertStringContainsString( '{{{has_name|}}}', $result );
		$this->assertStringContainsString( '{{{has_email|}}}', $result );
	}

	public function testSemanticTemplateDoesNotContainCategoryStamp(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generator->generateSemanticTemplate( $category );

		$this->assertStringNotContainsString( '[[Category:', $result );
	}

	public function testDispatcherTemplateContainsCategoryStamps(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generateDispatcher( $category );

		$this->assertStringContainsString( '[[Category:Person]]', $result );
		$this->assertStringContainsString( '[[Category:SemanticSchemas-managed]]', $result );
	}

	public function testGenerateSemanticTemplateWithEmptyNameThrowsException(): void {
		$this->expectException( InvalidArgumentException::class );

		// Create a mock that returns empty name
		$category = $this->createMock( CategoryModel::class );
		$category->method( 'getName' )->willReturn( '' );
		$category->method( 'getPropertyFields' )->willReturn( [] );

		$this->generator->generateSemanticTemplate( $category );
	}

	public function testGenerateSemanticTemplatePropertiesAreSorted(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has zoo', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has apple', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has middle', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $this->generator->generateSemanticTemplate( $category );

		// Properties should be sorted alphabetically
		$applePos = strpos( $result, 'Has apple' );
		$middlePos = strpos( $result, 'Has middle' );
		$zooPos = strpos( $result, 'Has zoo' );

		$this->assertLessThan( $middlePos, $applePos );
		$this->assertLessThan( $zooPos, $middlePos );
	}

	/* =========================================================================
	 * DISPATCHER TEMPLATE GENERATION
	 * ========================================================================= */

	/**
	 * Helper: generate the dispatcher for a single category (no inheritance).
	 */
	private function generateDispatcher(
		CategoryModel $category,
		?TemplateGenerator $generator = null
	): string {
		$resolver = new InheritanceResolver( [ $category->getName() => $category ] );
		$effective = $resolver->getEffectiveCategory( $category->getName() );
		return ( $generator ?? $this->generator )->generateDispatcherTemplate( $effective, $resolver );
	}

	/**
	 * Helper: generate the display template for a single category.
	 */
	private function generateDisplay(
		CategoryModel $category,
		?TemplateGenerator $generator = null
	): string {
		$effective = new EffectiveCategoryModel( $category->getName(), $category->toArray() );
		return ( $generator ?? $this->generator )->generateDisplayTemplate( $effective );
	}

	public function testGenerateDispatcherTemplateReturnsString(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generateDispatcher( $category );

		$this->assertIsString( $result );
	}

	public function testGenerateDispatcherTemplateContainsDefaultForm(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generateDispatcher( $category );

		$this->assertStringContainsString( '{{#default_form:Person}}', $result );
	}

	public function testGenerateDispatcherTemplateCallsSemanticTemplate(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generateDispatcher( $category );

		$this->assertStringContainsString( '{{Person/semantic', $result );
	}

	public function testDispatcherCallsGeneratedDisplayTemplateByDefault(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );
		$result = $this->generateDispatcher( $category );

		$this->assertStringContainsString(
			"{{Person/display\n | has_name = {{{has_name|}}}\n}}",
			$result,
			'the display template receives every field as a named parameter'
		);
		$this->assertStringNotContainsString( 'Category/table-header', $result );
	}

	public function testDispatcherCallsCustomDisplayTemplateInsteadOfGenerated(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
			'display' => [ 'template' => 'Template:PersonCard', 'format' => 'sidebox' ],
		] );
		$result = $this->generateDispatcher( $category );

		$this->assertStringContainsString( "{{PersonCard\n | has_name = {{{has_name|}}}\n}}", $result );
		$this->assertStringNotContainsString( 'Person/display', $result );
	}

	public function testDispatcherOmitsDisplayWhenFormatIsNone(): void {
		$category = new CategoryModel( 'Person', [
			'display' => [ 'format' => 'none' ],
		] );
		$result = $this->generateDispatcher( $category );

		$this->assertStringNotContainsString( 'Person/display', $result );
	}

	public function testCustomDisplayTemplateSurvivesInheritanceResolution(): void {
		$parent = new CategoryModel( 'Agent', [
			'display' => [ 'template' => 'Template:AgentCard' ],
		] );
		$child = new CategoryModel( 'Person', [ 'parents' => [ 'Agent' ] ] );
		$resolver = new InheritanceResolver( [ 'Agent' => $parent, 'Person' => $child ] );
		$effective = $resolver->getEffectiveCategory( 'Person' );

		$this->assertSame( 'AgentCard', TemplateGenerator::getDisplayTemplateName( $effective ) );
	}

	public function testGenerateDispatcherTemplatePassesParameters(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $this->generateDispatcher( $category );
		$this->assertStringContainsString( '| has_name = {{{has_name|}}}', $result );
	}

	public function testGenerateDispatcherTemplateWithEmptyNameThrowsException(): void {
		$this->expectException( InvalidArgumentException::class );

		$category = $this->createMock( EffectiveCategoryModel::class );
		$category->method( 'getName' )->willReturn( '' );

		$this->generator->generateDispatcherTemplate( $category, new InheritanceResolver( [] ) );
	}

	/* =========================================================================
	 * DISPLAY TEMPLATE GENERATION
	 * ========================================================================= */

	public function testDisplayTemplateCarriesRegenerationMarker(): void {
		$result = $this->generateDisplay( new CategoryModel( 'Person' ) );

		$this->assertStringContainsString( TemplateGenerator::DISPLAY_MARKER, $result );
		$this->assertStringStartsWith( '<noinclude>', $result, 'the marker must not be transcluded' );
	}

	public function testDisplayTemplateUsesTableFormatByDefault(): void {
		$result = $this->generateDisplay( new CategoryModel( 'Person', [ 'label' => 'Human being' ] ) );

		$this->assertStringContainsString(
			"{{Category/table-header\n | category=Person\n | label=Human being\n}}",
			$result
		);
		$this->assertStringContainsString( '{{Category/table-footer}}</includeonly>', $result );
	}

	public function testDisplayTemplateUsesSideboxFormatWhenConfigured(): void {
		$result = $this->generateDisplay( new CategoryModel( 'Person', [
			'display' => [ 'format' => 'sidebox' ],
		] ) );

		$this->assertStringContainsString( '{{Category/sidebox-header', $result );
		$this->assertStringContainsString( '{{Category/sidebox-footer}}', $result );
	}

	public function testDisplayTemplateEmitsOneRowPerFieldInSortedOrder(): void {
		$result = $this->generateDisplay( new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has email', false, FieldModel::TYPE_PROPERTY ),
			],
		] ) );

		// With no property page, the label falls back to the generated one.
		$emailPos = strpos( $result, '{{Category/property-row | label=Email | value={{{has_email|}}}}}' );
		$namePos = strpos( $result, '{{Category/property-row | label=Name | value={{{has_name|}}}}}' );
		$this->assertNotFalse( $emailPos );
		$this->assertNotFalse( $namePos );
		$this->assertLessThan( $namePos, $emailPos );
	}

	public function testDisplayTemplateHasNoRowsWhenNoFields(): void {
		$result = $this->generateDisplay( new CategoryModel( 'Person' ) );

		$this->assertStringNotContainsString( '{{Category/property-row', $result );
		$this->assertStringContainsString( '{{Category/table-header', $result );
	}

	public function testDisplayTemplateLinksPageValues(): void {
		$gen = $this->generatorWithProperties( [
			'Has author' => new PropertyModel( 'Has author', [ 'datatype' => 'Page' ] ),
		] );
		$result = $this->generateDisplay( new CategoryModel( 'Book', [
			'properties' => [
				new FieldModel( 'Has author', true, FieldModel::TYPE_PROPERTY ),
			],
		] ), $gen );

		$this->assertStringContainsString(
			'| value={{Property/Page | value={{{has_author|}}} }}}}',
			$result
		);
	}

	public function testDisplayTemplateSkipsHiddenProperties(): void {
		$gen = $this->generatorWithProperties( [
			'Has sort order' => new PropertyModel( 'Has sort order', [ 'datatype' => 'Number', 'hidden' => true ] ),
			'Has name' => new PropertyModel( 'Has name', [ 'datatype' => 'Text' ] ),
		] );
		$category = new CategoryModel( 'Chapter', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has sort order', false, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$display = $this->generateDisplay( $category, $gen );
		$this->assertStringContainsString( '{{{has_name|}}}', $display );
		$this->assertStringNotContainsString( 'has_sort_order', $display );

		// The value is still stored and still passed to the display template.
		$this->assertStringContainsString(
			'has_sort_order = {{{has_sort_order|}}}',
			$this->generateDispatcher( $category, $gen )
		);
	}

	public function testDisplayTemplateBacklinksRunOneQueryPerProperty(): void {
		$gen = $this->generatorWithProperties( [
			'Has author' => new PropertyModel( 'Has author', [
				'datatype' => 'Page',
				'inverseLabel' => 'Authored',
			] ),
		] );
		$result = $this->generateDisplay( new CategoryModel( 'Person', [
			'backlinksFor' => [ 'Has author', 'Has reviewer' ],
		] ), $gen );

		$this->assertStringContainsString(
			"{{Category/table-footer | backlink_section={{Category/backlinks | rows=\n"
				. '{{Category/property-row | label=Authored'
				. ' | value={{#ask: [[Has author::{{FULLPAGENAME}}]] | format=list }}}}' . "\n"
				. '{{Category/property-row | label=Has reviewer'
				. ' | value={{#ask: [[Has reviewer::{{FULLPAGENAME}}]] | format=list }}}}' . "\n"
				. '}}}}</includeonly>',
			$result
		);
		$this->assertSame( 2, substr_count( $result, '#ask' ) );
	}

	public function testDisplayTemplateHasNoBacklinksSectionWhenNoneDeclared(): void {
		$result = $this->generateDisplay( new CategoryModel( 'Person' ) );

		$this->assertStringNotContainsString( 'backlink', $result );
		$this->assertStringNotContainsString( '#ask', $result );
	}

	public function testDisplayTemplateNameFollowsPrecedence(): void {
		$name = static fn ( array $data ) => TemplateGenerator::getDisplayTemplateName(
			new EffectiveCategoryModel( 'Person', $data )
		);

		$this->assertSame( 'Person/display', $name( [] ) );
		$this->assertSame( 'Person/display', $name( [ 'display' => [ 'format' => 'sidebox' ] ] ) );
		$this->assertNull( $name( [ 'display' => [ 'format' => 'none' ] ] ) );
		$this->assertSame( 'Card', $name( [ 'display' => [ 'template' => 'Template:Card', 'format' => 'none' ] ] ) );
	}

	/**
	 * Helper: a generator whose PageCreator holds one existing page.
	 */
	private function generatorWithExistingDisplay( ?string $content ): array {
		$pageCreator = $this->createMock( PageCreator::class );
		$pageCreator->method( 'getPageContent' )->willReturn( $content );
		$language = $this->createMock( Language::class );
		$language->method( 'getFormattedNsText' )->willReturn( 'Category' );
		$gen = new TemplateGenerator( $pageCreator, $this->createMock( WikiPropertyStore::class ), $language );
		return [ $gen, $pageCreator ];
	}

	public function testDisplayIsRegenerableOnlyWhileMarkerPresent(): void {
		$title = $this->createMock( \MediaWiki\Title\Title::class );

		[ $gen ] = $this->generatorWithExistingDisplay( "<noinclude>" . TemplateGenerator::DISPLAY_MARKER );
		$this->assertTrue( $gen->isDisplayRegenerable( $title ) );

		[ $gen ] = $this->generatorWithExistingDisplay( '{| class="wikitable" ... customized' );
		$this->assertFalse( $gen->isDisplayRegenerable( $title ) );

		[ $gen ] = $this->generatorWithExistingDisplay( null );
		$this->assertFalse( $gen->isDisplayRegenerable( $title ) );
	}

	public function testDisplayIsNotGeneratedForCustomOrNoneDisplays(): void {
		[ $gen, $pageCreator ] = $this->generatorWithExistingDisplay( null );
		$pageCreator->expects( $this->never() )->method( 'createOrUpdatePage' );

		$this->assertSame( 'none', $gen->generateDisplayTemplateIfAllowed(
			new EffectiveCategoryModel( 'Person', [ 'display' => [ 'template' => 'Card' ] ] )
		) );
		$this->assertSame( 'none', $gen->generateDisplayTemplateIfAllowed(
			new EffectiveCategoryModel( 'Person', [ 'display' => [ 'format' => 'none' ] ] )
		) );
	}

	/* =========================================================================
	 * PARAMETER NAME CONVERSION
	 * ========================================================================= */

	public function testPropertyToParameterConversionInTemplate(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has full name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $this->generator->generateSemanticTemplate( $category );

		// "Has full name" preserves prefix → "has_full_name" parameter
		$this->assertStringContainsString( '{{{has_full_name|}}}', $result );
	}

	public function testMultiplePropertiesConvertedCorrectly(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has first name', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has last name', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has email address', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $this->generator->generateSemanticTemplate( $category );

		$this->assertStringContainsString( '{{{has_first_name|}}}', $result );
		$this->assertStringContainsString( '{{{has_last_name|}}}', $result );
		$this->assertStringContainsString( '{{{has_email_address|}}}', $result );
	}

	/* =========================================================================
	 * GENERATE ALL TEMPLATES
	 * ========================================================================= */

	/* =========================================================================
	 * AUTO-GENERATED COMMENTS
	 * ========================================================================= */

	public function testSemanticTemplateContainsAutoGeneratedComment(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generator->generateSemanticTemplate( $category );

		$this->assertStringContainsString( 'AUTO-GENERATED by SemanticSchemas', $result );
		$this->assertStringContainsString( 'DO NOT EDIT MANUALLY', $result );
	}

	public function testDispatcherTemplateContainsAutoGeneratedComment(): void {
		$category = new CategoryModel( 'Person' );
		$result = $this->generateDispatcher( $category );

		$this->assertStringContainsString( 'AUTO-GENERATED by SemanticSchemas', $result );
		$this->assertStringContainsString( 'DO NOT EDIT MANUALLY', $result );
	}

	/* =========================================================================
	 * EDGE CASES
	 * ========================================================================= */

	public function testGenerateSemanticTemplateWithNoProperties(): void {
		$category = new CategoryModel( 'EmptyCategory' );
		$result = $this->generator->generateSemanticTemplate( $category );

		// Should still generate valid template structure
		$this->assertStringContainsString( '{{#set:', $result );
	}

	public function testCategoryNameWithSpacesInDispatcher(): void {
		$category = new CategoryModel( 'PhD Student' );
		$result = $this->generateDispatcher( $category );

		$this->assertStringContainsString( '{{#default_form:PhD Student}}', $result );
		$this->assertStringContainsString( '{{PhD Student/semantic', $result );
	}

	/* =========================================================================
	 * MULTI-VALUE PROPERTY HANDLING
	 * ========================================================================= */

	/**
	 * Create a TemplateGenerator whose WikiPropertyStore returns specific PropertyModel instances.
	 *
	 * @param array<string, PropertyModel> $propertyMap property name => PropertyModel
	 * @return TemplateGenerator
	 */
	private function generatorWithProperties( array $propertyMap ): TemplateGenerator {
		$propStore = $this->createMock( WikiPropertyStore::class );
		$propStore->method( 'readProperty' )
			->willReturnCallback( static fn ( string $name ) => $propertyMap[$name] ?? null );

		$language = $this->createMock( Language::class );
		$language->method( 'getFormattedNsText' )
			->willReturn( 'Category' );

		return new TemplateGenerator(
			$this->createMock( PageCreator::class ),
			$propStore,
			$language
		);
	}

	public function testMultiValueTextPropertyUsesSepSyntax(): void {
		$gen = $this->generatorWithProperties( [
			'Has tags' => new PropertyModel( 'Has tags', [
				'datatype' => 'Text',
				'allowsMultipleValues' => true,
			] ),
		] );

		$category = new CategoryModel( 'Article', [
			'properties' => [
				new FieldModel( 'Has tags', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $gen->generateSemanticTemplate( $category );
		$this->assertStringContainsString( 'Has tags = {{{has_tags|}}} |+sep=,', $result );
	}

	public function testSingleValueTextPropertyDoesNotUseSep(): void {
		$gen = $this->generatorWithProperties( [
			'Has title' => new PropertyModel( 'Has title', [
				'datatype' => 'Text',
				'allowsMultipleValues' => false,
			] ),
		] );

		$category = new CategoryModel( 'Article', [
			'properties' => [
				new FieldModel( 'Has title', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $gen->generateSemanticTemplate( $category );
		$this->assertStringContainsString( 'Has title = {{{has_title|}}}', $result );
		$this->assertStringNotContainsString( '+sep=', $result );
	}

	public function testMultiValuePagePropertyWithoutNamespaceUsesSep(): void {
		$gen = $this->generatorWithProperties( [
			'Has related' => new PropertyModel( 'Has related', [
				'datatype' => 'Page',
				'allowsMultipleValues' => true,
			] ),
		] );

		$category = new CategoryModel( 'Article', [
			'properties' => [
				new FieldModel( 'Has related', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $gen->generateSemanticTemplate( $category );
		$this->assertStringContainsString( 'Has related = {{{has_related|}}} |+sep=,', $result );
	}

	public function testMultiValuePagePropertyWithNamespaceUsesArraymap(): void {
		$gen = $this->generatorWithProperties( [
			'Has author' => new PropertyModel( 'Has author', [
				'datatype' => 'Page',
				'allowsMultipleValues' => true,
				'allowedNamespace' => 'User',
			] ),
		] );

		$category = new CategoryModel( 'Article', [
			'properties' => [
				new FieldModel( 'Has author', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $gen->generateSemanticTemplate( $category );
		$this->assertStringContainsString( '{{#arraymap:', $result );
		$this->assertStringContainsString( '|+sep=,', $result );
		// Only prefixes when value has no namespace (FULLPAGENAME == PAGENAME)
		$this->assertStringContainsString(
			'{{#ifeq:{{FULLPAGENAME:@@item@@}}|{{PAGENAME:@@item@@}}|User:}}@@item@@',
			$result
		);
	}

	public function testSingleValuePagePropertyWithNamespaceConditionallyPrefixes(): void {
		$gen = $this->generatorWithProperties( [
			'Has location' => new PropertyModel( 'Has location', [
				'datatype' => 'Page',
				'allowedNamespace' => 'Project',
			] ),
		] );

		$category = new CategoryModel( 'Article', [
			'properties' => [
				new FieldModel( 'Has location', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $gen->generateSemanticTemplate( $category );
		// Only prefixes when value has no namespace (FULLPAGENAME == PAGENAME)
		$expected = '{{#ifeq:{{FULLPAGENAME:{{{has_location|}}}}}'
			. '|{{PAGENAME:{{{has_location|}}}}}|Project:}}{{{has_location|}}}';
		$this->assertStringContainsString( $expected, $result );
	}

	public function testSingleValuePagePropertyWithoutNamespaceDoesNotUseSep(): void {
		$gen = $this->generatorWithProperties( [
			'Has homepage' => new PropertyModel( 'Has homepage', [
				'datatype' => 'Page',
				'allowsMultipleValues' => false,
			] ),
		] );

		$category = new CategoryModel( 'Article', [
			'properties' => [
				new FieldModel( 'Has homepage', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$result = $gen->generateSemanticTemplate( $category );
		$this->assertStringContainsString( 'Has homepage = {{{has_homepage|}}}', $result );
		$this->assertStringNotContainsString( '+sep=', $result );
	}

	/* =========================================================================
	 * MODULAR TEMPLATES — INHERITANCE CHAIN
	 * ========================================================================= */

	public function testDispatcherCallsOnlyLeafSemanticTemplate(): void {
		$person = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has email', false, FieldModel::TYPE_PROPERTY ),
			],
		] );
		$student = new CategoryModel( 'Student', [
			'parents' => [ 'Person' ],
			'properties' => [
				new FieldModel( 'Has student ID', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$categoryMap = [ 'Person' => $person, 'Student' => $student ];
		$resolver = new InheritanceResolver( $categoryMap );
		$effective = $resolver->getEffectiveCategory( 'Student' );

		$result = $this->generator->generateDispatcherTemplate( $effective, $resolver );

		$this->assertStringContainsString( '{{Student/semantic', $result );
		$this->assertStringNotContainsString( '{{Person/semantic', $result );
		$this->assertStringContainsString( "{{Student/display\n | has_email = {{{has_email|}}}", $result );
		$this->assertStringContainsString( '[[Category:Student]]', $result );
	}

	public function testSemanticTemplateForEachAncestorHasOwnPropertiesOnly(): void {
		$person = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );
		$student = new CategoryModel( 'Student', [
			'parents' => [ 'Person' ],
			'properties' => [
				new FieldModel( 'Has student ID', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$resolver = new InheritanceResolver( [ 'Person' => $person, 'Student' => $student ] );

		// Person/semantic: own props only, no parent calls, no category stamp
		$personSemantic = $this->generator->generateSemanticTemplate( $person );
		$this->assertStringContainsString( 'Has name', $personSemantic );
		$this->assertStringNotContainsString( 'Has student ID', $personSemantic );
		$this->assertStringNotContainsString( '[[Category:', $personSemantic );
		$this->assertStringNotContainsString( '/semantic', $personSemantic );

		// Student/semantic: embeds Person/semantic, then #set own props
		$parentEffectives = $resolver->getParentEffectiveModels( 'Student' );
		$studentSemantic = $this->generator->generateSemanticTemplate( $student, $parentEffectives );
		$this->assertStringContainsString( '{{Person/semantic', $studentSemantic );
		$this->assertStringContainsString( 'Has student ID', $studentSemantic );
		$this->assertStringNotContainsString( '[[Category:', $studentSemantic );
		// Person's property is forwarded to the parent semantic call, not set directly
		$parentCall = strstr( $studentSemantic, '{{#set:', true );
		$this->assertStringContainsString( 'name', $parentCall );
		// Student's own #set should not repeat Person's properties
		$this->assertStringNotContainsString( 'Has name = ', $studentSemantic );
	}

	public function testSemanticTemplateForwardsOnlyParentEffectiveParams(): void {
		$person = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );
		$student = new CategoryModel( 'Student', [
			'parents' => [ 'Person' ],
			'properties' => [
				new FieldModel( 'Has student ID', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$resolver = new InheritanceResolver( [ 'Person' => $person, 'Student' => $student ] );
		$parentEffectives = $resolver->getParentEffectiveModels( 'Student' );

		$result = $this->generator->generateSemanticTemplate( $student, $parentEffectives );

		// Everything before {{#set: is the parent template calls section
		$parentSection = strstr( $result, '{{#set:', true );
		$this->assertStringContainsString( '{{Person/semantic', $parentSection );
		$this->assertStringContainsString( 'name', $parentSection );
		// Student-only param should NOT be forwarded to Person
		$this->assertStringNotContainsString( 'student_id', $parentSection );
	}

	/* =========================================================================
	 * SUBOBJECT TEMPLATE GENERATION
	 * ========================================================================= */

	public function testDispatcherContainsCategoryMembership(): void {
		$category = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$dispatcher = $this->generateDispatcher( $category );

		$this->assertStringContainsString( '[[Category:Person]]', $dispatcher );
		$this->assertStringContainsString( '[[Category:SemanticSchemas-managed]]', $dispatcher );
	}

	public function testDispatcherExcludesSelfMembershipForMetacategory(): void {
		$category = new CategoryModel( 'Category' );

		$dispatcher = $this->generateDispatcher( $category );

		$this->assertStringNotContainsString( '[[Category:Category]]', $dispatcher );
		$this->assertStringContainsString( '[[Category:SemanticSchemas-managed]]', $dispatcher );
	}

	public function testDispatcherListsSubobjectsThroughTheirDisplayTemplate(): void {
		$subCategory = new CategoryModel( 'Address', [
			'properties' => [
				new FieldModel( 'Has street', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has city', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$person = new CategoryModel( 'Person', [
			'properties' => [
				new FieldModel( 'Has name', true, FieldModel::TYPE_PROPERTY ),
			],
			'subobjects' => [
				new FieldModel( 'Address', true, FieldModel::TYPE_SUBOBJECT ),
			],
		] );

		$resolver = new InheritanceResolver( [
			'Person' => $person,
			'Address' => $subCategory,
		] );

		$effective = $resolver->getEffectiveCategory( 'Person' );
		$dispatcher = $this->generator->generateDispatcherTemplate( $effective, $resolver );

		// One #ask per subobject type, rendering each instance through the
		// subobject category's display template with its values as named args.
		$this->assertStringContainsString(
			'{{#ask: [[-Has subobject::{{FULLPAGENAME}}]] [[Category:Address]]',
			$dispatcher
		);
		$this->assertStringContainsString( '| ?Has street=has_street', $dispatcher );
		$this->assertStringContainsString( '| ?Has city=has_city', $dispatcher );
		$this->assertStringContainsString( '| template=Address/display', $dispatcher );
		$this->assertStringContainsString( '| named args=yes', $dispatcher );
		// Section heading rides on the #ask's intro= param so it only
		// renders when results exist (no heading for empty subobject types)
		// and uses raw HTML so MediaWiki doesn't attach a [edit] link that
		// would send users to the auto-generated dispatcher template.
		$this->assertStringContainsString( ' | intro=<h3>Address</h3>', $dispatcher );
		$this->assertStringNotContainsString( '=== Address ===', $dispatcher );
	}

	public function testDispatcherSubobjectRowsFollowSubobjectDisplayChoice(): void {
		$book = new CategoryModel( 'Book', [
			'subobjects' => [
				new FieldModel( 'Chapter', false, FieldModel::TYPE_SUBOBJECT ),
				new FieldModel( 'Note', false, FieldModel::TYPE_SUBOBJECT ),
			],
		] );
		$resolver = new InheritanceResolver( [
			'Book' => $book,
			'Chapter' => new CategoryModel( 'Chapter', [ 'display' => [ 'template' => 'Template:ChapterRow' ] ] ),
			'Note' => new CategoryModel( 'Note', [ 'display' => [ 'format' => 'none' ] ] ),
		] );
		$dispatcher = $this->generator->generateDispatcherTemplate(
			$resolver->getEffectiveCategory( 'Book' ), $resolver
		);

		$this->assertStringContainsString( ' | template=ChapterRow', $dispatcher );
		$this->assertStringNotContainsString( '[[Category:Note]]', $dispatcher, 'no display, no section' );
	}

	public function testDispatcherSubobjectSectionOmitsSortWhenNoSortOrderField(): void {
		$address = new CategoryModel( 'Address', [
			'properties' => [
				new FieldModel( 'Has street', true, FieldModel::TYPE_PROPERTY ),
			],
		] );
		$person = new CategoryModel( 'Person', [
			'subobjects' => [
				new FieldModel( 'Address', true, FieldModel::TYPE_SUBOBJECT ),
			],
		] );
		$resolver = new InheritanceResolver( [
			'Person' => $person,
			'Address' => $address,
		] );
		$effective = $resolver->getEffectiveCategory( 'Person' );

		$dispatcher = $this->generator->generateDispatcherTemplate( $effective, $resolver );

		// Address has no Has sort order field — omit sort= to avoid SMW
		// silently dropping subobjects without a sort value.
		$this->assertStringNotContainsString( 'sort=Has sort order', $dispatcher );
	}

	public function testDispatcherSubobjectSectionIncludesSortWhenSortOrderPresent(): void {
		$chapter = new CategoryModel( 'Chapter', [
			'properties' => [
				new FieldModel( 'Has chapter title', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has sort order', false, FieldModel::TYPE_PROPERTY ),
			],
		] );
		$book = new CategoryModel( 'Book', [
			'subobjects' => [
				new FieldModel( 'Chapter', true, FieldModel::TYPE_SUBOBJECT ),
			],
		] );
		$resolver = new InheritanceResolver( [
			'Book' => $book,
			'Chapter' => $chapter,
		] );
		$effective = $resolver->getEffectiveCategory( 'Book' );

		$dispatcher = $this->generator->generateDispatcherTemplate( $effective, $resolver );

		$this->assertStringContainsString( ' | sort=Has sort order', $dispatcher );
		$this->assertStringContainsString( ' | order=asc', $dispatcher );
	}

	public function testDispatcherRoutesSubobjectThroughCategoryLevelCustomTemplate(): void {
		$chapter = new CategoryModel( 'Chapter', [
			'properties' => [
				new FieldModel( 'Has chapter title', true, FieldModel::TYPE_PROPERTY ),
			],
			// Applies wherever Chapter appears as a subobject.
			'display' => [ 'subobjectTemplate' => 'ChapterTable' ],
		] );
		$book = new CategoryModel( 'Book', [
			'subobjects' => [
				new FieldModel( 'Chapter', false, FieldModel::TYPE_SUBOBJECT ),
			],
		] );
		$resolver = new InheritanceResolver( [
			'Book' => $book,
			'Chapter' => $chapter,
		] );
		$effective = $resolver->getEffectiveCategory( 'Book' );

		$dispatcher = $this->generator->generateDispatcherTemplate( $effective, $resolver );

		$this->assertStringContainsString(
			'{{ChapterTable | category=Chapter | page={{FULLPAGENAME}} }}',
			$dispatcher
		);
		$this->assertStringNotContainsString( 'template=Chapter/display', $dispatcher );
		$this->assertStringNotContainsString( 'intro=<h3>Chapter</h3>', $dispatcher );
	}

	/**
	 * Helper: call the private generateSubobjectTemplate method via reflection.
	 */
	private function callGenerateSubobjectTemplate( EffectiveCategoryModel $sub ): string {
		$method = new \ReflectionMethod( $this->generator, 'generateSubobjectTemplate' );
		$method->setAccessible( true );
		return $method->invoke( $this->generator, $sub );
	}

	public function testSubobjectTemplateUsesAtCategory(): void {
		$address = new CategoryModel( 'Address', [
			'properties' => [
				new FieldModel( 'Has street', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has city', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$resolver = new InheritanceResolver( [ 'Address' => $address ] );
		$effective = $resolver->getEffectiveCategory( 'Address' );
		$result = $this->callGenerateSubobjectTemplate( $effective );

		$this->assertStringContainsString( '{{#subobject:', $result );
		$this->assertStringContainsString( '@category=Address', $result );
		$this->assertStringContainsString( 'Has street', $result );
		$this->assertStringContainsString( 'Has city', $result );
	}

	public function testSubobjectTemplateIncludesInheritedProperties(): void {
		$base = new CategoryModel( 'Address', [
			'properties' => [
				new FieldModel( 'Has street', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has city', true, FieldModel::TYPE_PROPERTY ),
			],
		] );
		$child = new CategoryModel( 'MailingAddress', [
			'parents' => [ 'Address' ],
			'properties' => [
				new FieldModel( 'Has zip', true, FieldModel::TYPE_PROPERTY ),
			],
		] );

		$resolver = new InheritanceResolver( [
			'Address' => $base,
			'MailingAddress' => $child,
		] );
		$effective = $resolver->getEffectiveCategory( 'MailingAddress' );
		$result = $this->callGenerateSubobjectTemplate( $effective );

		$this->assertStringContainsString( '@category=MailingAddress', $result );
		// Inherited from Address
		$this->assertStringContainsString( 'Has street', $result );
		$this->assertStringContainsString( 'Has city', $result );
		// Own property
		$this->assertStringContainsString( 'Has zip', $result );
	}
}
