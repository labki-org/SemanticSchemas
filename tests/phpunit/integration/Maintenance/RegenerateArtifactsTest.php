<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Maintenance;

use MediaWiki\Extension\SemanticSchemas\Generator\ArtifactRegenerator;
use MediaWiki\Extension\SemanticSchemas\Generator\FormGenerator;
use MediaWiki\Extension\SemanticSchemas\Maintenance\RegenerateArtifacts;
use MediaWiki\Extension\SemanticSchemas\Store\StateManager;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestCase;
use MediaWiki\Extension\SemanticSchemas\Util\Constants;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\Title\Title;
use Wikimedia\TestingAccessWrapper;

require_once __DIR__ . '/../../../../maintenance/regenerateArtifacts.php';

/**
 * Tests for the regenerateArtifacts.php maintenance script.
 *
 * @group Database
 * @covers \MediaWiki\Extension\SemanticSchemas\Maintenance\RegenerateArtifacts
 * @covers \MediaWiki\Extension\SemanticSchemas\Generator\ArtifactRegenerator
 */
class RegenerateArtifactsTest extends SMWIntegrationTestCase {

	/**
	 * Run the script and return [output, exception or null].
	 *
	 * @param array $options
	 * @return array{0: string, 1: ?\Throwable}
	 */
	private function runScript( array $options = [] ): array {
		$maintenance = new RegenerateArtifacts();
		$maintenance->setName( 'regenerateArtifacts' );
		// MW 1.46+ only turns fatalError() into a throw when isTesting is
		// set (MaintenanceBaseTestCase does this); otherwise it exit()s and
		// takes the whole PHPUnit run down with it.
		if ( property_exists( Maintenance::class, 'isTesting' ) ) {
			TestingAccessWrapper::newFromObject( $maintenance )->isTesting = true;
		}
		$maintenance->loadParamsAndArgs( null, $options );

		$error = null;
		ob_start();
		try {
			$maintenance->execute();
		} catch ( \Throwable $e ) {
			$error = $e;
		} finally {
			$output = ob_get_clean();
		}
		return [ $output, $error ];
	}

	private function createSchema(): void {
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$this->editPage( Title::makeTitle( NS_CATEGORY, 'Script work' ), $managed );
		$this->runSMWUpdates();
		$this->editPage( Title::makeTitle( NS_CATEGORY, 'Script book' ), $managed . '[[Category:Script work]]' );
		$this->runSMWUpdates();
	}

	private function stateManager(): StateManager {
		return $this->getServiceContainer()->get( 'SemanticSchemas.StateManager' );
	}

	private function seedStaleState(): void {
		$this->stateManager()->setPageHashes( [ 'Category:Script book' => 'stale-hash' ] );
		$this->stateManager()->setDirty( true );
	}

	/** @param array $overrides 'formGenerator' and/or 'stateManager' */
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

	public function testExecutesWithoutFatalError(): void {
		[ $output, $error ] = $this->runScript();
		$this->assertNull( $error );
		$this->assertStringContainsString( 'Regeneration complete', $output );
	}

	public static function missingCategoryProvider(): array {
		return [
			'unknown' => [ 'NonExistentCategory12345' ],
			'fragment' => [ 'Script book#x' ],
		];
	}

	/**
	 * @dataProvider missingCategoryProvider
	 */
	public function testHandlesMissingCategory( string $category ): void {
		$this->createSchema();
		[ , $error ] = $this->runScript( [ 'category' => $category ] );
		$this->assertNotNull( $error, 'the script must stop with an error' );
	}

	public static function categorySpellingProvider(): array {
		return [
			'underscores' => [ 'Script_book' ],
			'lower-case first letter' => [ 'script book' ],
			'prefix' => [ 'Category:Script book' ],
		];
	}

	/**
	 * @dataProvider categorySpellingProvider
	 */
	public function testCategoryNameIsNormalised( string $spelling ): void {
		$this->createSchema();
		[ $output, $error ] = $this->runScript( [ 'category' => $spelling ] );
		$this->assertNull( $error );
		$this->assertStringContainsString( "Processing: Script book\n", $output );
	}

	public function testParentCategoryRecordsNoState(): void {
		$this->createSchema();
		[ $output, $error ] = $this->runScript( [ 'category' => 'Script work' ] );
		$this->assertNull( $error, 'not a failure' );
		$this->assertStringContainsString( 'State not recorded: Script book inherit from Script work', $output );
		$this->assertStringNotContainsString( '✗', $output );
		$this->assertStringContainsString( 'Regeneration complete', $output );
	}

	public function testRecordsStateSoValidateReportsNoDrift(): void {
		$this->createSchema();
		$this->seedStaleState();

		[ $output, $error ] = $this->runScript();

		$this->assertNull( $error );
		// Markers that deployment scripts parse.
		$this->assertStringContainsString( "Processing: Script book\n", $output );
		$this->assertStringContainsString( '  ✓ Generated templates (display: ', $output );
		$this->assertStringContainsString( "  ✓ Generated form\n", $output );
		$this->assertStringContainsString( "  ✓ Generated composite form\n", $output );
		$this->assertStringContainsString( 'Recorded state hashes for ', $output );
		$this->assertStringNotContainsString( '✗', $output );

		$state = $this->stateManager();
		$this->assertFalse( $state->isDirty() );
		$hashes = $state->getPageHashes();
		$this->assertNotSame( 'stale-hash', $hashes['Category:Script book']['generated'] );
		$this->assertArrayHasKey( 'Category:Script work', $hashes );

		$report = $this->getServiceContainer()->get( 'SemanticSchemas.OntologyInspector' )->inspectWikiState();
		$this->assertSame( [], $report['modifiedPages'] );
	}

	public function testFailedFormExitsNonZeroAndLeavesState(): void {
		$this->createSchema();
		$this->seedStaleState();
		$real = $this->getServiceContainer()->get( 'SemanticSchemas.FormGenerator' );
		$forms = $this->createMock( FormGenerator::class );
		$forms->method( 'generateAndSaveForm' )->willReturnCallback(
			static fn ( $effective ) => $effective->getName() === 'Script book'
				? false : $real->generateAndSaveForm( $effective )
		);
		$forms->method( 'generateAndSaveCompositeForm' )->willReturnCallback(
			static fn ( $effective, $resolver ) => $real->generateAndSaveCompositeForm( $effective, $resolver )
		);
		$this->useRegenerator( [ 'formGenerator' => $forms ] );

		[ $output, $error ] = $this->runScript();

		$this->assertNotNull( $error, 'the script must exit non-zero' );
		// Only the failed step is marked ✗.
		$this->assertSame( 1, substr_count( $output, '✗' ) );
		$this->assertStringContainsString(
			"Processing: Script book\n  ✓ Generated templates (display: ", $output
		);
		$this->assertStringContainsString( "  ✗ Form generation failed\n  ✓ Generated composite form\n", $output );
		$this->assertStringContainsString( 'State not recorded: 1 of 2 categories failed', $output );
		$this->assertStringNotContainsString( 'Regeneration complete', $output );

		$this->assertTrue( $this->stateManager()->isDirty() );
		$this->assertSame( 'stale-hash', $this->stateManager()->getPageHashes()['Category:Script book']['generated'] );
	}

	public function testFailedStateSaveExitsNonZero(): void {
		$this->createSchema();
		$state = $this->createMock( StateManager::class );
		$state->method( 'setPageHashes' )->willReturn( false );
		$state->method( 'clearDirty' )->willReturn( false );
		$state->method( 'getPageTitle' )->willReturn( $this->stateManager()->getPageTitle() );
		$this->useRegenerator( [ 'stateManager' => $state ] );

		[ $output, $error ] = $this->runScript();

		$this->assertNotNull( $error );
		$this->assertStringContainsString( '✗ Could not save the schema state page', $output );
		$this->assertStringNotContainsString( 'Recorded state hashes', $output );
	}
}
