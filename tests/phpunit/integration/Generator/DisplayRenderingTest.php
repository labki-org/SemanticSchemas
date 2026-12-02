<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Generator;

use MediaWiki\Extension\SemanticSchemas\Generator\TemplateGenerator;
use MediaWiki\Extension\SemanticSchemas\Schema\CategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\FieldModel;
use MediaWiki\Extension\SemanticSchemas\Schema\InheritanceResolver;
use MediaWiki\Extension\SemanticSchemas\Schema\PropertyModel;
use MediaWiki\Extension\SemanticSchemas\Store\PageCreator;
use MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestCase;
use MediaWiki\Title\Title;

/**
 * Renders pages through generated templates and checks what readers see.
 *
 * Wikis rely on these behaviours: a page shows one row per visible field,
 * links its page values, lists the pages that point to it, lists its
 * subobjects, and hands its values to a custom display template when the
 * category names one. Regeneration leaves a customized display alone.
 *
 * @covers \MediaWiki\Extension\SemanticSchemas\Generator\TemplateGenerator
 * @group Database
 */
class DisplayRenderingTest extends SMWIntegrationTestCase {

	private TemplateGenerator $generator;

	protected function setUp(): void {
		parent::setUp();

		// The shipped Category/* and Property/* templates that generated
		// displays call.
		$dir = __DIR__ . '/../../../../resources/base-config/templates';
		foreach ( glob( "$dir/{Category,Property}/*.wikitext", GLOB_BRACE ) as $path ) {
			$page = substr( $path, strlen( $dir ) + 1, -strlen( '.wikitext' ) );
			$this->editPage( Title::makeTitle( NS_TEMPLATE, $page ), file_get_contents( $path ) );
		}
		$this->runSMWUpdates();

		$properties = [
			'Has title' => new PropertyModel( 'Has title', [ 'datatype' => 'Text', 'label' => 'Title' ] ),
			'Has author' => new PropertyModel( 'Has author', [
				'datatype' => 'Page',
				'label' => 'Author',
				'inverseLabel' => 'Books written',
			] ),
			'Has secret' => new PropertyModel( 'Has secret', [ 'datatype' => 'Text', 'hidden' => true ] ),
			'Has chapter title' => new PropertyModel( 'Has chapter title', [ 'datatype' => 'Text' ] ),
		];
		$propertyStore = $this->createMock( WikiPropertyStore::class );
		$propertyStore->method( 'readProperty' )
			->willReturnCallback( static fn ( string $name ) => $properties[$name] ?? null );

		$services = $this->getServiceContainer();
		$this->generator = new TemplateGenerator(
			new PageCreator( $services->getWikiPageFactory() ),
			$propertyStore,
			$services->getContentLanguage()
		);
	}

	/**
	 * Generate the templates of every category given, as regenerateArtifacts does.
	 *
	 * @param CategoryModel ...$categories
	 * @return array<string, array> generateAllTemplates() result per category
	 */
	private function generate( CategoryModel ...$categories ): array {
		$byName = [];
		foreach ( $categories as $category ) {
			$byName[$category->getName()] = $category;
		}
		$resolver = new InheritanceResolver( $byName );
		$results = [];
		foreach ( $byName as $name => $category ) {
			$results[$name] = $this->generator->generateAllTemplates( $category, $resolver );
			$this->assertSame( [], $results[$name]['errors'] );
		}
		return $results;
	}

	/**
	 * Save a page and finish SMW's processing before the next save, as
	 * SMWIntegrationTestCase::runSMWUpdates() describes.
	 */
	private function save( string $page, string $text ): void {
		$this->editPage( $page, $text );
		$this->runSMWUpdates();
	}

	private function render( string $page ): string {
		$this->runSMWUpdates();
		$wikiPage = $this->getServiceContainer()->getWikiPageFactory()
			->newFromTitle( Title::newFromText( $page ) );
		return $wikiPage->getParserOutput( $wikiPage->makeParserOptions( 'canonical' ), null, true )
			->getRawText();
	}

	private static function book( array $display = [] ): CategoryModel {
		return new CategoryModel( 'Book', [
			'properties' => [
				new FieldModel( 'Has title', true, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has author', false, FieldModel::TYPE_PROPERTY ),
				new FieldModel( 'Has secret', false, FieldModel::TYPE_PROPERTY ),
			],
			'subobjects' => [
				new FieldModel( 'Chapter', false, FieldModel::TYPE_SUBOBJECT ),
			],
			'display' => $display,
		] );
	}

	private static function chapter( array $display = [] ): CategoryModel {
		return new CategoryModel( 'Chapter', [
			'properties' => [
				new FieldModel( 'Has chapter title', true, FieldModel::TYPE_PROPERTY ),
			],
			'display' => $display,
		] );
	}

	private const BOOK_PAGE = "{{Book|has_title=Dune|has_author=Frank Herbert|has_secret=s3cret}}\n"
		. "{{Chapter/subobject|has_chapter_title=Arrakis}}";

	public function testGeneratedDisplayShowsVisibleFieldsAndLinksPages(): void {
		$this->generate( self::book(), self::chapter() );
		$this->save( 'Dune book', self::BOOK_PAGE );

		$html = $this->render( 'Dune book' );

		$this->assertStringContainsString( 'wikitable', $html );
		$this->assertMatchesRegularExpression( '/<th>Title\s*<\/th>\s*<td>\s*Dune/', $html );
		$this->assertStringContainsString( 'title="Frank Herbert', $html, 'page values are links' );
		$this->assertStringNotContainsString( 's3cret', $html, 'hidden properties are not shown' );
	}

	public function testSubobjectsAreListedThroughTheirDisplayTemplate(): void {
		$this->generate( self::book(), self::chapter() );
		$this->save( 'Dune book', self::BOOK_PAGE );

		$html = $this->render( 'Dune book' );

		$this->assertMatchesRegularExpression( '/<h3[^>]*>Chapter<\/h3>/', $html );
		$this->assertStringContainsString( 'Arrakis', $html );
	}

	public function testSubobjectDisplayTemplateReceivesCategoryAndPage(): void {
		$this->save( 'Template:ChapterList', '<includeonly>LIST[{{{category|}}}/{{{page|}}}]</includeonly>' );
		$this->generate( self::book(), self::chapter( [ 'subobjectTemplate' => 'ChapterList' ] ) );
		$this->save( 'Dune book', self::BOOK_PAGE );

		$html = $this->render( 'Dune book' );

		$this->assertStringContainsString( 'LIST[Chapter/Dune book]', $html );
		$this->assertDoesNotMatchRegularExpression( '/<h3[^>]*>Chapter<\/h3>/', $html );
	}

	public function testBacklinksListPagesThatPointHere(): void {
		$person = new CategoryModel( 'Person', [ 'backlinksFor' => [ 'Has author' ] ] );
		$this->generate( self::book(), self::chapter(), $person );
		$this->save( 'Frank Herbert', '{{Person}}' );
		$this->save( 'Nobody', '{{Person}}' );
		$this->save( 'Dune book', self::BOOK_PAGE );

		$html = $this->render( 'Frank Herbert' );
		$this->assertStringContainsString( 'Backlinks', $html );
		$this->assertStringContainsString( 'Books written', $html );
		$this->assertStringContainsString( 'title="Dune book"', $html );

		$html = $this->render( 'Nobody' );
		$this->assertStringContainsString( 'wikitable', $html );
		$this->assertStringNotContainsString( 'Backlinks', $html, 'no section without backlinks' );
	}

	public function testCustomDisplayTemplateReceivesEveryFieldAsNamedParameter(): void {
		$this->save(
			'Template:BookCard',
			'<includeonly>CARD[{{{has_title|}}}/{{{has_author|}}}/{{{has_secret|}}}]</includeonly>'
		);
		$results = $this->generate( self::book( [ 'template' => 'Template:BookCard' ] ), self::chapter() );
		$this->save( 'Dune book', self::BOOK_PAGE );

		$html = $this->render( 'Dune book' );

		$this->assertSame( 'none', $results['Book']['display'] );
		$this->assertStringContainsString( 'CARD[Dune/Frank Herbert/s3cret]', $html );
		// The subobject list still follows the custom display.
		$this->assertStringContainsString( 'Arrakis', $html );
	}

	public function testDisplayFormatNoneShowsNothing(): void {
		$results = $this->generate( self::book( [ 'format' => 'none' ] ), self::chapter() );
		$this->save( 'Dune book', self::BOOK_PAGE );

		$this->assertSame( 'none', $results['Book']['display'] );
		$this->assertStringNotContainsString( 'Dune', $this->render( 'Dune book' ) );
	}

	public function testRegenerationUpdatesGeneratedDisplayButKeepsCustomizedOne(): void {
		$this->assertSame( 'created', $this->generate( self::book(), self::chapter() )['Book']['display'] );
		$this->assertSame( 'updated', $this->generate( self::book(), self::chapter() )['Book']['display'] );

		$this->save( 'Template:Book/display', '<includeonly>MINE[{{{has_title|}}}]</includeonly>' );
		$result = $this->generate( self::book(), self::chapter() )['Book'];

		$this->assertSame( 'preserved', $result['display'] );
		$this->assertTrue( $result['success'] );
		$this->assertCount( 1, $result['warnings'] );

		$this->save( 'Dune book', self::BOOK_PAGE );
		$this->assertStringContainsString( 'MINE[Dune]', $this->render( 'Dune book' ) );
	}
}
