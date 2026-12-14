<?php

namespace MediaWiki\Extension\SemanticSchemas\Generator;

use MediaWiki\Config\Config;
use MediaWiki\Extension\SemanticSchemas\Schema\InheritanceResolver;
use MediaWiki\Extension\SemanticSchemas\Store\PageHashComputer;
use MediaWiki\Extension\SemanticSchemas\Store\StateManager;
use MediaWiki\Extension\SemanticSchemas\Store\WikiCategoryStore;
use MediaWiki\Extension\SemanticSchemas\Store\WikiPropertyStore;
use MediaWiki\SpecialPage\SpecialPage;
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
	 * Regenerate artifacts for one category (by name) or, with '', for all,
	 * then store the hashes of every category and property page and clear
	 * the dirty flag.
	 *
	 * A failure in one category is recorded in its result and does not stop
	 * the others.
	 *
	 * @param string $categoryName Category name, or '' for all categories
	 * @return array{
	 *   categories: array<string, array{success: bool, errors: string[], warnings: string[]}>,
	 *   processed: int,
	 *   total: int,
	 *   pagesHashed: int
	 * }|null Null when the named category does not exist (nothing is written)
	 */
	public function regenerate( string $categoryName = '' ): ?array {
		$categoryMap = [];
		foreach ( $this->categoryStore->getAllCategories() as $cat ) {
			$categoryMap[$cat->getName()] = $cat;
		}

		if ( $categoryName === '' ) {
			$targets = array_keys( $categoryMap );
		} else {
			$single = $this->categoryStore->readCategory( $categoryName );
			if ( !$single ) {
				return null;
			}
			$targets = [ $single->getName() ];
		}

		$resolver = new InheritanceResolver( $categoryMap );
		$results = [];
		$processed = 0;

		foreach ( $targets as $name ) {
			if ( !isset( $categoryMap[$name] ) ) {
				throw new \RuntimeException( "Category '$name' not found in category map" );
			}
			$category = $categoryMap[$name];
			$effective = $resolver->getEffectiveCategory( $name );

			try {
				$templateResult = $this->templateGenerator->generateAllTemplates( $category, $resolver );
				$this->formGenerator->generateAndSaveAllForms( $effective, $resolver );
				$results[$name] = [
					'success' => (bool)$templateResult['success'],
					'errors' => $templateResult['success'] ? [] : $templateResult['errors'],
					'warnings' => $templateResult['warnings'],
				];
				if ( $templateResult['success'] ) {
					$processed++;
				}
			} catch ( \Exception $e ) {
				wfLogWarning( "SemanticSchemas generate failed for category '$name': " . $e->getMessage() );
				$results[$name] = [
					'success' => false,
					'errors' => [ $e->getMessage() ],
					'warnings' => [],
				];
			}
		}

		$pageHashes = $this->computeAllSchemaHashes();
		if ( $pageHashes ) {
			$this->stateManager->setPageHashes( $pageHashes );
			$this->stateManager->clearDirty();
		}

		return [
			'categories' => $results,
			'processed' => $processed,
			'total' => count( $targets ),
			'pagesHashed' => count( $pageHashes ),
		];
	}

	/**
	 * Compute hashes for all schema entities (categories, properties).
	 *
	 * @return array<string, string> Map of page names to their computed hashes
	 */
	public function computeAllSchemaHashes(): array {
		$pageHashes = [];

		foreach ( $this->categoryStore->getAllCategories() as $category ) {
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
