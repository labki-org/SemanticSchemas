<?php

namespace MediaWiki\Extension\SemanticSchemas\Maintenance;

use MediaWiki\Extension\SemanticSchemas\SemanticSchemasServices;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\User\User;

$IP = getenv( 'MW_INSTALL_PATH' );
if ( $IP === false ) {
	$IP = '/var/www/html'; // Docker default
}
if ( !file_exists( "$IP/maintenance/Maintenance.php" ) ) {
	$IP = __DIR__ . '/../../..'; // Fallback for standard structure
}
require_once "$IP/maintenance/Maintenance.php";

/**
 * Maintenance script to regenerate templates and forms.
 *
 * Runs the same code as Special:SemanticSchemas/generate and
 * action=semanticschemas-generate (ArtifactRegenerator), so it also records
 * the schema state hashes and clears the dirty flag. Server operators are not
 * rate limited; each run writes a semanticschemas/generate log entry as the
 * maintenance script user.
 */
class RegenerateArtifacts extends Maintenance {

	public function __construct() {
		parent::__construct();
		$this->addDescription( 'Regenerate templates and forms for categories' );
		$this->addOption( 'category', 'Regenerate artifacts for a specific category', false, true );
		$this->requireExtension( 'SemanticSchemas' );
	}

	public function execute() {
		$categoryName = $this->getOption( 'category' );
		$regenerator = SemanticSchemasServices::getArtifactRegenerator( $this->getServiceContainer() );

		if ( $categoryName !== null ) {
			$this->output( "Regenerating artifacts for category: $categoryName\n" );
		} else {
			$this->output( "Regenerating artifacts for all categories...\n\n" );
		}

		$result = $regenerator->regenerate( $categoryName ?? '' );
		if ( $result === null ) {
			$this->fatalError( "Category not found: $categoryName" );
		}

		if ( $categoryName === null ) {
			$this->output( "Found " . $result['total'] . " categories\n\n" );
		}

		// Output format is relied on by deployment scripts: keep the
		// "Processing:", "✓", "✗", "display:" and "!" markers.
		foreach ( $result['categories'] as $name => $categoryResult ) {
			$this->outputCategory( $name, $categoryResult );
		}

		$regenerator->logOperation(
			User::newSystemUser( User::MAINTENANCE_SCRIPT_USER, [ 'steal' => true ] ),
			'generate',
			'Template/form generation completed (maintenance script)',
			[
				'categoryFilter' => $categoryName ?? 'all',
				'categoriesProcessed' => $result['processed'],
				'categoriesTotal' => $result['total'],
				'pagesHashed' => $result['pagesHashed'],
				'via' => 'maintenance',
			]
		);

		$this->output( "Recorded state hashes for {$result['pagesHashed']} schema pages\n" );
		$this->output( "\nRegeneration complete!\n" );
	}

	/**
	 * @param string $name
	 * @param array $r One category's result from ArtifactRegenerator::regenerate()
	 */
	private function outputCategory( string $name, array $r ): void {
		$this->output( "Processing: $name\n" );

		if ( $r['success'] ) {
			$this->output( "  ✓ Generated templates (display: {$r['display']})\n" );
			foreach ( $r['warnings'] as $warning ) {
				$this->output( "  ! $warning\n" );
			}
		} else {
			$this->output( "  ✗ Template generation failed\n" );
			foreach ( $r['errors'] as $error ) {
				$this->output( "    - $error\n" );
			}
		}

		$this->output( $r['formSaved'] ? "  ✓ Generated form\n" : "  ✗ Form generation failed\n" );
		$this->output( $r['compositeFormSaved']
			? "  ✓ Generated composite form\n"
			: "  ✗ Composite form generation failed\n" );

		$this->output( "\n" );
	}
}

$maintClass = RegenerateArtifacts::class;
require_once RUN_MAINTENANCE_IF_MAIN;
