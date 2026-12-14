<?php

namespace MediaWiki\Extension\SemanticSchemas\Service;

use MediaWiki\Category\Category;
use MediaWiki\Content\TextContent;
use MediaWiki\Extension\SemanticSchemas\Schema\InheritanceResolver;
use MediaWiki\Extension\SemanticSchemas\Store\WikiCategoryStore;
use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserFactory;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Parser\PPNode_Hash_Tree;
use MediaWiki\Title\Title;
use MediaWiki\User\UserIdentityValue;

/**
 * InstanceAuditor
 * ---------------
 * Checks instance pages against the current schema, read-only.
 *
 * For every page that is a direct member of a schema category, each call to
 * a generated template ({{Category}} or {{Category/subobject}}) is checked
 * against that category's effective fields, which are exactly the parameters
 * the generated template declares:
 *   - 'unknown parameter': a named parameter the template no longer declares
 *     (silently dropped, e.g. after a field was renamed or removed);
 *   - 'missing required': a required field that is absent or empty.
 *
 * Schema pages themselves (Category, Property, Template and Form namespaces)
 * are not instance pages and are skipped.
 */
class InstanceAuditor {

	public const UNKNOWN_PARAMETER = 'unknown parameter';
	public const MISSING_REQUIRED = 'missing required';

	private WikiCategoryStore $categoryStore;
	private WikiPageFactory $wikiPageFactory;
	private ParserFactory $parserFactory;

	public function __construct(
		WikiCategoryStore $categoryStore,
		WikiPageFactory $wikiPageFactory,
		ParserFactory $parserFactory
	) {
		$this->categoryStore = $categoryStore;
		$this->wikiPageFactory = $wikiPageFactory;
		$this->parserFactory = $parserFactory;
	}

	/**
	 * @param string $categoryName Only audit direct members of this category ('' for all)
	 * @return array{
	 *   problems: list<array{page: string, problem: string, category: string, template: string,
	 *     parameter: string, entry: int}>,
	 *   pagesChecked: int,
	 *   categoriesChecked: int
	 * }|null Null when the named category is not a schema category
	 */
	public function audit( string $categoryName = '' ): ?array {
		$categoryMap = $this->categoryStore->getAllCategories();
		if ( $categoryName !== '' && !isset( $categoryMap[$categoryName] ) ) {
			return null;
		}
		$resolver = new InheritanceResolver( $categoryMap );

		// Parameters each generated template declares, by template name.
		$declared = [];
		foreach ( array_keys( $categoryMap ) as $name ) {
			$fields = [];
			foreach ( $resolver->getEffectiveCategory( $name )->getPropertyFields() as $field ) {
				$fields[$field->getParameterName()] = $field->isRequired();
			}
			$declared[$name] = [ 'category' => $name, 'fields' => $fields ];
			$declared["$name/subobject"] = [ 'category' => $name, 'fields' => $fields ];
		}

		$targets = $categoryName === '' ? array_keys( $categoryMap ) : [ $categoryName ];
		$pages = [];
		foreach ( $targets as $name ) {
			foreach ( Category::newFromName( $name )->getMembers() as $title ) {
				if ( $this->isInstanceNamespace( $title->getNamespace() ) ) {
					$pages[$title->getPrefixedText()] = $title;
				}
			}
		}
		ksort( $pages );

		$problems = [];
		foreach ( $pages as $pageName => $title ) {
			$content = $this->wikiPageFactory->newFromTitle( $title )->getContent();
			if ( !$content instanceof TextContent ) {
				continue;
			}
			$entries = [];
			foreach ( $this->templateCalls( $content->getText(), $title ) as [ $template, $params ] ) {
				if ( !isset( $declared[$template] ) ) {
					continue;
				}
				$entry = $entries[$template] = ( $entries[$template] ?? 0 ) + 1;
				$fields = $declared[$template]['fields'];
				$category = $declared[$template]['category'];

				$unknown = array_diff( array_keys( $params ), array_keys( $fields ) );
				sort( $unknown );
				foreach ( $unknown as $param ) {
					$problems[] = $this->problem( $pageName, self::UNKNOWN_PARAMETER, $category, $template,
						(string)$param, $entry );
				}
				foreach ( $fields as $param => $required ) {
					if ( $required && trim( $params[$param] ?? '' ) === '' ) {
						$problems[] = $this->problem( $pageName, self::MISSING_REQUIRED, $category, $template,
							(string)$param, $entry );
					}
				}
			}
		}

		return [
			'problems' => $problems,
			'pagesChecked' => count( $pages ),
			'categoriesChecked' => count( $targets ),
		];
	}

	private function problem(
		string $page, string $problem, string $category, string $template, string $parameter, int $entry
	): array {
		return [
			'page' => $page,
			'problem' => $problem,
			'category' => $category,
			'template' => $template,
			'parameter' => $parameter,
			'entry' => $entry,
		];
	}

	private function isInstanceNamespace( int $ns ): bool {
		$schemaNamespaces = [ NS_CATEGORY, NS_TEMPLATE ];
		if ( defined( 'SMW_NS_PROPERTY' ) ) {
			$schemaNamespaces[] = SMW_NS_PROPERTY;
		}
		if ( defined( 'PF_NS_FORM' ) ) {
			$schemaNamespaces[] = PF_NS_FORM;
		}
		return !in_array( $ns, $schemaNamespaces, true );
	}

	/**
	 * Every template call in the wikitext (nested ones included), with its
	 * named parameters as written. Uses MediaWiki's preprocessor, so
	 * nowiki, comments and nested braces are handled as the parser does.
	 *
	 * @param string $text
	 * @param Title $title
	 * @return list<array{0: string, 1: array<string, string>}> [template name, params]
	 */
	public function templateCalls( string $text, Title $title ): array {
		$parser = $this->parserFactory->create();
		$parser->startExternalParse(
			$title,
			ParserOptions::newFromUser( new UserIdentityValue( 0, '127.0.0.1' ) ),
			Parser::OT_PREPROCESS
		);
		$frame = $parser->getPreprocessor()->newFrame();
		$calls = [];
		$dom = $parser->preprocessToDom( $text );
		if ( $dom instanceof PPNode_Hash_Tree ) {
			$this->collect( $dom, $frame, $calls );
		}
		return $calls;
	}

	private function collect( PPNode_Hash_Tree $node, PPFrame $frame, array &$calls ): void {
		for ( $child = $node->getFirstChild(); $child; $child = $child->getNextSibling() ) {
			if ( !$child instanceof PPNode_Hash_Tree ) {
				continue;
			}
			if ( $child->getName() === 'template' ) {
				$parts = $child->splitTemplate();
				$name = trim( $frame->expand( $parts['title'], PPFrame::RECOVER_ORIG ) );
				$target = Title::newFromText( $name, NS_TEMPLATE );
				if ( $target && $target->getNamespace() === NS_TEMPLATE ) {
					$params = [];
					for ( $i = 0; $i < $parts['parts']->getLength(); $i++ ) {
						$arg = $parts['parts']->item( $i )->splitArg();
						if ( $arg['index'] === '' ) {
							$key = trim( $frame->expand( $arg['name'], PPFrame::RECOVER_ORIG ) );
							$params[$key] = trim( $frame->expand( $arg['value'], PPFrame::RECOVER_ORIG ) );
						}
					}
					$calls[] = [ $target->getText(), $params ];
				}
			}
			$this->collect( $child, $frame, $calls );
		}
	}
}
