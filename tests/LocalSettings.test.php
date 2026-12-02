<?php
// Server Config
$wgServer = 'http://localhost:8889';

// SemanticSchemas
wfLoadExtension( 'SemanticSchemas', '/mw-user-extensions/SemanticSchemas/extension.json' );

// Optional Library/Books test data (tests/fixtures/testdata). Off by
// default; with SEMANTICSCHEMAS_TESTDATA=1 in the container environment,
// `maintenance/run.php update` imports it. See tests/README.md.
if ( getenv( 'SEMANTICSCHEMAS_TESTDATA' ) ) {
	$smwgImportFileDirs['testdata'] =
		'/mw-user-extensions/SemanticSchemas/tests/fixtures/testdata';
}

// Debugging
$wgDebugLogGroups['semanticschemas'] = '/var/log/mediawiki/semanticschemas.log';
$wgDebugLogFile = '/var/log/mediawiki/debug.log';

// Cache
$wgCacheDirectory = "$IP/cache-semanticschemas";

// Skin
wfLoadSkin( 'Vector' );
$wgDefaultSkin = 'vector';
