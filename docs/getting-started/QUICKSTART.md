# SemanticSchemas Quick Start Guide

## Installation

1. **Install the extension:**
   ```bash
   cd /path/to/mediawiki/extensions/
   git clone https://github.com/labki-org/SemanticSchemas.git
   cd SemanticSchemas
   composer install --no-dev
   ```

2. **Enable in LocalSettings.php:**
   ```php
   wfLoadExtension( 'SemanticSchemas' );
   ```

3. **Update database:**
   ```bash
   php maintenance/update.php
   ```

## Creating Your First Ontology

### Step 1: Create Properties

Create Property pages with SMW datatypes. SemanticSchemas reads every page in the Property namespace; schema metadata goes between the SemanticSchemas markers:

**Property:Has full name**
```
<!-- SemanticSchemas Start -->
[[Has type::Text]]
[[Has description::The person's full name]]
[[Display label::Full name]]
<!-- SemanticSchemas End -->
```

**Property:Has email**
```
<!-- SemanticSchemas Start -->
[[Has type::Email]]
[[Has description::The person's email address]]
<!-- SemanticSchemas End -->
```

### Step 2: Create a Category with Schema Metadata

Each field is a `Property field` subobject on the category page:

**Category:Person**
```
<!-- SemanticSchemas Start -->
[[Has description::A person in our organization]]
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
 | For property = Property:Has biography
 | Is required = false
 | Has sort order = 3
}}
<!-- SemanticSchemas End -->
```

### Step 3: Generate Templates and Forms

**Via Special Page:**
1. Go to `Special:SemanticSchemas/generate`
2. Select "Person" category
3. Click "Generate"

**Via CLI:**
```bash
php extensions/SemanticSchemas/maintenance/regenerateArtifacts.php --category=Person --generate-display
```

This creates:
- `Template:Person/semantic` - Stores semantic data
- `Template:Person` - Dispatcher template
- `Template:Person/subobject` - Stores one Person as a subobject, for when another category uses Person as a subobject type
- `Template:Person/display` - Display template stub (see [Customizing Display Templates](#customizing-display-templates))
- `Form:Person` - PageForms form

Template parameters are named after properties: `Has full name` becomes `has_full_name`.

## Working with Multiple Inheritance

Create a category with multiple parents:

**Category:GraduateStudent**
```
<!-- SemanticSchemas Start -->
[[Has description::A graduate student]]
{{#subobject:
 |@category=Property field
 | For property = Property:Has advisor
 | Is required = true
}}
<!-- SemanticSchemas End -->
[[Category:Person]]
[[Category:LabMember]]
```

GraduateStudent will inherit all fields from both Person and LabMember, plus add its own required field "Has advisor".

## Common Tasks

### Add a New Property to Existing Category

Add a field to the category page:
```
{{#subobject:
 |@category=Property field
 | For property = Property:Has phone
 | Is required = false
}}
```

Then regenerate artifacts:
```bash
php extensions/SemanticSchemas/maintenance/regenerateArtifacts.php --category=Person
```

### Add Repeatable Structured Entries (Subobjects)

A category can hold repeatable entries of another category, such as a publication's authors. See [Subobjects at a Glance](../reference/quick-reference.md#subobjects-at-a-glance).

### Validate Your Ontology

Open `Special:SemanticSchemas/validate`. It checks the current schema and lists errors, such as circular inheritance or references to properties and categories that do not exist, and warnings.

## Customizing Display Templates

The display template (`Template:Person/display`) is generated as a stub that starts with an `<!-- SemanticSchemas:auto-regenerate ... -->` marker line. While the marker is there, regenerating with `--generate-display` updates it; remove the marker line and your edits are kept from then on:

```html
<div class="person-header">
  <h1>{{{has_full_name}}}</h1>
  {{#if:{{{has_email|}}}|
    <div class="contact">Email: {{{has_email}}}</div>
  }}
</div>

<div class="person-details">
  == Biography ==
  {{{has_biography}}}
</div>
```

## Tips and Best Practices

- **Use validation frequently** - Catch issues early
- **Don't edit semantic/dispatcher templates** - They're auto-generated
- **Customize display templates** - Remove the auto-regenerate marker first so your edits are kept
- **Use meaningful property names** - Start with "Has " for consistency
- **Document your properties** - Add descriptions on Property pages
- **Test inheritance carefully** - Multiple parents can be complex

## Troubleshooting

**"Property X does not exist" error:**
- Create the Property page first
- Make sure it has `[[Has type::...]]` annotation

**Templates not updating:**
- Run regenerateArtifacts.php
- Check write permissions
- Verify SMW is working

**Display looks broken:**
- Edit `Template:<Category>/display`
- Add CSS to MediaWiki:Common.css
- Check parameter names match (`Has full name` → `has_full_name`)

## Getting Help

- Check [Implementation Summary](../developer/IMPLEMENTATION.md) for technical details
- See [Main README](../../README.md) for full documentation
- Review [Architecture Guide](../developer/architecture.md) for technical architecture
- MediaWiki logs: `debug.log`
- Extension logs: Look for "SemanticSchemas:" prefix

