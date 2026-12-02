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
- **Purpose:** Layout of the generated `<Category>/display` template
- **Allowed Values:**
  - `table` (default) - All fields in one table
  - `sidebox` - The same table floating at the right
  - `none` - No display
- **Example:**
  ```wiki
  [[Has display format::sidebox]]
  ```

#### `Property:Has display template`
- **Type:** Page (Template namespace)
- **Purpose:** A template that displays pages of this category in place of the generated one. It receives every field as a named parameter (`has_title`, …). Takes precedence over `Has display format`.
- **Example:**
  ```wiki
  [[Has display template::Template:BookCard]]
  ```

#### `Property:Has subobject display template`
- **Type:** Page (Template namespace)
- **Purpose:** Set on a subobject category. A template that shows all of a page's subobjects of this category, in place of the default section. It receives `category=` and `page=` and runs its own query.

#### `Property:Show backlinks for`
- **Type:** Page (Property namespace), multiple values
- **Purpose:** Adds a Backlinks section listing the pages that point to this one through each property.
- **Example:**
  ```wiki
  [[Show backlinks for::Property:Has author]]
  ```

See [Customizing Category Display](customizing-display.md) for how these fit together.

### Complete Category Example

```wiki
Category:Person
----
<!-- SemanticSchemas Start -->
[[Display label::Person]]
[[Has description::Represents a person in the system]]
[[Has display format::table]]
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

Generated displays show each field's value as stored, and Page values
as links. A property with `Is hidden = true` is stored but not shown,
and its `Inverse property label` labels its row in the Backlinks
section of the pages it points to. To show a value differently (as a
`mailto:` link, say), give the category its own display template or
edit its generated `/display` template. See
[Customizing Category Display](customizing-display.md).

### Complete Property Example

```wiki
Property:Has email
----
<!-- SemanticSchemas Start -->
[[Has type::Email]]
[[Display label::Email Address]]
[[Has description::Primary email address for contact]]
[[Allows multiple values::false]]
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

### Best Practices

1. **Use descriptive labels:** Always set `Display label` for user-facing names
2. **Document everything:** Use `Has description` to explain purpose
3. **Leverage inheritance:** Use parent categories to share common properties
4. **Validate constraints:** Use enumeration values or category restrictions for data quality
5. **Customize display per category:** When values need special rendering (`mailto:` link, external URL, etc.), edit the category's `/display` template or give it a display template of its own — see [Customizing Category Display](customizing-display.md).

---

## Related Documentation

- [Customizing Category Display](customizing-display.md) - Layered template system, override levels, primitive reference
- [Quick Reference](../reference/quick-reference.md) - Common commands and workflows
- [Main README](../../README.md) - Installation and basic usage

