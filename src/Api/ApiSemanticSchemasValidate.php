<?php

namespace MediaWiki\Extension\SemanticSchemas\Api;

use ApiBase;
use ApiResult;
use MediaWiki\Extension\SemanticSchemas\Schema\OntologyInspector;
use MediaWiki\Title\Title;

/**
 * ApiSemanticSchemasValidate
 * --------------------------
 * Read-only schema validation report.
 *
 * Endpoint:
 *   api.php?action=semanticschemas-validate
 *
 * Returns the same errors, warnings and modified pages as
 * Special:SemanticSchemas/validate, but never writes: unlike the special
 * page it does not update the stored hashes or set the dirty flag.
 *
 * Requires only the 'read' right (enforced by ApiMain for read-mode modules).
 */
class ApiSemanticSchemasValidate extends ApiBase {

	private OntologyInspector $inspector;

	/**
	 * @param \ApiMain $mainModule
	 * @param string $moduleName
	 * @param OntologyInspector $inspector
	 */
	public function __construct( $mainModule, $moduleName, OntologyInspector $inspector ) {
		parent::__construct( $mainModule, $moduleName );
		$this->inspector = $inspector;
	}

	public function execute() {
		// Same precondition as the special page: without the base
		// configuration there is no schema to validate.
		$sentinel = Title::makeTitleSafe( SMW_NS_PROPERTY, 'Has type' );
		if ( !$sentinel || !$sentinel->exists() ) {
			$this->dieWithError(
				'apierror-semanticschemas-not-installed',
				'semanticschemas-not-installed'
			);
		}

		$report = $this->inspector->inspectWikiState();

		$result = [
			'errorcount' => count( $report['errors'] ),
			'warningcount' => count( $report['warnings'] ),
			'modifiedcount' => count( $report['modifiedPages'] ),
			'errors' => array_values( $report['errors'] ),
			'warnings' => array_values( $report['warnings'] ),
			'modifiedpages' => array_values( $report['modifiedPages'] ),
		];
		ApiResult::setIndexedTagName( $result['errors'], 'error' );
		ApiResult::setIndexedTagName( $result['warnings'], 'warning' );
		ApiResult::setIndexedTagName( $result['modifiedpages'], 'page' );

		$this->getResult()->addValue( null, $this->getModuleName(), $result );
	}

	/** @inheritDoc */
	public function getAllowedParams() {
		return [];
	}

	/** @inheritDoc */
	protected function getExamplesMessages() {
		return [
			'action=semanticschemas-validate'
				=> 'apihelp-semanticschemas-validate-example-1',
		];
	}

	/** @inheritDoc */
	public function isReadMode() {
		return true;
	}

	/** @inheritDoc */
	public function isWriteMode() {
		return false;
	}
}
