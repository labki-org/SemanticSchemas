<?php

namespace MediaWiki\Extension\SemanticSchemas\Api;

use ApiBase;
use ApiResult;
use MediaWiki\Extension\SemanticSchemas\Service\InstanceAuditor;

/**
 * ApiSemanticSchemasAudit
 * -----------------------
 * Read-only audit of instance pages against the current schema.
 *
 * Endpoint:
 *   api.php?action=semanticschemas-audit[&category=Name]
 *
 * Lists template calls ({{Category}}, {{Category/subobject}}) on pages of
 * schema categories that pass parameters the generated template no longer
 * declares, or leave a required field empty. See InstanceAuditor.
 *
 * Requires only the 'read' right (enforced by ApiMain for read-mode modules).
 */
class ApiSemanticSchemasAudit extends ApiBase {

	private InstanceAuditor $auditor;

	/**
	 * @param \ApiMain $mainModule
	 * @param string $moduleName
	 * @param InstanceAuditor $auditor
	 */
	public function __construct( $mainModule, $moduleName, InstanceAuditor $auditor ) {
		parent::__construct( $mainModule, $moduleName );
		$this->auditor = $auditor;
	}

	public function execute() {
		$params = $this->extractRequestParams();
		$categoryName = preg_replace( '/^Category:/i', '', trim( $params['category'] ?? '' ) );

		$report = $this->auditor->audit( $categoryName );
		if ( $report === null ) {
			$this->dieWithError(
				[ 'apierror-semanticschemas-unknown-category', wfEscapeWikiText( $categoryName ) ],
				'unknowncategory'
			);
		}

		$problems = $report['problems'];
		$problemCount = count( $problems );
		ApiResult::setIndexedTagName( $problems, 'problem' );

		$this->getResult()->addValue( null, $this->getModuleName(), [
			'problemcount' => $problemCount,
			'pageschecked' => $report['pagesChecked'],
			'categorieschecked' => $report['categoriesChecked'],
			'problems' => $problems,
		] );
	}

	/** @inheritDoc */
	public function getAllowedParams() {
		return [
			'category' => [
				self::PARAM_TYPE => 'string',
				self::PARAM_REQUIRED => false,
				self::PARAM_HELP_MSG => 'apihelp-semanticschemas-audit-param-category',
			],
		];
	}

	/** @inheritDoc */
	protected function getExamplesMessages() {
		return [
			'action=semanticschemas-audit'
				=> 'apihelp-semanticschemas-audit-example-all',
			'action=semanticschemas-audit&category=Task'
				=> 'apihelp-semanticschemas-audit-example-category',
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
