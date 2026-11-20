# Template hierarchy

When a frontend route renders a page, TheatreCMS doesn't name one fixed template. It builds a
list of candidate templates, from most specific to most generic, and renders the first one that
exists. A theme can therefore restyle one season, every season, or every single page,
depending on which file it provides. This is modelled on WordPress's template hierarchy.

The lists are built by `TemplateResolver` (`src/Theme/TemplateResolver.php`).

## Where templates are looked up

Every candidate name is resolved through Twig's filesystem loader, which searches:

1. **The active theme**: `www/themes/<active>/templates/`. `ThemeManager::configureTwig()`
   prepends it, so a theme file always wins. The active theme is `themes.active` in
   `app/config.yaml` (default `default`).
2. **Core**: `templates/`. Core holds the layouts (`layouts/base.html.twig`), shared partials
   and the block templates. It doesn't provide `index.html.twig`, `single.html.twig` and the
   other page templates; the theme has to.

Core's directory is also registered as the `@core` namespace, so a theme template can extend or
include core's version of a file it overrides (`{% extends '@core/partials/page-hero.html.twig' %}`).
Plugins add their own Twig namespaces (`PluginInterface::twigPaths()`), referenced as
`@namespace/...`. A namespaced name isn't part of the hierarchy below.

`templates/layouts/admin.html.twig` and everything under `templates/admin/` are never themed.

## Single item

For one item of a content type (a season, a person, an entry of a custom type, a page),
`TemplateResolver::renderSingle()` tries:

1. `{dir}/single-{slug}.html.twig`, e.g. `seasons/single-2026-27.html.twig`
2. `{dir}/single.html.twig`, e.g. `seasons/single.html.twig`
3. `single.html.twig`
4. `index.html.twig`

## Content-type archive

For a type's listing page (`/seasons`, `/productions`), `TemplateResolver::renderArchive()` tries:

1. `{dir}/archive.html.twig`, e.g. `productions/archive.html.twig`
2. `archive.html.twig`
3. `index.html.twig`

A type registered with `hasArchive => false` (core's `page`) has no archive route.

## Taxonomy term archive

For a term's page, `TemplateResolver::renderTerm()` tries:

1. `taxonomy/{taxonomy}-{term-slug}.html.twig`, e.g. `taxonomy/genre-comedy.html.twig`
2. `taxonomy/{taxonomy}.html.twig`
3. `taxonomy.html.twig`
4. `archive.html.twig`
5. `index.html.twig`

See `taxonomies.md` for the context these templates receive.

## Homepage

`/` (defined in `www/index.php`) renders `index.html.twig` directly. There is no hierarchy and
no `front-page` template. It passes `posts` (published posts), `featuredProduction`,
`featuredProductionStatus` (`now-playing` or `upcoming`), `page` and `seo`.

## The template directory (`{dir}`)

`{dir}` is the type's **URL prefix**, not its key: content-type keys are singular (`season`), but
theme directories are plural (`seasons/`). It comes from `ContentTypeDefinition::templateDir()`:

| Type | Key | `{dir}` |
|------|-----|---------|
| Season | `season` | `seasons` |
| Production | `production` | `productions` |
| Person | `person` | `people` |
| Work | `work` | `works` |
| Venue | `venue` | `venues` |
| Event | `event` | `events` |
| Sponsor | `sponsor` | `sponsors` |
| Post | `post` | `posts` |
| Page | `page` | `pages` |
| A custom type | its key | its `urlPrefix` |

If a site renames a type's URL prefix in `app/config.yaml` (`content_types`), its template
directory moves with it.

A type with an empty URL prefix (core's `page`, served at the site root) uses its label, slugified
(`Pages` becomes `pages`).

### Notes on specific types

- **Pages** are hierarchical, but `single-{slug}` uses the page's own slug, not its path.
  `/about/board-of-directors` looks for `pages/single-board-of-directors.html.twig`.
- **Productions** have no `/productions/{slug}` route; a production's page is
  `/seasons/{season}/{production}`. It still renders through `productions/single-{slug}.html.twig`
  and `productions/single.html.twig`, not the season's templates. Because production slugs are
  only unique within a season, a `single-{slug}` template applies to every production with
  that slug, in any season.

## What the templates receive

`renderSingle()`, `renderArchive()` and `renderTerm()` add generic keys, so the shared
fallbacks (`single.html.twig`, `archive.html.twig`, `index.html.twig`) work for any type:

| Key | Single | Archive | Term |
|-----|--------|---------|------|
| `posts` | the item, in a one-element array | the items | every item, across all types |
| `page` | `{title}` from `TitleResolver` | `{title}`: the type's label | `{title}`: the term's name |
| `seo` | `SeoMeta` for the item | `SeoMeta` for the archive | `SeoMeta` for the term |

They also pass type-specific keys:

- **Single**: the item under its type key (`season`, `person`, `page`, ...). Productions also get
  `performances`.
- **Archive**: the items under the URL prefix, hyphens turned to underscores (`seasons`,
  `productions`).
- **Term**: `term`, `taxonomy` (its `TaxonomyDefinition`) and `items_by_type` (type key => items).

A key the route passes itself is never overwritten. Before rendering, the single item goes through
the `theatrecms/{type}` filter (entries also through `theatrecms/entry`), and archive items
through `theatrecms/{urlPrefix}`; see `hooks.md`.

Rendering also records the queried object, so the conditional tags (`is_single()`,
`is_archive()`, ...) work in any template of the hierarchy; see `ConditionalTags.md`.

## When nothing matches

If no candidate exists, the resolver returns the last one (`index.html.twig`) anyway, and Twig
throws a "template not found" error. Every theme must ship an `index.html.twig`.

## Examples

A theme that only has `index.html.twig` renders every page through it, using `posts` and `page`.

To give one person a custom page while every other person uses a shared layout:

```
www/themes/my-theme/templates/
├── index.html.twig
├── single.html.twig
└── people/
    ├── single.html.twig
    └── single-jane-doe.html.twig
```

A more specific template can extend a generic one and override only some blocks:

```twig
{# people/single-jane-doe.html.twig #}
{% extends 'people/single.html.twig' %}

{% block content %}
    {{ parent() }}
    <p>Our founding artistic director.</p>
{% endblock %}
```

## Other overridable templates

These are overridden by putting a file at the same path in the theme. They aren't chosen
through a candidate list:

- `layouts/base.html.twig`, the page shell most templates extend.
- `partials/...`, e.g. `partials/page-hero.html.twig`.
- `blocks/<type>.html.twig`, the markup for each Editor.js block (see `blocks.md`).

## Using the resolver in your own routes

A plugin or custom route can use the same hierarchy:

```php
// A single item: hierarchy, context keys, queried object and SEO in one call.
return $templateResolver->renderSingle($twig, $response, 'show', $show, ['show' => $show], 'shows');

// Or just choose the template and render it yourself.
$template = $templateResolver->resolve($twig, 'shows/calendar.html.twig', 'archive.html.twig', 'index.html.twig');
return $twig->render($response, $template, $context);
```

`resolveSingle()`, `resolveArchive()` and `resolveTerm()` return the chosen template name without
rendering.
