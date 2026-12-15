<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests\Integration\Maintenance;

use MediaWiki\Extension\SemanticSchemas\Maintenance\RegenerateArtifacts;
use MediaWiki\Extension\SemanticSchemas\Tests\SMWIntegrationTestCase;
use MediaWiki\Extension\SemanticSchemas\Util\Constants;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\Title\Title;
use Wikimedia\TestingAccessWrapper;

require_once __DIR__ . '/../../../../maintenance/regenerateArtifacts.php';

/**
 * Smoke tests for the regenerateArtifacts.php maintenance script.
 *
 * Verifies that the script can execute without fatal errors
 * (e.g. missing classes, broken method signatures, bad DI wiring).
 *
 * @group Database
 * @covers \MediaWiki\Extension\SemanticSchemas\Maintenance\RegenerateArtifacts
 * @covers \MediaWiki\Extension\SemanticSchemas\Generator\ArtifactRegenerator
 */
class RegenerateArtifactsTest extends SMWIntegrationTestCase {

	public function testExecutesWithoutFatalError(): void {
		$maintenance = new RegenerateArtifacts();
		$maintenance->setName( 'regenerateArtifacts' );

		// Capture output instead of printing
		ob_start();
		$maintenance->execute();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Regeneration complete', $output );
	}

	public function testHandlesMissingCategory(): void {
		$maintenance = new RegenerateArtifacts();
		$maintenance->setName( 'regenerateArtifacts' );
		// MW 1.46+ only turns fatalError() into a throw when isTesting is
		// set (MaintenanceBaseTestCase does this); otherwise it exit()s and
		// takes the whole PHPUnit run down with it.
		if ( property_exists( Maintenance::class, 'isTesting' ) ) {
			TestingAccessWrapper::newFromObject( $maintenance )->isTesting = true;
		}
		$maintenance->loadParamsAndArgs(
			null, [ 'category' => 'NonExistentCategory12345' ]
		);

		$this->expectException( \Exception::class );

		ob_start();
		try {
			$maintenance->execute();
		} finally {
			ob_end_clean();
		}
	}

	public function testRecordsStateSoValidateReportsNoDrift(): void {
		$managed = '[[Category:' . Constants::SEMANTICSCHEMAS_MANAGED_CATEGORY . ']]';
		$this->editPage( Title::makeTitle( NS_CATEGORY, 'Script work' ), $managed );
		$this->runSMWUpdates();
		$this->editPage( Title::makeTitle( NS_CATEGORY, 'Script book' ), $managed . '[[Category:Script work]]' );
		$this->runSMWUpdates();

		$state = $this->getServiceContainer()->get( 'SemanticSchemas.StateManager' );
		$state->setPageHashes( [ 'Category:Script book' => 'stale-hash' ] );
		$state->setDirty( true );

		$maintenance = new RegenerateArtifacts();
		$maintenance->setName( 'regenerateArtifacts' );
		ob_start();
		$maintenance->execute();
		$output = ob_get_clean();

		// Markers that deployment scripts parse.
		$this->assertStringContainsString( "Processing: Script book\n", $output );
		$this->assertStringContainsString( '  ✓ Generated templates (display: ', $output );
		$this->assertStringContainsString( "  ✓ Generated form\n", $output );
		$this->assertStringContainsString( "  ✓ Generated composite form\n", $output );
		$this->assertStringNotContainsString( '✗', $output );

		$this->assertFalse( $state->isDirty() );
		$hashes = $state->getPageHashes();
		$this->assertNotSame( 'stale-hash', $hashes['Category:Script book']['generated'] );
		$this->assertArrayHasKey( 'Category:Script work', $hashes );

		$report = $this->getServiceContainer()->get( 'SemanticSchemas.OntologyInspector' )->inspectWikiState();
		$this->assertSame( [], $report['modifiedPages'] );
	}
}
