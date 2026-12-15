<?php

namespace MediaWiki\Extension\SemanticSchemas\Generator;

use MediaWiki\Config\Config;
use MediaWiki\Extension\SemanticSchemas\Schema\CategoryModel;
use MediaWiki\Extension\SemanticSchemas\Schema\InheritanceResolver;
use MediaWiki\Extension\SemanticSchemas\Store\PageHashComputer;
use MediaWiki\Extension\SemanticSchemas\Store\StateManager;
use MediaWiki\Extension\SemanticSchemas\Store\WikiCategoryStore;
use MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use ObjectCacheFactory;

/**
 * ArtifactRegenerator
 * -------------------
 * Regenerates templates and forms from the schema and records the state
 * hashes, so that every entry point (Special:SemanticSchemas/generate and
 * action=semanticschemas-generate) leaves the wiki in the same state.
 *
 * Also owns the per-user rate limit and the audit log entry for generate
 * operations, which both entry points share.
 */
class ArtifactRegenerator {

	public const DEFAULT_RATE_LIMIT_PER_HOUR = 20;
	private const RATE_LIMIT_CACHE_PREFIX = 'semanticschemas-ratelimit';

	private WikiCategoryStore $categoryStore;
	private WikiPropertyStore $propertyStore;
	private TemplateGenerator $templateGenerator;
	private FormGenerator $formGenerator;
	private StateManager $stateManager;
	private ObjectCacheFactory $objectCacheFactory;
	private Config $config;
	private PageHashComputer $hashComputer;

	public function __construct(
		WikiCategoryStore $categoryStore,
		WikiPropertyStore $propertyStore,
		TemplateGenerator $templateGenerator,
		FormGenerator $formGenerator,
		StateManager $stateManager,
		ObjectCacheFactory $objectCacheFactory,
		Config $config
	) {
		$this->categoryStore = $categoryStore;
		$this->propertyStore = $propertyStore;
		$this->templateGenerator = $templateGenerator;
		$this->formGenerator = $formGenerator;
		$this->stateManager = $stateManager;
		$this->objectCacheFactory = $objectCacheFactory;
		$this->config = $config;
		$this->hashComputer = new PageHashComputer();
	}

	/**
	 * Canonical name of a schema category, or null if there is none.
	 *
	 * Accepts the name with or without the "Category:" prefix and in any form
	 * MediaWiki normalises (underscores, first-letter case). Names that are
	 * not valid titles or carry a fragment are rejected.
	 *
	 * @param string $input
	 * @return string|null
	 */
	public function resolveCategoryName( string $input ): ?string {
		$name = preg_replace( '/^\s*Category\s*:/i', '', trim( $input ) );
		if ( $name === '' || str_contains( $name, '#' ) ) {
			return null;
		}
		$title = Title::makeTitleSafe( NS_CATEGORY, $name );
		if ( !$title || $title->hasFragment() ) {
			return null;
		}
		$category = $this->categoryStore->readCategory( $title->getText() );
		return $category ? $category->getName() : null;
	}

	/**
	 * Regenerate artifacts for one category (by name) or, with '', for all.
	 *
	 * A failure in one category is recorded in its result and does not stop
	 * the others. A category succeeds only if its templates, its form and its
	 * composite form were all saved.
	 *
	 * The schema state is recorded only when it is true:
	 *   - a full run in which every category succeeded stores the hashes of
	 *     every category and property page and clears the dirty flag;
	 *   - a single-category run that succeeded stores only that category's
	 *     hash and leaves the dirty flag and all other hashes alone, unless
	 *     other categories inherit from it (their artifacts are now stale):
	 *     then it stores nothing and says so in stateNote;
	 *   - a run with any failure leaves the state untouched, so validation
	 *     keeps reporting the drift.
	 * Hashes are computed from the schema read at the start of the run, i.e.
	 * the schema the artifacts were generated from.
	 *
	 * @param string $categoryName Category name, or '' for all categories
	 * @return array{
	 *   categories: array<string, array>,
	 *   processed: int,
	 *   total: int,
	 *   complete: bool,
	 *   pagesHashed: int,
	 *   stateError: ?string,
	 *   stateNote: ?string
	 * }|null Null when the named category does not exist (nothing is written).
	 *   categories: per category, as regenerateCategory() returns.
	 *   complete: every target succeeded and the state, if due, was saved.
	 *   pagesHashed: number of hashes stored (0 when the state was not touched).
	 *   stateError: set when saving the state failed.
	 *   stateNote: set when a successful single-category run recorded no state.
	 */
	public function regenerate( string $categoryName = '' ): ?array {
		$categoryMap = [];
		foreach ( $this->categoryStore->getAllCategories() as $cat ) {
			$categoryMap[$cat->getName()] = $cat;
		}

		if ( $categoryName === '' ) {
			$targets = array_keys( $categoryMap );
		} else {
			$resolved = $this->resolveCategoryName( $categoryName );
			if ( $resolved === null || !isset( $categoryMap[$resolved] ) ) {
				return null;
			}
			$targets = [ $resolved ];
		}

		// Hash the schema the artifacts are generated from, before generating.
		$pageHashes = $categoryName === ''
			? $this->computeAllSchemaHashes( $categoryMap )
			: [ "Category:{$targets[0]}" => $this->hashComputer->computeCategoryModelHash(
				$categoryMap[$targets[0]] ) ];

		$resolver = new InheritanceResolver( $categoryMap );
		$results = [];
		$processed = 0;

		foreach ( $targets as $name ) {
			$results[$name] = $this->regenerateCategory( $name, $categoryMap[$name], $resolver );
			if ( $results[$name]['success'] ) {
				$processed++;
			}
		}

		$allSucceeded = $processed === count( $targets );
		$stateError = null;
		$stateNote = null;
		$pagesHashed = 0;
		if ( $allSucceeded && $categoryName !== '' ) {
			// Descendants' templates and forms include the target's fields, so
			// they are now stale too; recording the target's hash would hide that.
			$descendants = $this->getDescendants( $targets[0], $categoryMap, $resolver );
			if ( $descendants ) {
				$pageHashes = [];
				$stateNote = "State not recorded: " . implode( ', ', $descendants )
					. " inherit from {$targets[0]}; regenerate all categories to record it";
			}
		}
		if ( $allSucceeded && $pageHashes ) {
			$saved = $this->stateManager->setPageHashes( $pageHashes );
			if ( $saved && $categoryName === '' ) {
				$saved = $this->stateManager->clearDirty();
			}
			if ( $saved ) {
				$pagesHashed = count( $pageHashes );
			} else {
				$stateError = 'Could not save the schema state page ('
					. $this->stateManager->getPageTitle()->getPrefixedText() . ')';
				LoggerFactory::getInstance( 'SemanticSchemas' )->warning( $stateError );
			}
		}

		return [
			'categories' => $results,
			'processed' => $processed,
			'total' => count( $targets ),
			'complete' => $allSucceeded && $stateError === null,
			'pagesHashed' => $pagesHashed,
			'stateError' => $stateError,
			'stateNote' => $stateNote,
		];
	}

	/**
	 * Categories that inherit from $name, directly or indirectly.
	 *
	 * @param string $name
	 * @param CategoryModel[] $categoryMap
	 * @param InheritanceResolver $resolver
	 * @return string[]
	 */
	private function getDescendants( string $name, array $categoryMap, InheritanceResolver $resolver ): array {
		$descendants = [];
		foreach ( array_keys( $categoryMap ) as $other ) {
			if ( $other === $name ) {
				continue;
			}
			try {
				if ( in_array( $name, $resolver->getAncestors( $other ), true ) ) {
					$descendants[] = $other;
				}
			} catch ( \RuntimeException ) {
				// An invalid hierarchy elsewhere: be safe and treat it as a descendant.
				$descendants[] = $other;
			}
		}
		sort( $descendants );
		return $descendants;
	}

	/**
	 * @param string $name
	 * @param CategoryModel $category
	 * @param InheritanceResolver $resolver
	 * @return array{
	 *   success: bool,
	 *   templatesSaved: bool,
	 *   exception: ?string,
	 *   errors: string[],
	 *   warnings: string[],
	 *   display: string,
	 *   formSaved: bool,
	 *   compositeFormSaved: bool
	 * }
	 */
	private function regenerateCategory( string $name, CategoryModel $category, InheritanceResolver $resolver ): array {
		$result = [
			'success' => false,
			'templatesSaved' => false,
			'exception' => null,
			'errors' => [],
			'warnings' => [],
			'display' => '',
			'formSaved' => false,
			'compositeFormSaved' => false,
		];
		try {
			$effective = $resolver->getEffectiveCategory( $name );
			$templateResult = $this->templateGenerator->generateAllTemplates( $category, $resolver );
			$result['warnings'] = $templateResult['warnings'];
			$result['display'] = $templateResult['display'];
			$result['templatesSaved'] = (bool)$templateResult['success'];
			if ( !$templateResult['success'] ) {
				$result['errors'] = $templateResult['errors'];
			}
			$result['formSaved'] = $this->formGenerator->generateAndSaveForm( $effective );
			if ( !$result['formSaved'] ) {
				$result['errors'][] = 'Failed to save the form';
			}
			$result['compositeFormSaved'] = $this->formGenerator->generateAndSaveCompositeForm( $effective, $resolver );
			if ( !$result['compositeFormSaved'] ) {
				$result['errors'][] = 'Failed to save the composite form';
			}
			$result['success'] = $templateResult['success'] && $result['formSaved'] && $result['compositeFormSaved'];
		} catch ( \Exception $e ) {
			LoggerFactory::getInstance( 'SemanticSchemas' )->warning(
				"Generate failed for category '{category}': {message}",
				[ 'category' => $name, 'message' => $e->getMessage() ]
			);
			$result['errors'][] = $e->getMessage();
			$result['exception'] = $e->getMessage();
		}
		return $result;
	}

	/**
	 * Compute hashes for all schema entities (categories, properties).
	 *
	 * @param CategoryModel[]|null $categories Categories already read, or null to read them
	 *
	 * @return array<string, string> Map of page names to their computed hashes
	 */
	public function computeAllSchemaHashes( ?array $categories = null ): array {
		$pageHashes = [];

		foreach ( $categories ?? $this->categoryStore->getAllCategories() as $category ) {
			$name = $category->getName();
			$pageHashes["Category:$name"] = $this->hashComputer->computeCategoryModelHash( $category );
		}

		foreach ( $this->propertyStore->getAllProperties() as $property ) {
			$name = $property->getName();
			$pageHashes["Property:$name"] = $this->hashComputer->computePropertyModelHash( $property );
		}

		return $pageHashes;
	}

	public function getRateLimitPerHour(): int {
		return (int)$this->config->get( 'SemanticSchemasRateLimitPerHour' )
			?: self::DEFAULT_RATE_LIMIT_PER_HOUR;
	}

	/**
	 * Count one operation against the user's hourly limit.
	 *
	 * Users with 'semanticschemas-bypass-ratelimit' or 'protect' are exempt.
	 *
	 * @param User $user
	 * @param string $operation Operation name (generate, generate-form, ...)
	 * @return bool True if the limit is exceeded (the operation must not run)
	 */
	public function checkRateLimit( User $user, string $operation ): bool {
		if ( $user->isAllowed( 'semanticschemas-bypass-ratelimit' ) || $user->isAllowed( 'protect' ) ) {
			return false;
		}

		$cache = $this->objectCacheFactory->getLocalClusterInstance();
		$key = $cache->makeKey( self::RATE_LIMIT_CACHE_PREFIX, $user->getId(), $operation );

		$count = $cache->get( $key ) ?: 0;

		if ( $count >= $this->getRateLimitPerHour() ) {
			return true;
		}

		$cache->set( $key, $count + 1, 3600 );

		return false;
	}

	/**
	 * Write a semanticschemas log entry (audit trail).
	 *
	 * @param User $performer
	 * @param string $action Log action (generate)
	 * @param string $details Log comment
	 * @param array $params Structured parameters for the log entry
	 */
	public function logOperation( User $performer, string $action, string $details, array $params = [] ): void {
		$logEntry = new \ManualLogEntry( 'semanticschemas', $action );
		$logEntry->setPerformer( $performer );
		$logEntry->setTarget( SpecialPage::getTitleFor( 'SemanticSchemas' ) );
		$logEntry->setComment( $details );
		$logEntry->setParameters( $params );
		$logId = $logEntry->insert();
		$logEntry->publish( $logId );
	}
}
