<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Api;

use ApiTestCase;
use MediaWiki\Extension\SemanticSchemas\Schema\CategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\FieldModel;
use MediaWiki\Extension\SemanticSchemas\Store\WikiCategoryStore;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestTrait;
use MediaWiki\Title\Title;

/**
 * @covers \MediaWiki\Extension\SemanticSchemas\Api\ApiSemanticSchemasAudit
 * @covers \MediaWiki\Extension\SemanticSchemas\Service\InstanceAuditor
 * @group Database
 */
class ApiSemanticSchemasAuditTest extends ApiTestCase {
	use SMWIntegrationTestTrait;

	protected function setUp(): void {
		parent::setUp();
		$this->setUpSMW();

		// Schema: Book (required title, optional author) inherits Work
		// (optional year); Chapter is a subobject type (required title).
		$categories = [
			'Work' => new CategoryModel( 'Work', [
				'properties' => [ new FieldModel( 'Has year', false, FieldModel::TYPE_PROPERTY ) ],
			] ),
			'Book' => new CategoryModel( 'Book', [
				'parents' => [ 'Work' ],
				'properties' => [
					new FieldModel( 'Has title', true, FieldModel::TYPE_PROPERTY ),
					new FieldModel( 'Has author', false, FieldModel::TYPE_PROPERTY ),
				],
				'subobjects' => [ new FieldModel( 'Chapter', false, FieldModel::TYPE_SUBOBJECT ) ],
			] ),
			'Chapter' => new CategoryModel( 'Chapter', [
				'properties' => [ new FieldModel( 'Has chapter title', true, FieldModel::TYPE_PROPERTY ) ],
			] ),
		];
		$store = $this->createMock( WikiCategoryStore::class );
		$store->method( 'getAllCategories' )->willReturn( $categories );
		$this->setService( 'SemanticSchemas.WikiCategoryStore', $store );

		$pages = [
			// Clean: inherited field, nested call in a value, comment ignored.
			'Good book' => "{{Book|has_title=Dune|has_year={{#expr:1960+5}}<!-- |old_param=x -->}}\n" .
				"{{Chapter/subobject|has_chapter_title=One}}\n[[Category:Book]]",
			// Renamed field (has_writer), empty required, bad subobject entry 2.
			'Bad book' => "{{Book|has_title= |has_writer=Herbert|has_author=Frank}}\n" .
				"{{Chapter/subobject|has_chapter_title=One}}\n" .
				"{{Chapter/subobject|has_chapter_name=Two}}\n[[Category:Book]]",
			// Not in a schema category: not audited.
			'Loose page' => '{{Book|has_bogus=1}}',
		];
		foreach ( $pages as $name => $text ) {
			$this->editPage( Title::newFromText( $name ), $text );
			$this->runSMWUpdates();
		}
		// Schema pages are not instance pages.
		$this->editPage( Title::makeTitle( NS_TEMPLATE, 'Book' ), "{{Book|x=1}}[[Category:Book]]" );
	}

	private function audit( array $params = [] ): array {
		[ $result ] = $this->doApiRequest( [ 'action' => 'semanticschemas-audit', 'formatversion' => 2 ] + $params );
		return $result['semanticschemas-audit'];
	}

	private static function brief( array $problems ): array {
		return array_map(
			static fn ( $p ) => "{$p['page']}|{$p['problem']}|{$p['template']}#{$p['entry']}|{$p['parameter']}",
			$problems
		);
	}

	public function testReportsUnknownAndMissingRequired(): void {
		$report = $this->audit();

		$this->assertSame( [
			'Bad book|unknown parameter|Book#1|has_writer',
			'Bad book|missing required|Book#1|has_title',
			'Bad book|unknown parameter|Chapter/subobject#2|has_chapter_name',
			'Bad book|missing required|Chapter/subobject#2|has_chapter_title',
		], self::brief( $report['problems'] ) );
		$this->assertSame( 4, $report['problemcount'] );
		$this->assertSame( 2, $report['pageschecked'] );
		$this->assertSame( 'Chapter', $report['problems'][2]['category'] );
	}

	public function testSingleCategory(): void {
		$this->assertSame( 0, $this->audit( [ 'category' => 'Category:Chapter' ] )['pageschecked'] );
		$this->assertSame( 4, $this->audit( [ 'category' => 'Book' ] )['problemcount'] );
	}

	public function testUnknownCategory(): void {
		$this->expectApiErrorCode( 'unknowncategory' );
		$this->audit( [ 'category' => 'No such category' ] );
	}

	public function testRequiresReadRight(): void {
		$this->setGroupPermissions( '*', 'read', false );
		$this->setGroupPermissions( 'user', 'read', false );
		$this->expectApiErrorCode( 'readapidenied' );
		$this->doApiRequest( [ 'action' => 'semanticschemas-audit' ], null, false,
			static::getTestUser()->getUser() );
	}
}
