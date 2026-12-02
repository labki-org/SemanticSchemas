<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Store;

use MediaWiki\Extension\SemanticSchemas\Schema\PropertyModel;
use MediaWiki\Extension\SemanticSchemas\Store\PageCreator;
use MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestCase;
use MediaWiki\Title\Title;

/**
 * @covers \MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore
 * @group Database
 */
class WikiPropertyStoreTest extends SMWIntegrationTestCase {

	private WikiPropertyStore $propertyStore;
	private PageCreator $pageCreator;

	protected function setUp(): void {
		parent::setUp();

		$services = $this->getServiceContainer();
		$this->pageCreator = new PageCreator(
			$services->getWikiPageFactory(),
		);
		$this->propertyStore = new WikiPropertyStore(
			$services->getConnectionProvider(),
		);
	}

	/* =========================================================================
	 * READ PROPERTY
	 * ========================================================================= */

	public function testReadPropertyReturnsNullForNonExistent(): void {
		$result = $this->propertyStore->readProperty( 'Has nonexistent prop ' . uniqid() );

		$this->assertNull( $result );
	}

	public function testReadPropertyReturnsPropertyModel(): void {
		$name = 'Has readable prop ' . uniqid();
		$title = Title::makeTitle( SMW_NS_PROPERTY, $name );
		$this->pageCreator->createOrUpdatePage( $title,
			'[[Has type::Text]] [[Has description::Readable property]]',
			''
		);

		$this->runSMWUpdates();

		$result = $this->propertyStore->readProperty( $name );

		$this->assertInstanceOf( PropertyModel::class, $result );
		$this->assertEquals( $name, $result->getName() );
	}

	/**
	 * @dataProvider provideDeclaredTypes
	 */
	public function testReadPropertyUsesDeclaredDatatype( string $type ): void {
		$name = 'Has typed prop ' . uniqid();
		$this->pageCreator->createOrUpdatePage( Title::makeTitle( SMW_NS_PROPERTY, $name ),
			"[[Has type::$type]]",
			''
		);
		$this->runSMWUpdates();

		$result = $this->propertyStore->readProperty( $name );

		$this->assertSame( $type, $result->getDatatype() );
		$this->assertSame( $type === 'Page', $result->isPageType() );
	}

	public static function provideDeclaredTypes(): array {
		return [ 'Text' => [ 'Text' ], 'Date' => [ 'Date' ], 'URL' => [ 'URL' ], 'Page' => [ 'Page' ] ];
	}
}
