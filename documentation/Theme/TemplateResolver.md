## TemplateResolver

`TemplateResolver` (`src/Theme/TemplateResolver.php`) implements the template hierarchy: given
candidate template names in descending order of specificity, it returns the first one the Twig
loader can find, or the last candidate if none exists.

- `resolve($twig, ...$candidates)`: the general form.
- `resolveSingle()`, `resolveArchive()`, `resolveTerm()`: the candidate lists for single items,
  content-type archives and taxonomy terms.
- `renderSingle()`, `renderArchive()`, `renderTerm()`: resolve and render in one step, adding the
  generic context keys (`posts`, `page`, `seo`) and recording the queried object.

It's a container service (it depends on `TitleResolver`, `QueriedObject` and `SeoTagBuilder`), so
fetch it from the container rather than constructing it.

See `template-hierarchy.md` for the full lookup order, template directories and context.
