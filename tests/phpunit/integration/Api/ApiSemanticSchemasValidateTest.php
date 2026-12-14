<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Api;

use ApiMain;
use ApiUsageException;
use MediaWiki\Extension\SemanticSchemas\Api\ApiSemanticSchemasValidate;
use MediaWiki\Extension\SemanticSchemas\Store\PageCreator;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestCase;
use MediaWiki\Extension\SemanticSchemas\Util\Constants;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use RequestContext;
use Wikimedia\Rdbms\IDBAccessObject;

/**
 * @covers \MediaWiki\Extension\SemanticSchemas\Api\ApiSemanticSchemasValidate
 * @covers \MediaWiki\Extension\SemanticSchemas\Schema\OntologyInspector
 * @group Database
 */
class ApiSemanticSchemasValidateTest extends SMWIntegrationTestCase {

	private PageCreator $pageCreator;

	protected function setUp(): void {
		parent::setUp();
		$this->pageCreator = $this->getServiceContainer()->get( 'SemanticSchemas.PageCreator' );
	}

	private function createPage( int $ns, string $name, string $text ): void {
		$this->pageCreator->createOrUpdatePage( Title::makeTitleSafe( $ns, $name ), $text, 'test' );
	}

	/** The base configuration sentinel the module (and special page) requires. */
	private function installSentinel(): void {
		$this->createPage( SMW_NS_PROPERTY, 'Has type', 'sentinel' );
	}

	/**
	 * A schema with one error (unknown parent category) and warnings
	 * (no properties, no form configuration).
	 */
	private function createBrokenSchema(): void {
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$this->createPage( NS_CATEGORY, 'Api validate child', $managed . '[[Category:Api validate missing parent]]' );
		$this->runSMWUpdates();
	}

	private function callApi( ?User $user = null ): array {
		$context = new RequestContext();
		$context->setRequest( new FauxRequest( [
			'action' => 'semanticschemas-validate',
			'format' => 'json',
			'formatversion' => 2,
		] ) );
		$context->setUser( $user ?? static::getTestUser()->getUser() );

		$main = new ApiMain( $context );
		$main->execute();
		return $main->getResult()->getResultData( null, [ 'Strip' => 'all' ] );
	}

	private function stateRevisionId(): int {
		$title = $this->getServiceContainer()->get( 'SemanticSchemas.StateManager' )->getPageTitle();
		return Title::makeTitle( $title->getNamespace(), $title->getDBkey() )
			->getLatestRevID( IDBAccessObject::READ_LATEST );
	}

	public function testReportMatchesSpecialPageValidator(): void {
		$this->installSentinel();
		$this->createBrokenSchema();

		$report = $this->callApi()['semanticschemas-validate'];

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

		$report = $this->callApi()['semanticschemas-validate'];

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

		$this->expectException( ApiUsageException::class );
		$this->callApi();
	}

	public function testFailsWithoutBaseConfiguration(): void {
		$this->expectException( ApiUsageException::class );
		$this->callApi();
	}

	public function testIsReadOnlyModule(): void {
		$main = new ApiMain( new RequestContext() );
		$module = $main->getModuleManager()->getModule( 'semanticschemas-validate' );

		$this->assertInstanceOf( ApiSemanticSchemasValidate::class, $module );
		$this->assertFalse( $module->isWriteMode() );
		$this->assertFalse( $module->mustBePosted() );
		$this->assertFalse( $module->needsToken() );
	}
}
