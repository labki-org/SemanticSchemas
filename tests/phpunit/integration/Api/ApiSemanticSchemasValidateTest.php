<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Api;

use ApiTestCase;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestTrait;
use MediaWiki\Extension\SemanticSchemas\Util\Constants;
use MediaWiki\Title\Title;
use Wikimedia\Rdbms\IDBAccessObject;

/**
 * @covers \MediaWiki\Extension\SemanticSchemas\Api\ApiSemanticSchemasValidate
 * @covers \MediaWiki\Extension\SemanticSchemas\Schema\OntologyInspector
 * @group Database
 */
class ApiSemanticSchemasValidateTest extends ApiTestCase {
	use SMWIntegrationTestTrait;

	protected function setUp(): void {
		parent::setUp();
		$this->setUpSMW();
	}

	/** The base configuration sentinel the module (and special page) requires. */
	private function installSentinel(): void {
		$this->editPage( Title::makeTitle( SMW_NS_PROPERTY, 'Has type' ), 'sentinel' );
	}

	/**
	 * A schema with one error (unknown parent category) and warnings
	 * (no properties, no form configuration).
	 */
	private function createBrokenSchema(): void {
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$this->editPage(
			Title::makeTitle( NS_CATEGORY, 'Api validate child' ),
			$managed . '[[Category:Api validate missing parent]]'
		);
		$this->runSMWUpdates();
	}

	private function validate(): array {
		[ $result ] = $this->doApiRequest(
			[ 'action' => 'semanticschemas-validate', 'formatversion' => 2 ],
			null, false, static::getTestUser()->getUser()
		);
		return $result['semanticschemas-validate'];
	}

	private function stateRevisionId(): int {
		$title = $this->getServiceContainer()->get( 'SemanticSchemas.StateManager' )->getPageTitle();
		return Title::makeTitle( $title->getNamespace(), $title->getDBkey() )
			->getLatestRevID( IDBAccessObject::READ_LATEST );
	}

	public function testReportMatchesSpecialPageValidator(): void {
		$this->installSentinel();
		$this->createBrokenSchema();

		$report = $this->validate();

		// The special page's validate tab calls validateWikiState(); with no
		// stored hashes it writes nothing, so both views are comparable.
		$expected = $this->getServiceContainer()
			->get( 'SemanticSchemas.OntologyInspector' )
			->validateWikiState();

		$this->assertSame( $expected['errors'], $report['errors'] );
		$this->assertSame( $expected['warnings'], $report['warnings'] );
		$this->assertSame( $expected['modifiedPages'], $report['modifiedpages'] );
		$this->assertSame( count( $expected['errors'] ), $report['errorcount'] );
		$this->assertSame( count( $expected['warnings'] ), $report['warningcount'] );

		// Discriminating: the seeded schema really has an error and a warning.
		$this->assertNotEmpty( $report['errors'] );
		$this->assertStringContainsString( 'Api validate missing parent', implode( "\n", $report['errors'] ) );
		$this->assertContains( "Category 'Api validate child': no properties defined", $report['warnings'] );
	}

	public function testReportsDriftWithoutWritingState(): void {
		$this->installSentinel();
		$this->createBrokenSchema();

		$stateManager = $this->getServiceContainer()->get( 'SemanticSchemas.StateManager' );
		$stateManager->setPageHashes( [ 'Category:Api validate child' => 'stale-hash' ] );
		$before = $this->stateRevisionId();
		$this->assertGreaterThan( 0, $before );

		$report = $this->validate();

		$this->assertSame( [ 'Category:Api validate child' ], $report['modifiedpages'] );
		$this->assertSame( 1, $report['modifiedcount'] );
		$this->assertStringContainsString(
			'Pages modified outside SemanticSchemas: Category:Api validate child',
			implode( "\n", $report['warnings'] )
		);
		$this->assertSame( $before, $this->stateRevisionId(), 'API must not edit the state page' );
		$this->assertFalse( $stateManager->isDirty(), 'API must not set the dirty flag' );

		// The special page path still records the drift.
		$this->getServiceContainer()->get( 'SemanticSchemas.OntologyInspector' )->validateWikiState();
		$this->assertTrue( $stateManager->isDirty() );
	}

	public function testRequiresReadRight(): void {
		$this->installSentinel();
		$this->setGroupPermissions( '*', 'read', false );
		$this->setGroupPermissions( 'user', 'read', false );
		$this->expectApiErrorCode( 'readapidenied' );
		$this->validate();
	}

	public function testRequiresViewRightLikeTheSpecialPage(): void {
		$this->installSentinel();
		$this->setGroupPermissions( 'user', 'semanticschemas-view', false );
		$this->expectApiErrorCode( 'permissiondenied' );
		$this->validate();
	}

	public function testBasicGrantIncludesViewRight(): void {
		$grants = $this->getServiceContainer()->getMainConfig()->get( 'GrantPermissions' );
		$this->assertTrue( $grants['basic']['semanticschemas-view'] ?? false );
	}

	public function testFailsWithoutBaseConfiguration(): void {
		$this->expectApiErrorCode( 'semanticschemas-not-installed' );
		$this->validate();
	}
}
