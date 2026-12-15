# SemanticSchemas Quick Reference

Quick reference guide for common tasks with SemanticSchemas.

## Hierarchy Visualization

### View Hierarchy in Special Page
```
Special:SemanticSchemas/hierarchy?category=CategoryName
```

### Embed in Category Page
```wiki
{{#semanticschemas_hierarchy:}}
```

### API Call
```bash
curl "http://wiki.example.org/api.php?action=semanticschemas-hierarchy&category=Faculty&format=json"
```

## Schema API

### Validate (read-only)
```bash
curl "http://wiki.example.org/api.php?action=semanticschemas-validate&format=json&formatversion=2"
```
Returns `errors`, `warnings`, `modifiedpages` and their counts. Needs `semanticschemas-view` (in the `basic` grant for bot passwords).

### Generate
POST `action=semanticschemas-generate` with a CSRF `token` and optional `category`. Needs `semanticschemas-generate` and `edit`; bot passwords need the grants `basic`, `editpage`, `semanticschemas-generate`.

## Property Views

The properties section has two tabs:

| Tab | View |
|-----|------|
| **By Category** | Properties grouped by source category (default) |
| **By Type** | Properties grouped as Required/Optional with counts |

## Color Coding

| Color | Meaning |
|-------|---------|
| 🟥 Red/Pink | Required property |
| 🟩 Green | Optional property |

## Common Workflows

### 1. Understand a Category Structure
1. Go to `Special:SemanticSchemas/hierarchy`
2. Enter category name (e.g., "PhDStudent")
3. Review inheritance tree and properties

### 2. Category Page Hierarchy Display
**Automatic**: Hierarchy is auto-added to generated `Template:<Category>/display` when regenerating artifacts.

**Manual**: To add elsewhere:
1. Edit any page
2. Add: `{{#semanticschemas_hierarchy:}}`
3. Save and view the embedded visualization

### 3. Add Form Preview (Auto or Manual)
**Automatic**: If category is a subcategory (has a `[[Category:]]` declaration, preview is auto-injected when forms are regenerated.

**Manual**:
1. Edit Form:Category
2. Add: `{{#semanticschemas_load_form_preview:}}`
3. Add: `<div id="ss-form-hierarchy-preview"></div>`
4. See [Form Preview Setup](../user-guide/form-preview-setup.md) for details

### 4. Export Hierarchy Data
```bash
curl "http://wiki/api.php?action=semanticschemas-hierarchy&category=NAME&format=json" > hierarchy.json
```

## See Also

- [Full Hierarchy Documentation](../user-guide/hierarchy-visualization.md)
- [Main README](../../README.md)
- [Implementation Notes](../developer/IMPLEMENTATION.md)

## Subobjects at a Glance

1. **Define the subobject type as a category**
   ```wiki
   Category:Publication author
   [[Has description::Repeatable author entry]]
   {{#subobject:|@category=Property field|For property=Property:Has author|Is required=true}}
   {{#subobject:|@category=Property field|For property=Property:Has author order|Is required=true}}
   {{#subobject:|@category=Property field|For property=Property:Is corresponding author|Is required=false}}
   ```
2. **Declare it on the parent category**
   ```wiki
   Category:Publication
   {{#subobject:|@category=Subobject field|For category=Category:Publication author|Is required=true}}
   ```
3. **Regenerate**, then add entries on pages with the generated template
   ```wiki
   {{Publication author/subobject
    |has_author=Dr. Jane Doe
    |has_author_order=1
    |is_corresponding_author=true
   }}
   ```
4. **Display output**
   - The generated `Template:Publication/display` lists the page's `Publication author` entries with an `#ask` on `[[-Has subobject::{{FULLPAGENAME}}]]`.

