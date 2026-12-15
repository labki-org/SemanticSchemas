# SemanticSchemas

SemanticSchemas is a MediaWiki extension that treats Categories and Properties as an ontology backbone, providing:

- Schema management for categories, properties, and repeatable subobjects
- Automatic template and form generation
- Multiple inheritance support
- Validation tools

## Requirements

- MediaWiki 1.39+
- PHP 7.4+
- [SemanticMediaWiki](https://www.semantic-mediawiki.org/)
- [PageForms](https://www.mediawiki.org/wiki/Extension:Page_Forms)
- [ParserFunctions](https://www.mediawiki.org/wiki/Extension:ParserFunctions)

## Installation

For detailed installation instructions, see the [Installation Guide](docs/getting-started/installation.md).

Quick start:

1. Clone to your MediaWiki `extensions` directory
2. Install Composer dependencies: `composer install --no-dev`
3. Add `wfLoadExtension( 'SemanticSchemas' );` to `LocalSettings.php`
4. Run `php maintenance/run.php update` (installs base configuration automatically via SMW's content importer)

## Configuration

No configuration is required for basic usage. The extension works out of the box once installed.

### Permissions

The extension registers three rights:

| Right | Default | Purpose |
| --- | --- | --- |
| `semanticschemas-view` | `user` | Access `Special:SemanticSchemas` (overview, validate, hierarchy tabs) and `action=semanticschemas-validate`. |
| `semanticschemas-generate` | `user` | Regenerate templates, forms, and display pages (Generate tab and `action=semanticschemas-generate`). Because this rewrites artifacts wiki-wide, you may want to scope it to a smaller group. |
| `semanticschemas-bypass-ratelimit` | `sysop` | Skip the rate limit on generate operations. |

Generation additionally requires the standard MediaWiki `edit` right, so users on a private wiki who lack `edit` cannot trigger writes regardless of `semanticschemas-generate`. See [installation.md](docs/getting-started/installation.md#permissions) for the full rationale.

To restrict generation to a dedicated group while keeping viewing open:

```php
$wgGroupPermissions['user']['semanticschemas-generate'] = false;
$wgGroupPermissions['schema-editor']['semanticschemas-generate'] = true;
```

Bot passwords and OAuth consumers get `semanticschemas-view` through the standard `basic` grant. To let a bot regenerate, give its bot password (Special:BotPasswords) the grants `basic`, `editpage` and `semanticschemas-generate` ("Regenerate SemanticSchemas templates and forms"); the account itself also needs the `semanticschemas-generate` and `edit` rights.

`Special:CreateSemanticPage` uses the standard MediaWiki `createpage` right and needs no extra configuration.

## Usage

### Special Page

Access the main interface at `Special:SemanticSchemas` which provides:

- **Overview**: View all categories and their status
- **Validate**: Check schema consistency
- **Generate**: Regenerate templates and forms
- **Hierarchy**: Visualize category inheritance trees and inherited properties

### Category Hierarchy Visualization

SemanticSchemas provides powerful tools to visualize category inheritance:

- **Special:SemanticSchemas/hierarchy**: Interactive hierarchy viewer
- **Parser function**: `{{#semanticschemas_hierarchy:}}` to embed on category pages
- **API endpoint**: `api.php?action=semanticschemas-hierarchy&category=NAME`

The visualization shows:
- Complete inheritance tree with parent/grandparent relationships
- All inherited properties grouped by source category
- Visual distinction between required (red) and optional (green) properties

📖 **[Complete Hierarchy Documentation](docs/user-guide/hierarchy-visualization.md)**

### Schema Operations

Validation and generation operations are available through the **Special:SemanticSchemas** page in the wiki interface:

- **Validate**: Navigate to Special:SemanticSchemas → Validate tab
- **Generate**: Navigate to Special:SemanticSchemas → Generate tab

#### API

```bash
# Validation report as JSON (read-only; needs semanticschemas-view)
curl "https://wiki.example.org/api.php?action=semanticschemas-validate&format=json&formatversion=2"
```

It returns `errors`, `warnings` and `modifiedpages` (schema pages changed
outside SemanticSchemas since the last generation), with counts. Unlike the
special page's Validate tab, it never writes the state page.

```bash
# Regenerate (POST, CSRF token, semanticschemas-generate + edit rights)
curl -X POST "https://wiki.example.org/api.php" \
  --data-urlencode "action=semanticschemas-generate" \
  --data-urlencode "category=Person" \
  --data-urlencode "token=$CSRF_TOKEN" --data "format=json" -b cookies.txt
```

Omit `category` to regenerate every category. The response lists each
category with `success`, `errors` and `warnings`; `result` is `Success` only
when every template and form was saved and the schema state was recorded.
The state (used by validation to detect drift) is recorded only by a fully
successful run: a full run stores all hashes and clears the dirty flag, a
single-category run updates only that category's hash, and records nothing
if other categories inherit from it (their artifacts change too; run a full
regeneration then). Property changes and the dirty flag are only cleared by a
full run.

#### Maintenance Scripts

For command-line operations:

```bash
# Regenerate templates and forms for all categories
php extensions/SemanticSchemas/maintenance/regenerateArtifacts.php

# Regenerate for a specific category
php extensions/SemanticSchemas/maintenance/regenerateArtifacts.php --category=Person
```

The script runs the same code as the Generate tab and the API, records the
schema state after a fully successful run, writes a log entry as
"Maintenance script", and exits non-zero if any category, form or the state
save failed. It is not rate limited.

## Schema Format

A category's fields are declared on its page with `{{#subobject:|@category=Property field|For property=Property:Has full name|Is required=true}}`. Subobjects (structured, repeatable groups of values such as publication authors or funding lines) are categories too: a category becomes a subobject type when another category declares it with a `Subobject field` (`{{#subobject:|@category=Subobject field|For category=Category:Publication author|Is required=false}}`). Pages store each entry with the generated `Template:<Category>/subobject`, for example `{{Publication author/subobject|has_author=Jane Doe|has_author_order=1}}`, which SMW saves as a subobject in that category. See [Supported Properties](docs/user-guide/SUPPORTED_PROPERTIES.md#subobject-types).

### JSON Structure

```json
{
  "schemaVersion": "1.0",
  "categories": {
    "Person": {
      "parents": [],
      "label": "Person",
      "description": "An individual person",
      "properties": [
        { "name": "Has full name", "required": true },
        { "name": "Has email", "required": true },
        { "name": "Has biography", "required": false }
      ],
      "subobjects": [
        { "name": "Publication author", "required": false }
      ],
      "display": {
        "header": ["Has full name"],
        "sections": [
          {
            "name": "Details",
            "properties": ["Has email"]
          }
        ]
      },
      "forms": {
        "sections": [
          {
            "name": "Basic Information",
            "properties": ["Has full name", "Has email"]
          }
        ]
      }
    },
    "Publication author": {
      "parents": [],
      "label": "Publication author",
      "description": "Repeatable author entry, used as a subobject type",
      "properties": [
        { "name": "Has author", "required": true },
        { "name": "Has author order", "required": true },
        { "name": "Is corresponding author", "required": false }
      ]
    }
  },
  "properties": {
    "Has full name": {
      "datatype": "Text",
      "label": "Full name",
      "description": "The person's full name"
    }
  }
}
```

## SMW Property Vocabulary

SemanticSchemas uses these SMW properties to store schema metadata on wiki pages:

- **For property** (Type: Page) - References the property a field declaration is for
- **For category** (Type: Page) - References the category a subobject field declaration is for
- **Is required** (Type: Boolean) - Whether a field is required
- **Has sort order** (Type: Number) - Ordering of field declarations
- **Has form section name** (Type: Text) - Name of a form section
- **Has form section property** (Type: Page) - Properties in a form section

## Generated Artifacts

For each category, SemanticSchemas generates:

1. **Template:{Category}/semantic** - Stores semantic data (auto-generated, always overwritten)
2. **Template:{Category}** - Dispatcher template (auto-generated, always overwritten)
3. **Template:{Category}/display** - Display template (generated once as stub, never overwritten)
4. **Template:{Category}/subobject** - Stores one entry of this category as an SMW subobject; used on pages of any category that declares this one as a subobject type
5. **Form:{Category}** - PageForms form (auto-generated, always overwritten, including subobject widgets)

## Multiple Inheritance

Categories can have multiple parents. Property inheritance uses:

- **Union**: All ancestor properties are inherited
- **Required propagation**: If any ancestor marks a property as required, it stays required
- **Child override**: Child categories can override inherited settings

## License

This extension is licensed under GPL-3.0-or-later. See LICENSE file for details.

## Documentation

Comprehensive documentation is available in the [`docs/`](docs/) directory:

- **[Getting Started](docs/getting-started/QUICKSTART.md)** - Create your first ontology
- **[User Guide](docs/user-guide/)** - Complete guides for administrators
  - [Supported Properties](docs/user-guide/SUPPORTED_PROPERTIES.md)
  - [Customizing Category Display](docs/user-guide/customizing-display.md)
  - [Hierarchy Visualization](docs/user-guide/hierarchy-visualization.md)
- **[Developer Documentation](docs/developer/)** - For contributors and extenders
  - [Architecture Guide](docs/developer/architecture.md)
  - [Contributing Guide](docs/developer/contributing.md)
- **[Reference](docs/reference/)** - Quick reference and lookup

See the [Documentation Index](docs/README.md) for a complete overview.

## Support

- Report issues on GitHub
- Documentation: https://www.mediawiki.org/wiki/Extension:SemanticSchemas
- Check the [troubleshooting section](docs/user-guide/hierarchy-visualization.md#troubleshooting)

