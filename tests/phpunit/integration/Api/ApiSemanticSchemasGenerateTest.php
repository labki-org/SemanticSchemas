<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Api;

use ApiTestCase;
use ApiUsageException;
use MediaWiki\Extension\SemanticSchemas\Generator\ArtifactRegenerator;
use MediaWiki\Extension\SemanticSchemas\Generator\FormGenerator;
use MediaWiki\Extension\SemanticSchemas\Store\StateManager;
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
		$this->assertSame( [], $this->modifiedPages() );
	}

	private function modifiedPages(): array {
		$this->runSMWUpdates();
		[ $validate ] = $this->doApiRequest(
			[ 'action' => 'semanticschemas-validate', 'formatversion' => 2 ],
			null, false, static::getTestUser()->getUser()
		);
		return $validate['semanticschemas-validate']['modifiedpages'];
	}

	/**
	 * Replace the regeneration service, e.g. with a mocked collaborator.
	 *
	 * @param array $overrides 'formGenerator' and/or 'stateManager'
	 */
	private function useRegenerator( array $overrides ): void {
		$services = $this->getServiceContainer();
		$this->setService( 'SemanticSchemas.ArtifactRegenerator', new ArtifactRegenerator(
			$services->get( 'SemanticSchemas.WikiCategoryStore' ),
			$services->get( 'SemanticSchemas.WikiPropertyStore' ),
			$services->get( 'SemanticSchemas.TemplateGenerator' ),
			$overrides['formGenerator'] ?? $services->get( 'SemanticSchemas.FormGenerator' ),
			$overrides['stateManager'] ?? $services->get( 'SemanticSchemas.StateManager' ),
			$services->getObjectCacheFactory(),
			$services->getMainConfig()
		) );
	}

	public function testSingleCategory(): void {
		$this->installSchema();

		$result = $this->generateViaApi( [ 'category' => 'Category:' . self::BOOK ] );
		$this->assertSame( 'Success', $result['result'] );
		$this->assertSame( 1, $result['total'] );
		$this->assertSame( self::BOOK, $result['categories'][0]['name'] );
		$this->assertTrue( $result['categories'][0]['success'] );
	}

	public static function categorySpellingProvider(): array {
		return [
			'lower-case first letter' => [ 'api generate book' ],
			'underscores' => [ 'Api_generate_book' ],
			'prefix and underscores' => [ 'category:Api_generate_book' ],
		];
	}

	/**
	 * @dataProvider categorySpellingProvider
	 */
	public function testCategoryNameIsNormalised( string $spelling ): void {
		$this->installSchema();
		$result = $this->generateViaApi( [ 'category' => $spelling ] );
		$this->assertSame( [ self::BOOK ], array_column( $result['categories'], 'name' ) );
	}

	public static function badCategoryProvider(): array {
		return [
			'unknown' => [ 'No such category' ],
			'fragment' => [ self::BOOK . '#x' ],
			'invalid title' => [ 'Bad[name]' ],
		];
	}

	/**
	 * @dataProvider badCategoryProvider
	 */
	public function testUnknownCategory( string $category ): void {
		$this->installSchema();
		$this->expectApiErrorCode( 'unknowncategory' );
		$this->generateViaApi( [ 'category' => $category ] );
	}

	public function testUnknownCategoryDoesNotSpendRateLimit(): void {
		$this->installSchema();
		$this->overrideConfigValue( 'SemanticSchemasRateLimitPerHour', 1 );
		$user = static::getTestUser()->getUser();
		$call = function ( string $category ) use ( $user ): string {
			try {
				$this->doApiRequestWithToken(
					[ 'action' => 'semanticschemas-generate', 'category' => $category ], null, $user
				);
				return 'ok';
			} catch ( ApiUsageException $e ) {
				return self::apiExceptionHasCode( $e, 'ratelimited' ) ? 'ratelimited' : 'other';
			}
		};
		$this->assertSame( 'other', $call( 'No such category' ) );
		$this->assertSame( 'other', $call( 'No such category' ) );
		$this->assertSame( 'ok', $call( self::BOOK ) );
		$this->assertSame( 'ratelimited', $call( self::BOOK ) );
	}

	public function testSingleCategoryLeavesOtherDriftVisible(): void {
		$this->installSchema();
		$this->assertSame( 'Success', $this->generateViaApi()['result'] );
		$this->assertSame( [], $this->modifiedPages() );

		// Change WORK's schema, then regenerate only BOOK.
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$this->editPage( Title::makeTitle( NS_CATEGORY, self::WORK ), $managed . '[[Category:Api generate other]]' );
		$this->runSMWUpdates();
		$this->assertSame( [ 'Category:' . self::WORK ], $this->modifiedPages() );

		$this->generateViaApi( [ 'category' => self::BOOK ] );
		$this->assertSame( [ 'Category:' . self::WORK ], $this->modifiedPages() );
	}

	public function testSingleCategoryRecordsOnlyItsOwnHash(): void {
		$this->installSchema();
		$this->assertSame( 'Success', $this->generateViaApi()['result'] );

		// Change both categories, then regenerate only BOOK (a leaf).
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$this->editPage( Title::makeTitle( NS_CATEGORY, self::WORK ), $managed . '[[Category:Api generate other]]' );
		$this->editPage( Title::makeTitle( NS_CATEGORY, self::BOOK ),
			$managed . '[[Category:' . self::WORK . ']][[Has description::Changed]]' );
		$this->runSMWUpdates();
		$this->assertSame(
			[ 'Category:' . self::BOOK, 'Category:' . self::WORK ],
			$this->sorted( $this->modifiedPages() )
		);

		$result = $this->generateViaApi( [ 'category' => self::BOOK ] );
		$this->assertSame( 'Success', $result['result'] );
		$this->assertTrue( $result['staterecorded'] );
		$this->assertSame( [ 'Category:' . self::WORK ], $this->modifiedPages() );
	}

	public function testSingleCategoryWithDescendantsRecordsNothing(): void {
		$this->installSchema();
		$this->assertSame( 'Success', $this->generateViaApi()['result'] );

		// Give the parent a property: BOOK inherits it, so BOOK's form is stale
		// after regenerating WORK alone.
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$this->editPage( Title::makeTitle( NS_CATEGORY, self::WORK ),
			$managed . "{{#subobject:\n |@category=Property field\n | For property = Property:Has api generate title\n"
			. " | Is required = false\n | Has sort order = 1\n}}" );
		$this->runSMWUpdates();
		$this->assertSame( [ 'Category:' . self::WORK ], $this->modifiedPages() );

		[ $data ] = $this->doApiRequestWithToken(
			[ 'action' => 'semanticschemas-generate', 'category' => self::WORK, 'formatversion' => 2 ],
			null,
			static::getTestSysop()->getUser()
		);
		$result = $data['semanticschemas-generate'];
		$this->assertSame( 'Success', $result['result'] );
		$this->assertFalse( $result['staterecorded'] );
		$this->assertStringContainsString( 'inherit from', json_encode( $data['warnings'] ?? [] ) );
		$this->assertSame( [ 'Category:' . self::WORK ], $this->modifiedPages() );

		// A full run then records everything.
		$this->assertSame( 'Success', $this->generateViaApi()['result'] );
		$this->assertSame( [], $this->modifiedPages() );
	}

	private function sorted( array $list ): array {
		sort( $list );
		return $list;
	}

	public function testFailedFormLeavesStateUntouched(): void {
		$this->installSchema();
		$services = $this->getServiceContainer();
		$realForms = $services->get( 'SemanticSchemas.FormGenerator' );
		$forms = $this->createMock( FormGenerator::class );
		$forms->method( 'generateAndSaveForm' )->willReturnCallback(
			static fn ( $effective ) => $effective->getName() === self::BOOK
				? false : $realForms->generateAndSaveForm( $effective )
		);
		$forms->method( 'generateAndSaveCompositeForm' )->willReturnCallback(
			static fn ( $effective, $resolver ) => $realForms->generateAndSaveCompositeForm( $effective, $resolver )
		);
		$this->useRegenerator( [ 'formGenerator' => $forms ] );

		$state = $services->get( 'SemanticSchemas.StateManager' );
		$state->setPageHashes( [ 'Category:' . self::BOOK => 'stale-hash' ] );
		$state->setDirty( true );

		$result = $this->generateViaApi();

		$this->assertSame( 'Partial', $result['result'] );
		$this->assertFalse( $result['staterecorded'] );
		$book = array_values( array_filter( $result['categories'], static fn ( $c ) => $c['name'] === self::BOOK ) )[0];
		$this->assertFalse( $book['success'] );
		$this->assertContains( 'Failed to save the form', $book['errors'] );
		$this->assertSame( 'stale-hash', $state->getPageHashes()['Category:' . self::BOOK]['generated'] );
		$this->assertTrue( $state->isDirty() );
		$this->assertSame( [ 'Category:' . self::BOOK ], $this->modifiedPages() );
	}

	public function testFailedStateSaveIsReported(): void {
		$this->installSchema();
		$real = $this->getServiceContainer()->get( 'SemanticSchemas.StateManager' );
		$state = $this->createMock( StateManager::class );
		$state->method( 'setPageHashes' )->willReturn( false );
		$state->method( 'clearDirty' )->willReturn( false );
		$state->method( 'getPageTitle' )->willReturn( $real->getPageTitle() );
		$this->useRegenerator( [ 'stateManager' => $state ] );

		[ $data ] = $this->doApiRequestWithToken(
			[ 'action' => 'semanticschemas-generate', 'formatversion' => 2 ],
			null,
			static::getTestSysop()->getUser()
		);

		$result = $data['semanticschemas-generate'];
		$this->assertSame( 'Partial', $result['result'] );
		$this->assertSame( $result['total'], $result['processed'] );
		$this->assertFalse( $result['staterecorded'] );
		$this->assertStringContainsString( 'could not be saved', json_encode( $data['warnings'] ?? [] ) );
	}

	public function testRefusedForBlockedUser(): void {
		$this->installSchema();
		$user = static::getTestUser()->getUser();
		$this->getServiceContainer()->getBlockUserFactory()
			->newBlockUser( $user, static::getTestSysop()->getAuthority(), 'infinity', 'test' )
			->placeBlock();
		$this->expectApiErrorCode( 'blocked' );
		$this->doApiRequestWithToken( [ 'action' => 'semanticschemas-generate' ], null, $user );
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

	public function testGrantForBots(): void {
		$config = $this->getServiceContainer()->getMainConfig();
		$this->assertTrue( $config->get( 'GrantPermissions' )['semanticschemas-generate']['semanticschemas-generate'] );
		$this->assertSame( 'vandalism', $config->get( 'GrantRiskGroups' )['semanticschemas-generate'] );
	}
}
