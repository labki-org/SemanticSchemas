<?php

namespace MediaWiki\Extension\SemanticSchemas\Api;

use ApiBase;
use ApiResult;
use MediaWiki\Extension\SemanticSchemas\Generator\ArtifactRegenerator;
use MediaWiki\Title\Title;

/**
 * ApiSemanticSchemasGenerate
 * --------------------------
 * Regenerate templates and forms from the schema.
 *
 * Endpoint (POST, CSRF token required):
 *   api.php?action=semanticschemas-generate[&category=Name]&token=...
 *
 * Runs the same code as Special:SemanticSchemas/generate (ArtifactRegenerator):
 * the same pages are written, the state is recorded under the same rules
 * (see ArtifactRegenerator::regenerate()), the same rate limit applies and
 * the same log entry is written. result is "Success" only when every
 * category's templates and forms were saved and the state, if due, was
 * recorded; otherwise "Partial".
 *
 * Requires the 'semanticschemas-generate' and 'edit' rights, like the
 * special page.
 */
class ApiSemanticSchemasGenerate extends ApiBase {

	private ArtifactRegenerator $regenerator;

	/**
	 * @param \ApiMain $mainModule
	 * @param string $moduleName
	 * @param ArtifactRegenerator $regenerator
	 */
	public function __construct( $mainModule, $moduleName, ArtifactRegenerator $regenerator ) {
		parent::__construct( $mainModule, $moduleName );
		$this->regenerator = $regenerator;
	}

	public function execute() {
		// Same gate as the special page: nothing written here may be a page
		// the user could not edit directly.
		$this->checkUserRightsAny( 'semanticschemas-generate' );
		$this->checkUserRightsAny( 'edit' );

		$sentinel = Title::makeTitleSafe( SMW_NS_PROPERTY, 'Has type' );
		if ( !$sentinel || !$sentinel->exists() ) {
			$this->dieWithError(
				'apierror-semanticschemas-not-installed',
				'semanticschemas-not-installed'
			);
		}

		$block = $this->getUser()->getBlock();
		if ( $block ) {
			$this->dieBlocked( $block );
		}

		$params = $this->extractRequestParams();
		$requested = trim( $params['category'] ?? '' );
		$categoryName = '';
		if ( $requested !== '' ) {
			// Resolve before spending a rate-limit slot.
			$categoryName = $this->regenerator->resolveCategoryName( $requested );
			if ( $categoryName === null ) {
				$this->dieWithError(
					[ 'apierror-semanticschemas-unknown-category', wfEscapeWikiText( $requested ) ],
					'unknowncategory'
				);
			}
		}

		if ( $this->regenerator->checkRateLimit( $this->getUser(), 'generate' ) ) {
			$this->dieWithError(
				[ 'apierror-semanticschemas-ratelimited', $this->regenerator->getRateLimitPerHour() ],
				'ratelimited'
			);
		}

		$result = $this->regenerator->regenerate( $categoryName );
		if ( $result === null ) {
			$this->dieWithError(
				[ 'apierror-semanticschemas-unknown-category', wfEscapeWikiText( $requested ) ],
				'unknowncategory'
			);
		}
		if ( $result['stateError'] !== null ) {
			$this->addWarning( [ 'apiwarn-semanticschemas-state-not-saved' ] );
		}
		if ( $result['stateNote'] !== null ) {
			$this->addWarning( [ 'apiwarn-semanticschemas-state-not-recorded', wfEscapeWikiText( $categoryName ) ] );
		}

		$this->regenerator->logOperation( $this->getUser(), 'generate', 'Template/form generation completed', [
			'categoryFilter' => $categoryName ?: 'all',
			'categoriesProcessed' => $result['processed'],
			'categoriesTotal' => $result['total'],
			'pagesHashed' => $result['pagesHashed'],
			'complete' => $result['complete'],
			'via' => 'api',
		] );

		$categories = [];
		foreach ( $result['categories'] as $name => $categoryResult ) {
			$entry = [
				'name' => $name,
				'success' => $categoryResult['success'],
				'errors' => $categoryResult['errors'],
				'warnings' => $categoryResult['warnings'],
				ApiResult::META_BC_BOOLS => [ 'success' ],
			];
			ApiResult::setIndexedTagName( $entry['errors'], 'error' );
			ApiResult::setIndexedTagName( $entry['warnings'], 'warning' );
			$categories[] = $entry;
		}
		ApiResult::setIndexedTagName( $categories, 'category' );

		$this->getResult()->addValue( null, $this->getModuleName(), [
			'result' => $result['complete'] ? 'Success' : 'Partial',
			'processed' => $result['processed'],
			'total' => $result['total'],
			'pageshashed' => $result['pagesHashed'],
			'staterecorded' => $result['pagesHashed'] > 0,
			ApiResult::META_BC_BOOLS => [ 'staterecorded' ],
			'categories' => $categories,
		] );
	}

	/** @inheritDoc */
	public function getAllowedParams() {
		return [
			'category' => [
				self::PARAM_TYPE => 'string',
				self::PARAM_REQUIRED => false,
				self::PARAM_HELP_MSG => 'apihelp-semanticschemas-generate-param-category',
			],
		];
	}

	/** @inheritDoc */
	protected function getExamplesMessages() {
		return [
			'action=semanticschemas-generate&token=123ABC'
				=> 'apihelp-semanticschemas-generate-example-all',
			'action=semanticschemas-generate&category=Task&token=123ABC'
				=> 'apihelp-semanticschemas-generate-example-category',
		];
	}

	/** @inheritDoc */
	public function mustBePosted() {
		return true;
	}

	/** @inheritDoc */
	public function isWriteMode() {
		return true;
	}

	/** @inheritDoc */
	public function needsToken() {
		return 'csrf';
	}
}
