## Theme Hooks

The new hook system mirrors WordPress' `apply_filters` API and makes it possible to mutate PHP-side data before a Twig template is rendered. The `HookManager` service is registered inside the DI container and exposed globally through the `add_filter()`/`apply_filters()` helpers defined in `app/hooks.php`. Since those helpers are loaded before any theme `functions.php` file runs, theme authors can register filters the same way they would in WordPress.

### Registering filters

Theme authors just need to call `add_filter()` with the tag they want to target. Filters receive the value being filtered as the first argument, followed by any additional context provided at the call site:

```php
add_filter('theatrecms/season', function (Season $season, Request $request, array $routeArgs) {
    // mutate $season before Twig renders the season detail template
    return $season;
});
```

Priorities work like WordPress (lower values run earlier). You can register callbacks from a theme's `functions.php`, or from any PHP class that has access to the global helper.

### Available hooks

| Tag | Description | Filtered value | Additional context |
|-----|-------------|----------------|---------------------|
| `theatrecms/season` | Fired before rendering `templates/seasons/single*.twig`. | `Season` entity | `Request`, route arguments |
| `theatrecms/production` | Fired before rendering `templates/seasons/production.html.twig`. | `Production` entity | `Request`, route arguments |
| `theatrecms/seasons` | Fired before rendering `templates/seasons/archive.html.twig`. | `array<Season>` | `Request` |
| `theatrecms/term` | Fired before rendering a taxonomy term archive (`/{urlPrefix}/{term-slug}`, see `taxonomies.md`). | `Term` entity | `Request`, route arguments |
| `theatrecms/term_archive_items` | Fired before rendering a taxonomy term archive, with the publicly visible items carrying the term. | `array<string, array<object>>` (singular content type => items) | The `Term`, `Request` |
| `theatrecms/the_title` | Fired by the `the_title()` Twig function (see `src/Twig/TitleExtension.php`), TheatreCMS's corollary to WordPress' `the_title()`/filterable `the_title`. Resolves the display title for whatever content entity is passed to it (`Page`/`Post`/`Work`/`Event` via `getTitle()`, `Production` via `getName()`, `Season` via `getLabel()`, `Person`/`Venue`/`Sponsor`/`Term` via `getName()`), then lets themes filter the resolved string. | `string` (the resolved title) | The entity passed to `the_title()` |
| `theatrecms/the_slug` | Fired by the `the_slug()` Twig function (see `src/Twig/SlugExtension.php`), TheatreCMS's corollary to WordPress' slug-style helpers. Resolves the stored URL slug for whatever content entity is passed to it (`getSlug()` on `Page`/`Post`/`Production`/`Work`/`Season`/`Person`/`Venue`/`Sponsor` and other models that extend the shared base), then lets themes filter the result. | `string` (the resolved slug) | The entity passed to `the_slug()` |
| `theatrecms/the_date` | Fired by the `the_date()` Twig function (see `src/Twig/DateExtension.php`), TheatreCMS's corollary to WordPress' `the_date()`/filterable date output. Resolves a post date string (prefers `publishedAt`, falls back to `createdAt`) using the requested format, then lets themes filter the result. | `string` (the resolved date) | The entity passed to `the_date()`, resolved `DateTimeImmutable`, requested format |
| `theatrecms/the_content` | Fired by the `the_content()` Twig function (see `src/Twig/ContentExtension.php`), TheatreCMS's corollary to WordPress' `the_content()`/filterable `the_content`. Resolves the rendered HTML for whatever content entity is passed to it (`Page`/`Post` via `getContent()`, `Production`/`Work` via `getDescription()`, `Season` via `getOverview()` — each converted from Editor.js JSON — `Person` via `getBiography()`, already-sanitized HTML), then lets themes filter the resulting markup. | `string` (the resolved HTML) | The entity passed to `the_content()` |
| `theatrecms/the_permalink` | Fired by the `the_permalink()` Twig function (see `src/Twig/PermalinkExtension.php`), TheatreCMS's corollary to WordPress' `the_permalink()`. Resolves the canonical relative URL for whatever content entity is passed to it: any item of a public content type under its type's configured prefix (see `ContentTypeRegistry`), nested under its parent's URL for hierarchical content (`/about/board-of-directors`, and productions under their season), `Page` at the site root, `Term` under its taxonomy's `urlPrefix`. Then lets themes filter the resulting URL; for a nested item the filter runs once, on the full URL. | `string` (the resolved URL) | The entity passed to `the_permalink()` |
| `theatrecms/the_featured_image_url` | Fired by the `the_featured_image_url()` Twig function (see `src/Twig/FeaturedImageExtension.php`), TheatreCMS's corollary to WordPress' `the_post_thumbnail_url()`. Resolves the stored featured image URL for whatever content entity is passed to it (any model exposing `getFeaturedImageUrl()`, e.g. `Production`/`Post`/`Season`), returning `''` when the entity has none. An optional second argument to `the_featured_image_url($entity, $size)` resolves a registered `ImageSizeRegistry` size instead of the full-size original (see `documentation/Theme/image-sizes.md`), falling back to the full size if that entity's image doesn't have that variant. Themes can then filter the result. | `string` (the resolved URL, or `''`) | The entity passed to `the_featured_image_url()`, the requested size name (`'full'` by default) |
| `theatrecms/the_address` | Fired by the `the_address()` Twig function (see `src/Twig/AddressExtension.php`), TheatreCMS's corollary to WordPress' address-formatting theme helpers. Resolves a `Venue`'s mailing address in the typical United States two-line format (street address, then `City, State ZIP`, skipping any blank line/part), then lets themes filter the result before it's HTML-escaped and rendered with a `<br>` between lines. | `string` (the resolved address, `\n`-separated) | The `Venue` passed to `the_address()` |
| `theatrecms/the_excerpt` | Fired by the `the_excerpt()` Twig function (see `src/Twig/ExcerptExtension.php`), TheatreCMS's corollary to WordPress' `the_excerpt()`. Resolves the excerpt for any content entity exposing `getExcerpt()` (every model using `HasExcerpt`: `Entry`, `Post`, `Production`), then lets themes filter the result. `SeoDescriptionResolver` uses the same resolver, so the filter also reaches the meta description. Frontend only: `getExcerpt()` itself is unfiltered, so the admin always edits the stored value. | `string` (the resolved excerpt) | The entity passed to `the_excerpt()` |
| `theatrecms/seo_title` | Fired by `SeoTagBuilder` (see `src/Theme/SeoTagBuilder.php`) while assembling the `<title>`/`og:title` value for a frontend page — after the resolved page title has been suffixed with the site name (via `SiteSettings`'s `seo.title_separator`), lets themes filter the final string. | `string` (the fully-suffixed title) | The un-suffixed base title |
| `theatrecms/seo_meta` | Fired by `SeoTagBuilder` after assembling the full set of meta tags for a frontend page (title, description, canonical URL, `og:image`, `og:type`, `twitter:card` — see `src/Theme/SeoMeta.php`), consumed by `theme_head()`/`ThemeHeadExtension`. Lets themes override any computed value wholesale. | `SeoMeta` (the assembled value object) | The entity being rendered (`null` for an archive/list page or the homepage), the content type string |
| `theatrecms/render_block` | Fired by `EditorJsHtmlConverter` (see `src/Text/EditorJsHtmlConverter.php`) for every Editor.js block it renders, including blocks inside a columns block. WordPress's `render_block`. Runs after the block's template (see `blocks.md`). Lets plugins change a block's markup, or render block types core doesn't know (core renders those as a paragraph of their `text`, or `''`) without shipping templates. The result is inserted as-is, so a callback that outputs anything from the block's data must sanitize it. | `string` (core's HTML for the block) | The block (`['type' => string, 'data' => array, ...]`) |
| `theatrecms/admin_head` | Fired in the admin layout's `<head>` (`templates/layouts/admin.html.twig`), after the Editor.js tool scripts and before the editor modules run. Lets plugins and themes add admin scripts and styles, e.g. Editor.js tools (see below). | `string` (HTML, `''` to start) | none |

Feel free to register new tags inside the theme or application code by calling `apply_filters()` manually wherever you need to expose a new extension point.

### Changing the Editor.js tools

Every admin editor is configured by `buildEditorJsConfig()` (`www/assets/js/editorjs-config.js`). Before handing the tools to Editor.js it runs each function in `window.THEATRECMS_EDITORJS_TOOL_FILTERS` over them, so a plugin or theme can add, replace or remove tools. Each function is called as `filter(tools, { scope, holder })` and returns the tools object (or changes it in place and returns nothing), twice per editor:

- `scope: 'column'`: the tools inside each column of a columns block. Every inline tool named in a tool's `inlineToolbar` must be among these, or the column fails to save.
- `scope: 'editor'`: the editor's own tools.

Add the function from a classic script printed through `theatrecms/admin_head`. Classic scripts run before the editor modules, and after the core tool scripts, so the core tool classes (`Quote`, `Header`, …) are available to extend. Pair it with a `theatrecms/render_block` filter so the frontend renders what the new tool saves. For example, a plugin giving quotes a palette background:

```php
add_filter('theatrecms/admin_head', fn(string $html): string => $html . '<script src="/plugin-assets/colored-quote.js"></script>');

add_filter('theatrecms/render_block', function (string $html, array $block): string {
    $color = /* look up $block['data']['colorScheme'] in the palette */ null;
    if ($block['type'] !== 'quote' || $color === null) {
        return $html;
    }

    return str_replace('<blockquote>', sprintf('<blockquote style="background-color: %s;">', htmlspecialchars($color, ENT_QUOTES)), $html);
});
```

```js
// colored-quote.js
class ColoredQuote extends Quote { /* adds a colorScheme setting */ }

(window.THEATRECMS_EDITORJS_TOOL_FILTERS ||= []).push((tools) => {
    if (tools.quote) {
        tools.quote = { ...tools.quote, class: ColoredQuote, config: { colorPalette: window.THEATRECMS_COLOR_PALETTE } };
    }
    return tools;
});
```

Plugin files live outside `www/`, so a plugin serves its scripts itself (e.g. a route registered in `boot()`) or prints them inline; a theme's scripts are already served from `www/themes/<theme>/assets/`.

### Available actions

| Tag | Description | Arguments |
|-----|-------------|-----------|
| `theatrecms/plugins_loaded` | Fired in `app/bootstrap.php` once every installed plugin has run `register()`, before the active theme's `functions.php` loads. Use it for work that depends on other plugins being registered (see `documentation/plugins.md`). | The `PluginManager` |

### Calling `apply_filters()` directly from a Twig template

`apply_filters()` is also exposed as a Twig function (see `src/Twig/HooksExtension.php`), so a template can declare its own extension point inline without needing a dedicated `the_x()` Twig function + resolver pair for every insertion point:

```twig
{{ apply_filters('theatrecms/schedule_details_footer', '', upcoming)|raw }}
```

The result isn't auto-marked as safe HTML — `apply_filters()` is generic and not every tag resolves to markup — so add `|raw` at the call site when the filtered value is meant to be inserted as HTML, same as anywhere else in these templates.

### Implementation notes

The `HookManager` persists callbacks by tag and priority, while `apply_filters()` loops through the registered callbacks in priority order. Theme authors can mutate the filtered value directly, and successive hooks will receive the mutated value.

Because the helpers live alongside the theme bootstrap, both theme developers and application code can rely on the same API: theme authors typically register filters from `themes/<active>/functions.php`, while application code calls `apply_filters()` to surface the new extension points before rendering Twig views.
