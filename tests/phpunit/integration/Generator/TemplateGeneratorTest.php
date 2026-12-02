<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Generator;

use MediaWiki\Extension\SemanticSchemas\Generator\TemplateGenerator;
use MediaWiki\Extension\SemanticSchemas\Schema\CategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\InheritanceResolver;
use MediaWiki\Extension\SemanticSchemas\Store\PageCreator;
use MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore;
use MediaWiki\Language\Language;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\SemanticSchemas\Generator\TemplateGenerator
 * @group Database
 */
class TemplateGeneratorTest extends MediaWikiIntegrationTestCase {
	private TemplateGenerator $generator;

	protected function setUp(): void {
		parent::setUp();

		$language = $this->createMock( Language::class );
		$language->method( 'getFormattedNsText' )
			->willReturn( 'Category' );

		$pageCreator = $this->createMock( PageCreator::class );
		$pageCreator->method( 'createOrUpdatePage' )->willReturn( true );

		$this->generator = new TemplateGenerator(
			$pageCreator,
			$this->createMock( WikiPropertyStore::class ),
			$language
		);
	}

	public function testGenerateAllTemplatesSuccessWhenNoErrors(): void {
		$category = new CategoryModel( 'Person' );
		$resolver = new InheritanceResolver( [ 'Person' => $category ] );
		$result = $this->generator->generateAllTemplates( $category, $resolver );

		$this->assertSame( [], $result['errors'] );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'created', $result['display'] );
	}

	public function testGenerateAllTemplatesReportsFailedDisplayWrite(): void {
		$pageCreator = $this->createMock( PageCreator::class );
		$pageCreator->method( 'createOrUpdatePage' )->willReturn( false );
		$language = $this->createMock( Language::class );
		$language->method( 'getFormattedNsText' )->willReturn( 'Category' );
		$generator = new TemplateGenerator(
			$pageCreator, $this->createMock( WikiPropertyStore::class ), $language
		);

		$category = new CategoryModel( 'Person' );
		$result = $generator->generateAllTemplates(
			$category, new InheritanceResolver( [ 'Person' => $category ] )
		);

		$this->assertFalse( $result['success'] );
		$this->assertSame( 'error', $result['display'] );
	}
}
