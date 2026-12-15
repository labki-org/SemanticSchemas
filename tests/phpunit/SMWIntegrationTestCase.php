<?php

namespace MediaWiki\Extension\SemanticSchemas\Tests;

class SMWIntegrationTestCase extends \MediaWikiIntegrationTestCase {
	use SMWIntegrationTestTrait;

	protected function setUp(): void {
		parent::setUp();
		$this->setUpSMW();
	}
}
