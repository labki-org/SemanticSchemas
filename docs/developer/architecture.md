# SemanticSchemas Source Code Documentation

## Overview

SemanticSchemas is a MediaWiki extension that provides schema-driven ontology management for Semantic MediaWiki (SMW) and PageForms. It treats schema definitions as the source of truth and generates wiki pages (categories, properties, forms, templates) as compiled artifacts.

## Architecture

### Core Principles

1. **Schema as Source of Truth**: Schema definitions define the ontology structure
2. **Generated Artifacts**: Wiki pages are automatically generated from schema
3. **Separation of Concerns**: Data storage (semantic), presentation (display), and editing (forms) are separated
4. **Inheritance Support**: Categories support multiple inheritance via C3 linearization
5. **User Customization**: Display templates are editable stubs that won't be overwritten

### Generated Templates

Each category generates:

- **Dispatcher** (`Template:<Category>`): Entry point that coordinates the others
- **Semantic** (`Template:<Category>/semantic`): Stores SMW data using `{{#set:...}}`
- **Subobject** (`Template:<Category>/subobject`): Stores one entry of the category as an SMW subobject (`{{#subobject:...}}`), used when another category declares it as a subobject type
- **Display** (`Template:<Category>/display`): Renders property values; a stub that is regenerated while it keeps its auto-regenerate marker and left alone once the marker is removed

## Module Structure

### Generator Module (`Generator/`)

Generates wiki pages (templates, forms, displays) from schema.

- **TemplateGenerator**: Creates the semantic, dispatcher, subobject and display templates; rewrites a display template only while its auto-regenerate marker is present
- **FormGenerator**: Generates PageForms forms with inheritance-aware sections
- **PropertyInputMapper**: Maps SMW datatypes to PageForms input types

Key Features:
- Consistent parameter naming across all generators
- Inheritance-aware form sections
- Required/optional field handling
- Autocomplete and dropdown support

### Regeneration (`Generator/ArtifactRegenerator`)

The one regeneration path shared by Special:SemanticSchemas/generate and
`action=semanticschemas-generate`: generates each category's templates, form
and composite form, records the schema state hashes only when the run fully
succeeded (all categories for a full run; only the target's hash for a
single-category run, unless other categories inherit from it), and owns the generate rate limit and log entry.

### Parser Module (`Parser/`)

MediaWiki parser function integration.

- **DisplayParserFunctions**: Registers the extension's parser functions
  - `{{#semanticschemas_hierarchy:...}}` - category hierarchy UI
  - `{{#semanticschemas_load_form_preview:...}}` - loads the form preview script
  - `{{#s2counter:...}}` - page-scoped counter used to order subobject entries

### API Modules (`Api/`)

- **ApiSemanticSchemasHierarchy**: `action=semanticschemas-hierarchy`, the category hierarchy as JSON
- **ApiSemanticSchemasValidate**: `action=semanticschemas-validate`, the validation report as JSON; read-only (`OntologyInspector::inspectWikiState()`), needs `semanticschemas-view`
- **ApiSemanticSchemasGenerate**: `action=semanticschemas-generate` (POST, CSRF token), regenerates through `ArtifactRegenerator`

### Hooks Module (`Hooks/`)

- **SemanticSchemasSetupHooks**: Setup and base configuration
- **CategoryPageHooks**: "New page" and "Generate form" actions on category pages

### Schema Module (`Schema/`)

Core schema models and operations.

- **CategoryModel**: Immutable category definition: property fields, subobject fields, display and form configuration
- **EffectiveCategoryModel**: A category merged with its ancestors
- **FieldModel**: One property or subobject field declaration (name, required)
- **PropertyModel**: Immutable property definition with datatype and constraints
- **InheritanceResolver**: C3 linearization for multiple inheritance
- **SchemaValidator**: Validates schema with severity levels (errors + warnings)
- **OntologyInspector**: Builds the schema from the wiki's current state, validates it, and reports statistics

Key Features:
- C3 linearization for consistent inheritance
- Validation errors and warnings, each with the entity involved and a suggested fix where possible
- Circular dependency and missing reference detection

### Special Module (`Special/`)

Administrative UI for schema management.

- **SpecialSemanticSchemas**: Central control panel (Special:SemanticSchemas: overview, validate, generate, hierarchy)
- **SpecialCreateSemanticPage**: Creates a page of a chosen category through its form

Features:
- Overview dashboard with status indicators
- Validation of the current wiki schema
- Template/form generation with per-category progress
- Sync state tracking
- Rate limiting (20 operations/hour, bypassable by sysops)
- Comprehensive audit logging for all operations
- CSRF protection on all form submissions

### Store Module (`Store/`)

Persistence layer for reading/writing wiki pages.

- **WikiCategoryStore**: Reads/writes Category pages with semantic annotations
- **WikiPropertyStore**: Reads/writes Property pages with semantic annotations
- **PageCreator**: Low-level page creation and update
- **PageHashComputer**: Computes hashes for dirty detection
- **StateManager**: Manages sync state in MediaWiki:SemanticSchemasState.json

Key Features:
- Marker-based section management
- Hash-based dirty detection
- Semantic annotation parsing
- State persistence

### Util Module (`Util/`)

Shared utilities and helpers.

- **Constants**: Shared names such as the managed category marker
- **SMWDataExtractor**: Reads values out of SMW semantic data
- **NamingHelper**: Centralized naming transformations
  - Property name → parameter name conversion
  - Label generation
  - Name validation

### Service Module (`Service/`)

- **CategoryHierarchyService**: Builds category hierarchy data for the API and UI

## Data Flow

### Render Flow

```
Page View
    ↓
Dispatcher Template (Template:<Category>)
    ↓
Semantic Template (stores data with #set)  +  Display Template (renders the view)
                                                   ↓
                                    #ask sections for subobject entries
                                    ([[-Has subobject::{{FULLPAGENAME}}]])
    ↓
HTML Output
```

Subobject entries on the page are stored by `Template:<Subcategory>/subobject` calls.

## Key Concepts

### Inheritance

SemanticSchemas uses **C3 linearization** (same as Python's Method Resolution Order) for consistent multiple inheritance:

- **Monotonicity**: Superclasses appear after subclasses
- **Local Precedence**: Parent order is respected
- **Consistency**: No ambiguous orderings

Example:
```
PhDStudent extends [GraduateStudent, Researcher]
GraduateStudent extends [Student]
Researcher extends [Person]
Student extends [Person]

Result: PhDStudent → GraduateStudent → Student → Researcher → Person
```

### Property Requirements

- **Required**: Property must have a value (enforced by PageForms mandatory flag)
- **Optional**: Property may be empty
- **Inheritance**: Once required by any ancestor, stays required (child cannot demote)

### Display Configuration

A category's display configuration holds its display format (for example `table` or `sidebox`) and an optional template property. A child category's values override its parent's.

### State Tracking

SemanticSchemas tracks two types of state:

1. **Dirty Flag**: Set when schema is declared but artifacts not yet generated
2. **Page Hashes**: SHA256 hashes of generated content to detect external modifications

State is stored in `MediaWiki:SemanticSchemasState.json`.

## Naming Conventions

### Property to Parameter Transformation

Consistent across all generators (via `NamingHelper::propertyToParameter()`):

1. Replace ":" with "_"
2. Convert to lowercase and trim
3. Replace spaces with underscores

Examples:
- `Has full name` → `has_full_name`
- `Foaf:name` → `foaf_name`

### Template Naming

- Dispatcher: `Template:<CategoryName>`
- Semantic: `Template:<CategoryName>/semantic`
- Subobject: `Template:<CategoryName>/subobject`
- Display: `Template:<CategoryName>/display`
- Form: `Form:<CategoryName>`

## Error Handling

### Validation Errors

Schema validation catches:
- Missing required fields
- Invalid references (properties, categories)
- Circular dependencies
- Malformed configurations

### Runtime Errors

Runtime errors are logged via `wfLogWarning()`:
- Failed template expansion
- Invalid category names
- Missing properties
- Page creation failures

### User Feedback

UI provides actionable error messages:
- What went wrong
- Which entity (category/property) caused the error
- Suggested fixes when possible

## Performance Considerations

### Caching

- **InheritanceResolver**: Memoizes ancestor chains
- **StateManager**: Caches state in memory during request

### Optimization Tips

1. Inject pre-built InheritanceResolver when possible
2. Use batch operations for multiple categories
3. Avoid regenerating artifacts unless necessary (check dirty flag)
4. Consider lazy loading for large category hierarchies

### Known Bottlenecks

- Loading all categories for InheritanceResolver (10-50ms for 100+ categories)
- Generating templates/forms for large ontologies
- Parsing semantic annotations from wiki pages

## Testing

### Unit Test Targets

Recommended test coverage:

- **NamingHelper**: Property name transformations
- **InheritanceResolver**: C3 linearization with various hierarchies
- **SchemaValidator**: Validation logic for all error cases
- **PropertyInputMapper**: Datatype to input type mappings

### Integration Test Scenarios

- Template generation and rendering
- Inheritance resolution with complex hierarchies
- State tracking and dirty detection

## Extension Points

### Custom Displays

Set `Has display template` on a category to draw its pages with your own template, which receives every field as a named parameter, or customize the generated `<Category>/display` template. See [Customizing Category Display](../user-guide/customizing-display.md).

### Custom Validation Rules

Extend `SchemaValidator` to add custom validation logic.

### Custom Input Types

Extend `PropertyInputMapper::getInputType()` for new SMW datatypes.

## Dependencies

### Required Extensions

- **Semantic MediaWiki** (SMW_VERSION): Property and category semantics
- **PageForms** (PF_VERSION): Form generation and editing

### PHP Requirements

- PHP 8.0+ (uses `str_starts_with()`, typed properties)
- MediaWiki 1.39+

## File Organization

```
src/
├── Api/               # API modules
├── Generator/         # Artifact generation
├── Hooks/             # Hook handlers
├── Parser/            # Parser functions
├── Schema/            # Core models and operations
├── Service/           # Hierarchy service
├── Special/           # Admin UI
├── Store/             # Persistence layer
└── Util/              # Shared utilities
```

## Maintenance Notes

### Adding New Fields to Schema

1. Update `CategoryModel` or `PropertyModel` with new field
2. Update `SchemaValidator` to validate new field
3. Update `WikiCategoryStore` or `WikiPropertyStore` to read/write field
4. Update generators if field affects output
5. Update documentation and schema examples

### Modifying Inheritance Behavior

Changes to inheritance must:
1. Update `InheritanceResolver` algorithm
2. Update `CategoryModel::mergeWithParent()` logic
3. Update documentation with new behavior
4. Consider backward compatibility

### Changing Naming Conventions

Changes to naming (property→parameter) must:
1. Update `NamingHelper::propertyToParameter()`
2. Regenerate all templates/forms (breaking change)
3. Update documentation
4. Consider migration path for existing wikis

## Future Enhancements

See inline TODO comments in code for specific improvement opportunities:

- Extract shared parameter normalization to NamingHelper (done!)
- Implement async job queue for large operations
- Add schema version migration support
- Extract SpecialSemanticSchemas table rendering to separate class
- Add progress callbacks for long operations
- Implement caching for frequently accessed properties

## Contributing

When contributing to SemanticSchemas:

1. Follow existing code style and patterns
2. Add PHPDoc comments for all public methods
3. Update this README for architectural changes
4. Add validation for new schema fields
5. Ensure backward compatibility or document breaking changes
6. Add error logging for failure cases

## License

See main extension LICENSE file.

## Contact

For questions or issues, see the main extension documentation.

