<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Api;

use ApiTestCase;
use MediaWiki\Extension\SemanticSchemas\Api\ApiSemanticSchemasGenerate;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestTrait;
use MediaWiki\Extension\SemanticSchemas\Util\Constants;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Title\Title;
use RequestContext;

/**
 * @covers \MediaWiki\Extension\SemanticSchemas\Api\ApiSemanticSchemasGenerate
 * @covers \MediaWiki\Extension\SemanticSchemas\Generator\ArtifactRegenerator
 * @group Database
 */
class ApiSemanticSchemasGenerateTest extends ApiTestCase {
	use SMWIntegrationTestTrait;

	private const BOOK = 'Api generate book';
	private const WORK = 'Api generate work';

	protected function setUp(): void {
		parent::setUp();
		$this->setUpSMW();
	}

	/**
	 * A small schema: the base-configuration sentinel, one property and a
	 * parent and child category.
	 */
	private function installSchema(): void {
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$pages = [
			[ SMW_NS_PROPERTY, 'Has type', 'sentinel' ],
			[ SMW_NS_PROPERTY, 'Has api generate title', '[[Has type::Text]]' ],
			[ NS_CATEGORY, self::WORK, $managed ],
			[ NS_CATEGORY, self::BOOK, $managed . '[[Category:' . self::WORK . ']]' ],
		];
		foreach ( $pages as [ $ns, $name, $text ] ) {
			$this->editPage( Title::makeTitle( $ns, $name ), $text );
			$this->runSMWUpdates();
		}
	}

	/**
	 * Everything regeneration writes: generated template and form pages, the
	 * stored state hashes and the dirty flag.
	 *
	 * @return array
	 */
	private function snapshot(): array {
		$this->runSMWUpdates();
		$services = $this->getServiceContainer();
		$dbr = $services->getConnectionProvider()->getReplicaDatabase();
		$rows = $dbr->newSelectQueryBuilder()
			->select( [ 'page_namespace', 'page_title' ] )
			->from( 'page' )
			->where( [ 'page_namespace' => [ NS_TEMPLATE, PF_NS_FORM ] ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$pages = [];
		$factory = $services->getWikiPageFactory();
		foreach ( $rows as $row ) {
			$title = Title::makeTitle( (int)$row->page_namespace, $row->page_title );
			$pages[$title->getPrefixedText()] = $factory->newFromTitle( $title )->getContent()->serialize();
		}
		ksort( $pages );

		$state = $services->get( 'SemanticSchemas.StateManager' );
		$hashes = array_map( static fn ( $h ) => $h['generated'], $state->getPageHashes() );
		ksort( $hashes );

		return [ 'pages' => $pages, 'hashes' => $hashes, 'dirty' => $state->isDirty() ];
	}

	/** Break the generated artifacts and the stored state. */
	private function corrupt(): void {
		$this->editPage( Title::makeTitle( NS_TEMPLATE, self::BOOK ), 'corrupted' );
		$this->editPage( Title::makeTitle( PF_NS_FORM, self::BOOK ), 'corrupted' );
		$state = $this->getServiceContainer()->get( 'SemanticSchemas.StateManager' );
		$state->setPageHashes( [ 'Category:' . self::BOOK => 'stale-hash' ] );
		$state->setDirty( true );
	}

	private function generateViaSpecialPage(): void {
		$user = static::getTestSysop()->getUser();
		$main = RequestContext::getMain();
		$main->setUser( $user );
		$request = new FauxRequest( [ 'action' => 'generate', 'category' => '' ], true );
		$main->setRequest( $request );
		$request->setVal( 'token', $user->getEditToken() );

		$page = $this->getServiceContainer()->getSpecialPageFactory()->getPage( 'SemanticSchemas' );
		$context = new RequestContext();
		$context->setUser( $user );
		$context->setRequest( $request );
		$context->setTitle( $page->getPageTitle( 'generate' ) );
		$page->setContext( $context );
		$page->execute( 'generate' );
	}

	private function generateViaApi( array $params = [] ): array {
		[ $result ] = $this->doApiRequestWithToken(
			[ 'action' => 'semanticschemas-generate', 'formatversion' => 2 ] + $params,
			null,
			static::getTestSysop()->getUser()
		);
		return $result['semanticschemas-generate'];
	}

	public function testApiLeavesSameStateAsSpecialPage(): void {
		$this->installSchema();

		$this->generateViaSpecialPage();
		$viaSpecial = $this->snapshot();
		$this->assertArrayHasKey( 'Template:' . self::BOOK, $viaSpecial['pages'] );
		$this->assertArrayHasKey( 'Form:' . self::BOOK, $viaSpecial['pages'] );
		$this->assertArrayHasKey( 'Category:' . self::BOOK, $viaSpecial['hashes'] );
		$this->assertFalse( $viaSpecial['dirty'] );

		$this->corrupt();
		$this->assertNotEquals( $viaSpecial, $this->snapshot(), 'corrupt() must change the state' );

		$result = $this->generateViaApi();
		$this->assertSame( 'Success', $result['result'] );
		$this->assertSame( $result['total'], $result['processed'] );
		$this->assertContains( self::BOOK, array_column( $result['categories'], 'name' ) );

		$this->assertEquals( $viaSpecial, $this->snapshot() );

		// And validate reports no drift afterwards.
		[ $validate ] = $this->doApiRequest( [ 'action' => 'semanticschemas-validate', 'formatversion' => 2 ] );
		$this->assertSame( [], $validate['semanticschemas-validate']['modifiedpages'] );
	}

	public function testSingleCategory(): void {
		$this->installSchema();

		$result = $this->generateViaApi( [ 'category' => 'Category:' . self::BOOK ] );
		$this->assertSame( 1, $result['total'] );
		$this->assertSame( self::BOOK, $result['categories'][0]['name'] );
		$this->assertTrue( $result['categories'][0]['success'] );
	}

	public function testUnknownCategory(): void {
		$this->installSchema();
		$this->expectApiErrorCode( 'unknowncategory' );
		$this->generateViaApi( [ 'category' => 'No such category' ] );
	}

	public function testRefusedWithoutGenerateRight(): void {
		$this->setGroupPermissions( 'sysop', 'semanticschemas-generate', false );
		$this->setGroupPermissions( 'user', 'semanticschemas-generate', false );
		$this->expectApiErrorCode( 'permissiondenied' );
		$this->generateViaApi();
	}

	public function testRefusedWithoutEditRight(): void {
		$this->setGroupPermissions( '*', 'edit', false );
		$this->setGroupPermissions( 'user', 'edit', false );
		$this->setGroupPermissions( 'sysop', 'edit', false );
		$this->expectApiErrorCode( 'permissiondenied' );
		$this->generateViaApi();
	}

	public function testRefusedWithoutToken(): void {
		$this->expectApiErrorCode( 'missingparam' );
		$this->doApiRequest(
			[ 'action' => 'semanticschemas-generate' ],
			null,
			false,
			static::getTestSysop()->getUser()
		);
	}

	public function testModuleFlags(): void {
		$module = $this->getServiceContainer()->get( 'SemanticSchemas.ArtifactRegenerator' );
		$api = new ApiSemanticSchemasGenerate(
			new \ApiMain( new RequestContext() ), 'semanticschemas-generate', $module
		);
		$this->assertTrue( $api->mustBePosted() );
		$this->assertTrue( $api->isWriteMode() );
		$this->assertSame( 'csrf', $api->needsToken() );
	}
}
