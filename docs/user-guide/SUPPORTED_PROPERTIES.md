# Supported Semantic Properties

This document outlines all semantic properties supported by SemanticSchemas for Categories (including categories used as subobject types) and Properties. These properties are used to define schema metadata and control behavior.

## Categories

Category pages support the following semantic properties to define their schema:

### Basic Metadata

#### `Property:Display label`
- **Type:** Text
- **Purpose:** Human-readable label for the category
- **Default:** Category name (auto-generated)
- **Example:**
  ```wiki
  [[Display label::Person]]
  ```

#### `Property:Has description`
- **Type:** Text
- **Purpose:** Description of what this category represents
- **Example:**
  ```wiki
  [[Has description::Represents a person in the system]]
  ```

#### `Property:Has target namespace`
- **Type:** Text
- **Purpose:** Target namespace for pages in this category
- **Example:**
  ```wiki
  [[Has target namespace::Main]]
  ```

### Field Declarations

Fields are declared using subobjects on the category page. Property fields use `@category=Property field` and subobject fields use `@category=Subobject field`.

#### `Property:For property`
- **Type:** Page (Property namespace)
- **Purpose:** References the property a field declaration is for
- **Example:**
  ```wiki
  {{#subobject:
   |@category=Property field
   | For property = Property:Has full name
   | Is required = true
   | Has sort order = 1
  }}
  ```

#### `Property:For category`
- **Type:** Page (Category namespace)
- **Purpose:** References the category a subobject field declaration is for
- **Example:**
  ```wiki
  {{#subobject:
   |@category=Subobject field
   | For category = Category:Publication
   | Is required = false
   | Has sort order = 1
  }}
  ```

### Display Configuration

#### `Property:Has display format`
- **Type:** Text
- **Purpose:** Controls how properties are rendered in the display template
- **Allowed Values:**
  - `Table` (default) - All properties in a single HTML table
  - `Sidebox` - Properties in a right-aligned infobox table
- **Example:**
  ```wiki
  [[Has display format::Table]]
  ```

### Complete Category Example

```wiki
Category:Person
----
<!-- SemanticSchemas Start -->
[[Display label::Person]]
[[Has description::Represents a person in the system]]
[[Has display format::Table]]
{{#subobject:
 |@category=Property field
 | For property = Property:Has full name
 | Is required = true
 | Has sort order = 1
}}
{{#subobject:
 |@category=Property field
 | For property = Property:Has email
 | Is required = true
 | Has sort order = 2
}}
{{#subobject:
 |@category=Property field
 | For property = Property:Has website
 | Is required = false
 | Has sort order = 3
}}
{{#subobject:
 |@category=Subobject field
 | For category = Category:Publication
 | Is required = false
 | Has sort order = 4
}}
<!-- SemanticSchemas End -->
[[Category:Entity]]
```

---

## Properties

Property pages support the following semantic properties to define their schema:

### Required Properties

#### `Property:Has type`
- **Type:** Text
- **Purpose:** SMW datatype for this property
- **Required:** Yes
- **Allowed Values:** Text, Page, Date, Number, Email, URL, Boolean, Code, Geographic coordinate, Quantity, Temperature, Telephone number, Annotation URI, External identifier, Keyword, Monolingual text, Record, Reference
- **Example:**
  ```wiki
  [[Has type::Text]]
  ```

### Basic Metadata

#### `Property:Display label`
- **Type:** Text
- **Purpose:** Human-readable label for the property
- **Default:** Auto-generated from property name (removes "Has " prefix, capitalizes)
- **Example:**
  ```wiki
  [[Display label::Full Name]]
  ```

#### `Property:Has description`
- **Type:** Text
- **Purpose:** Description of what this property represents
- **Example:**
  ```wiki
  [[Has description::The person's full legal name]]
  ```

### Value Constraints

#### `Property:Allows value`
- **Type:** Text
- **Purpose:** Enumeration of allowed values (creates dropdown in forms)
- **Multiple:** Yes
- **Example:**
  ```wiki
  [[Allows value::Active]]
  [[Allows value::Inactive]]
  [[Allows value::Pending]]
  ```

#### `Property:Allows multiple values`
- **Type:** Boolean
- **Purpose:** Whether this property can have multiple values
- **Example:**
  ```wiki
  [[Allows multiple values::true]]
  ```

#### `Property:Subproperty of`
- **Type:** Page (Property namespace)
- **Purpose:** Defines this property as a subproperty of another property
- **Example:**
  ```wiki
  [[Subproperty of::Property:Has contact information]]
  ```

#### `Property:Allows value from category`
- **Type:** Text
- **Purpose:** For autocomplete, restricts suggestions to pages in this category
- **Example:**
  ```wiki
  [[Allows value from category::Person]]
  ```

#### `Property:Allows value from namespace`
- **Type:** Text
- **Purpose:** For autocomplete, restricts suggestions to pages in this namespace
- **Example:**
  ```wiki
  [[Allows value from namespace::Main]]
  ```

### Display Configuration

#### `Property:Has display template`
- **Type:** Text
- **Purpose:** Custom HTML/wikitext template for displaying the property value
- **Placeholders:**
  - `{{{value}}}` - The property value
  - `{{{property}}}` - The property name
  - `{{{page}}}` - The current page title
- **Example:**
  ```wiki
  [[Has display template::<div class="custom-style">{{{value}}}</div>]]
  ```

#### `Property:Has display type`
- **Type:** Text
- **Purpose:** Built-in display type for rendering
- **Allowed Values:** Email, URL, Image, Boolean, or any property name (for pattern lookup)
- **Built-in behaviors:**
  - `Email`: Renders as `[mailto:value value]`
  - `URL`: Renders as `[value Website]`
  - `Image`: Renders as `[[File:value|thumb|200px]]`
  - `Boolean`: Renders as "Yes" or "No"
- **Example:**
  ```wiki
  [[Has display type::Email]]
  ```

#### `Property:Has display pattern`
- **Type:** Page (Property namespace)
- **Purpose:** References another property to reuse its display template
- **Use case:** Create reusable display patterns
- **Example:**
  ```wiki
  [[Has display pattern::Property:Email]]
  ```

**Note:** Display configuration follows priority order: Template → Pattern → Type → Default. See [Display Properties Documentation](DISPLAY_PROPERTIES.md) for details.

### Complete Property Example

```wiki
Property:Has email
----
<!-- SemanticSchemas Start -->
[[Has type::Email]]
[[Display label::Email Address]]
[[Has description::Primary email address for contact]]
[[Allows multiple values::false]]
[[Has display type::Email]]
<!-- SemanticSchemas End -->
```

---

## Subobject types

There is no separate subobject namespace or page type. A subobject type is an ordinary category, declared on a parent category with a `Subobject field` (see [Field Declarations](#field-declarations)). Its schema is the category's own fields, including any inherited from its parent categories.

For every category, SemanticSchemas generates `Template:<Category>/subobject`, which stores one entry as an SMW subobject with `@category=<Category>`. Pages of the parent category add entries with one call each:

```wiki
{{Person|has_full_name=Jane Doe|has_email=jane@example.org}}
{{Publication/subobject|has_title=A study|has_publication_date=2024-05-01}}
{{Publication/subobject|has_title=A follow-up|has_publication_date=2025-02-11}}
```

The generated form edits entries as a repeatable section, and the generated display template lists the page's entries for each subobject type.

Entries are queried like pages; `-Has subobject` gives the page an entry belongs to:

```wiki
{{#ask: [[Category:Publication]] [[Has publication date::>2025]] | ?Has title | ?-Has subobject=Page }}
```

Because entries carry the category, `[[Category:Publication]]` returns them as `Page#id` results, and so does a query for any parent category of `Publication`. A category that also types whole pages therefore mixes pages and entries in its queries; keeping subobject types separate from page types, and without page-type parents, avoids that.

---

## Property Reference Summary

### Categories

| Property | Type | Multiple | Required | Description |
|----------|------|----------|----------|-------------|
| `Display label` | Text | No | No | Human-readable label |
| `Has description` | Text | No | No | Category description |
| `Has target namespace` | Text | No | No | Target namespace |
| `For property` | Property | Yes (one per field) | No | Property field declaration (with `Is required`, `Has sort order`) |
| `For category` | Category | Yes (one per field) | No | Subobject field declaration (with `Is required`, `Has sort order`) |
| `Has display format` | Text | No | No | Display format (Table, Sidebox) |

### Properties

| Property | Type | Multiple | Required | Description |
|----------|------|----------|----------|-------------|
| `Has type` | Text | No | **Yes** | SMW datatype |
| `Display label` | Text | No | No | Human-readable label |
| `Has description` | Text | No | No | Property description |
| `Allows value` | Text | Yes | No | Allowed enumeration values |
| `Allows multiple values` | Boolean | No | No | Allow multiple values |
| `Subproperty of` | Property | No | No | Parent property |
| `Allows value from category` | Text | No | No | Category restriction for Page type |
| `Allows value from namespace` | Text | No | No | Autocomplete namespace filter |
| `Has display template` | Text | No | No | Custom display template |
| `Has display type` | Text | No | No | Built-in display type |
| `Has display pattern` | Property | No | No | Reference to pattern property |

### Subobject types

Subobject types are categories and use the category properties above.

---

## Notes

### SemanticSchemas Markers

All schema metadata should be placed between SemanticSchemas markers:

```wiki
<!-- SemanticSchemas Start -->
[[Property::Value]]
<!-- SemanticSchemas End -->
```

This ensures that:
- SemanticSchemas can identify and manage the metadata
- User-added content outside the markers is preserved
- The metadata can be updated programmatically

### Inheritance

- **Categories:** Support multiple inheritance via `[[Category:]]`
- **Properties:** Support single inheritance via `Subproperty of`
- **Subobject types:** Categories, so they inherit fields from their parent categories

### Display Format Priority

For properties, display configuration is applied in this priority order:

1. **Display Template** (highest priority) - Custom template defined on the property
2. **Display Pattern** - Template from referenced property
3. **Display Type** - Built-in rendering or pattern property lookup
4. **Default** (lowest priority) - HTML-escaped plain text

### Best Practices

1. **Use descriptive labels:** Always set `Display label` for user-facing names
2. **Document everything:** Use `Has description` to explain purpose
3. **Leverage inheritance:** Use parent categories to share common properties
4. **Create patterns:** Use `Has display pattern` for reusable display templates
5. **Validate constraints:** Use enumeration values or category restrictions for data quality

---

## Related Documentation

- [Display Properties](DISPLAY_PROPERTIES.md) - Detailed guide to display configuration
- [Quick Reference](../reference/quick-reference.md) - Common commands and workflows
- [Main README](../../README.md) - Installation and basic usage

