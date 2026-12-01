## Block Templates

Content written in the Editor.js editor (page and post content, production descriptions,
season overviews, …) is stored as JSON blocks. `EditorJsHtmlConverter`
(`src/Text/EditorJsHtmlConverter.php`) turns them into HTML for `the_content()` and the
`editorjs_to_html` filter, rendering each block through a Twig template:

```
templates/blocks/<type>.html.twig
```

`<type>` is the block's Editor.js type, exactly as stored: `paragraph`, `header`, `list`,
`quote`, `callout`, `image`, `imageGallery`, `carousel`, `linkTool`, `ctaCard`, `columns`,
`checklist`, `code`, `delimiter`, `sponsorBlock`, `scheduleBlock`.

### Overriding a block

Copy the core template to the same path in your theme and edit it:

```
www/themes/my-theme/templates/blocks/quote.html.twig
```

Theme templates are found before core's (see `ThemeManager::configureTwig()`), so the
theme's copy is used from then on. To wrap core's markup rather than replace it, include
the core template through the `@core` namespace:

```twig
<div class="pull-quote">{% include '@core/blocks/quote.html.twig' %}</div>
```

Each core template's header comment lists its variables.

### What a template receives

- **Prepared variables** (`text`, `caption`, `url`, `items`, …): the converter has already
  validated and sanitized these. HTML values (sanitized text, which can hold a few inline
  tags such as `<b>`, `<a href>` and color `<span>`s) are passed as safe markup, so print
  them with `{{ text }}`, no `|raw` needed. URLs are validated and are plain strings,
  escaped when printed.
- **`block`**: the raw block as stored (`{type, data, id, tunes}`), for anything core
  doesn't prepare, e.g. a field a plugin's editor tool adds. It is unsanitized user
  input: print it with `{{ }}` so Twig escapes it, never with `|raw`, and validate
  anything you put in a `style`, `href` or `src` attribute. Colors can be checked
  against the theme's palette (the `theme_color_palette` global):

```twig
{% set color = theme_color_palette|filter(c => c.name == block.data.colorScheme)|first %}
<blockquote{% if color %} style="background-color: {{ color.color }}"{% endif %}>
```

The converter decides when a block renders nothing (a paragraph with no text, an image
with an invalid URL, …) before the template runs, so templates aren't called for those.

### Adding a block type

A theme can render a block type core doesn't know (one added by a plugin's editor tool)
by shipping `templates/blocks/<type>.html.twig`; it receives only `block`, so it does all
of its own escaping and validation. Types without a template render as a paragraph of
their `data.text`, as before. Type names that aren't letters, digits, `_` or `-` never map
to a template.

### Filtering the result

After the template, every block's HTML goes through the `theatrecms/render_block` filter
(see `hooks.md`), which plugins can use without shipping templates.
