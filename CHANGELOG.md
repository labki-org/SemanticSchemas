# Changelog

All notable changes to SemanticSchemas will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.4.0] - 2026-12-14

### Added
- `action=semanticschemas-validate`: a read-only API module that returns
  the schema validation report (errors, warnings and pages modified outside
  SemanticSchemas) as JSON, with counts. Like `Special:SemanticSchemas` it
  needs `semanticschemas-view`, which the `basic` grant now includes for bot
  passwords and OAuth consumers. Unlike the special page's Validate tab, it
  does not write the state page or set the dirty flag.
- `action=semanticschemas-generate`: regenerates templates and forms (all
  categories, or one with `category=`) through the API. It requires POST, a
  CSRF token and the `semanticschemas-generate` and `edit` rights, and runs
  the same code as `Special:SemanticSchemas/generate` (now
  `ArtifactRegenerator`): the same pages, state rules, rate limit and log
  entry. A new grant, `semanticschemas-generate`, lets bot passwords and
  OAuth consumers use the right (together with an edit grant).

### Changed
- `maintenance/regenerateArtifacts.php` now runs the same code as
  `Special:SemanticSchemas/generate` and the API (`ArtifactRegenerator`). It
  records the schema state under the same rules (only after a fully
  successful run), so validation no longer reports every page as modified
  after a server-side regeneration. It is not rate limited, and each run
  writes a `semanticschemas/generate` log entry as the maintenance script
  user. A failure in one category is reported and the others still run; the
  script then exits non-zero. `✗` marks only the step that failed. The output
  lines are otherwise unchanged, plus a final line on the recorded state.
  `--category` accepts the same spellings as the API; for a category that
  others inherit from it records no state and says so.

### Fixed
- Regeneration (special page and API) no longer records the schema state
  after a partial run. It stores hashes and clears the dirty flag only when
  every category's templates, form and composite form were saved; a
  single-category run updates only that category's hash (nothing if other
  categories inherit from it); a failure to save
  the state page is reported. Before, validation could report a clean schema
  over stale templates.

## [0.3.0] - 2026-12-02

### Changed
- Each category gets a generated `Template:<Category>/display`: a table
  (or sidebox) with one row per visible field and, with
  `Show backlinks for`, a Backlinks section that runs one query per
  property. The dispatcher calls it, or the category's
  `Has display template` when one is set, and then lists the page's
  subobjects.
- Regeneration rewrites `<Category>/display` only while its first line
  (the auto-regenerate marker) is present. Once someone removes the
  line, the template is kept and Special:SemanticSchemas and
  `regenerateArtifacts.php` warn that it may not show newer fields.
- Subobjects are listed through their category's display template, one
  section per subobject category. A subobject category's
  `Has subobject display template` replaces its section with one call
  that receives `category=` and `page=`.
- Properties with `Is hidden = true` are stored but not shown.
- The test-data fixture in `tests/fixtures/testdata` is loaded only
  when `SEMANTICSCHEMAS_TESTDATA=1` is set.

### Removed
- `Has template` and `Has render template` (per-property and per-field
  value renderers), and the shipped `Property/Default`, `Property/Email`
  and `Property/Link` templates. Use a custom display template instead.
- Field-level `has_subobject_display_template` on `Subobject field`.
  Set it on the subobject category.
- `DisplayStubGenerator`. Generated display templates replace its stubs.
- From pre-release builds: the `Category/table`, `Category/sidebox`,
  `Category/display-rows`, `Category/ancestors*`, `Category/subobjects`,
  `Category/subobject-list`, `Category/subobject-instance`,
  `Category/render-reverse`, `Category/backlink-row` and
  `Property/value` templates, and the generated
  `<Category>/subobject-row` templates.

### Upgrading
- Run `update.php`, then regenerate all categories. Display templates
  that still carry the marker are rewritten; customized ones are kept.
- Wiki pages for the removed templates and properties are not deleted
  automatically. After regenerating, they can be deleted if nothing
  else uses them.

## Before 0.3.0

### Added
- Schema-driven ontology management for MediaWiki
- Automatic template, form, and category generation from JSON/YAML schemas
- Three-template system: dispatcher, semantic, and display templates
- C3 linearization for multiple inheritance resolution
- Schema validation with detailed error messages and warnings
- Category hierarchy visualization
- Form preview with parent category selection
- Hash-based dirty detection for external modifications
- Rate limiting for expensive operations
- Subobject support with semantic storage
- Custom namespace (Subobject:) for subobject pages
- CI/CD pipeline with GitHub Actions

### Configuration Options
- `$wgSemanticSchemasRequireApiAuth` - Require authentication for hierarchy API (default: false)
- `$wgSemanticSchemasRateLimitPerHour` - Rate limit for generate operations (default: 20)

### Dependencies
- MediaWiki >= 1.39.0
- PHP >= 8.1.0
- Semantic MediaWiki
- PageForms

## [0.1.0] - Initial Development

### Added
- Basic schema import/export functionality
- Template generation from category definitions
- Property and category management via Special:SemanticSchemas
