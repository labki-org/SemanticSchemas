# Customizing Category Display

Every page in a SemanticSchemas category shows its data in a box: a
table by default, or a sidebox floating at the right. This guide covers
the ways to change that box, from a one-line setting to a template of
your own.

## How a page is shown

A page in `Category:Book` calls `Template:Book`, which SemanticSchemas
generates from the category. That template:

1. stores the page's values through `Template:Book/semantic`;
2. shows them through the category's display template, which is
   `Template:Book/display` unless the category names another one;
3. lists the page's subobjects (for example its chapters), one section
   per subobject category;
4. adds the page to `Category:Book`.

`Template:Book`, `Book/semantic` and `Book/subobject` are rewritten
whenever the category is regenerated (by
`maintenance/regenerateArtifacts.php` or Special:SemanticSchemas); don't
edit them. `Book/display` is yours to change, as described below.

## Choose a format

Set `Has display format` on the category:

| Value | Result |
|-------|--------|
| `table` (default) | A table with one row per field |
| `sidebox` | The same rows in a box floating at the right |
| `none` | No box; the page shows only its own text |

The generated table has a heading row with the category's display
label, then one row per field. Empty fields get no row. Fields whose
property has `Is hidden = true` are stored but not shown. Page values
are shown as links.

### Backlinks

To list the pages that point to this one, set `Show backlinks for` to
one or more properties:

```wikitext
{{Category
| show_backlinks_for = Has author, Has reviewer
}}
```

The box then ends with a **Backlinks** section, with one row per
property listing the pages that use it to point here. Each row is
labelled with the property's `Inverse property label` (for example
"Books written" for `Has author`), or the property name if there is
none. A page that nothing points to gets no Backlinks section.

## Edit the generated display template

`Template:Book/display` starts with this line:

```
<!-- SemanticSchemas:auto-regenerate - Remove this line to prevent automatic updates -->
```

While the line is there, regeneration rewrites the template, for
example to add a row for a new field. Delete the line and edit the
template as you like; regeneration then leaves it alone. When that
happens, Special:SemanticSchemas and `regenerateArtifacts.php` show a
warning, because the template won't pick up fields added to the
category afterwards. Add those rows yourself, or put the line back to
let SemanticSchemas regenerate the template (your edits are then
replaced).

The template receives each field as a named parameter (see below), and
its rows use the shared templates listed under
[Building blocks](#building-blocks).

## Use your own display template

To draw pages with a template of your own, name it on the category:

```wikitext
{{Category
| has_display_template = BookCard
}}
```

`Has display template` takes precedence over `Has display format`, and
no `Book/display` is generated. Subcategories inherit the setting.

Your template receives every field of the category, including
inherited ones, as a named parameter. The parameter name is the
property name in lower case with spaces replaced by underscores:
`Has title` becomes `has_title`. Multiple values arrive as one
comma-separated string.

```wikitext
<!-- Template:BookCard -->
<includeonly><div class="book-card">
'''{{{has_title|}}}''' by {{Property/Page | value={{{has_author|}}} }}

{{Category/table-header | category=Book | label=Details }}
{{Category/property-row | prop=Has ISBN  | value={{{has_isbn|}}} }}
{{Category/property-row | prop=Has genre | value={{{has_genre|}}} }}
{{Category/table-footer}}
</div></includeonly>
```

Subobject sections are still added after your template.

## Show subobjects your own way

By default each subobject category gets a section on the page: a
heading with the category's label, then each subobject shown through
that category's display template (`Chapter/display`, or the
`Has display template` of the Chapter category). A subobject category
whose format is `none` gets no section. Subobjects are sorted by
`Has sort order` when the subobject category has that field.

To show all subobjects of a category your own way (say, all chapters as
rows of one table), set `Has subobject display template` on the
subobject category:

```wikitext
<!-- Category:Chapter -->
{{Category
| has_subobject_display_template = ChapterTable
}}
```

Every page with chapters then calls your template once in place of the
default section:

```wikitext
{{ChapterTable | category=Chapter | page=<the page's full name> }}
```

Your template runs its own query. For example:

```wikitext
<!-- Template:ChapterTable -->
<includeonly>{{#ask: [[-Has subobject::{{{page|{{FULLPAGENAME}}}}}]] [[Category:{{{category|Chapter}}}]]
 | ?Has chapter title=title
 | ?Has chapter summary=summary
 | format=template
 | introtemplate=ChapterTable/open
 | template=ChapterTable/row
 | outrotemplate=ChapterTable/close
 | named args=yes
 | link=none
 | mainlabel=-
 | sort=Has sort order
}}</includeonly>
```

```wikitext
<!-- Template:ChapterTable/open -->
<includeonly>{| class="wikitable"
! Title !! Summary</includeonly>
```

```wikitext
<!-- Template:ChapterTable/row -->
<includeonly>
|-
| {{{title|}}}
| {{{summary|}}}</includeonly>
```

```wikitext
<!-- Template:ChapterTable/close -->
<includeonly>
|}</includeonly>
```

SMW uses `introtemplate` and `outrotemplate` only when the query finds
something, so a page without chapters shows nothing.

## Building blocks

SemanticSchemas ships these templates. Generated display templates use
them, and you can use them in your own.

| Template | Parameters | What it does |
|----------|------------|--------------|
| `Category/table-header` | `category`, `label` | Opens a table and adds the heading row |
| `Category/table-footer` | `backlink_section` | Closes the table, after the optional Backlinks section |
| `Category/sidebox-header` | `category`, `label` | Opens a sidebox and adds the heading row |
| `Category/sidebox-footer` | `backlink_section` | Closes the sidebox |
| `Category/property-row` | `value`, and `label` or `prop` | One row; shows nothing when `value` is empty |
| `Category/backlinks` | `rows` | The Backlinks heading and its rows; shows nothing when `rows` is empty |
| `Property/Page` | `value` | Turns a comma-separated list of page names into links |

With `label`, `Category/property-row` uses that text. With `prop`, it
looks up the property's display label, which costs one query per row.

## Upgrades

The shipped templates are replaced when the wiki runs `update.php`. To
change one across the wiki, copy it to a new name (for example
`Template:MyWiki/property-row`) and use the copy in your own templates.
Settings on categories and properties, display templates you wrote,
and `/display` templates you customized are kept.
