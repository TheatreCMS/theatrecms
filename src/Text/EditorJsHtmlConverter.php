<?php

/**
 * EditorJsHtmlConverter
 *
 * Converts Editor.js content (JSON string or decoded array) into safe HTML.
 *
 * Each block renders through a Twig template, `blocks/<type>.html.twig`: core's are in
 * templates/blocks/, and a theme overrides one by shipping the same path in its own
 * templates/ directory (or adds one for a block type core doesn't know). This class
 * validates and sanitizes each block's data into the template's variables; the
 * templates only lay out markup. See documentation/Theme/blocks.md.
 *
 * This class accepts Editor.js payloads in one of three forms:
 * - a JSON string containing the full Editor.js object (with a top-level "blocks" array),
 * - a decoded array (either the full Editor.js object or a plain array of blocks),
 * - or a plain array/string value which will be coerced into a single paragraph.
 *
 * The converter supports the following Editor.js block types:
 * - paragraph (default)
 * - header
 * - list (ordered/unordered)
 * - quote
 * - callout (icon + label + text on a colored background)
 * - image
 * - imageGallery (grid/list of images)
 * - carousel (sliding carousel of images, arrows/dots/autoplay)
 * - linkTool (bookmark-style link/card preview, @editorjs/link's block type)
 * - ctaCard (call-to-action card: text + button on a colored background)
 * - columns (2-3 side-by-side columns, each holding its own blocks)
 * - delimiter (renders an <hr />)
 * - checklist
 * - code
 *
 * Sanitization and safety:
 * - Inline tags allowed: b, strong, i, em, u, mark, code, del, s, br, a, cite
 * - For <a> tags only the href attribute is kept; the href value is validated
 *   to be http(s), mailto: (valid addresses) or tel: (a phone number) — all
 *   other attributes are dropped.
 * - Text colors from the text color tool (text-color-tool.js) are kept as
 *   <span style="color: ..."> with a validated color value; every other
 *   attribute and declaration is dropped, as are spans without a color.
 * - All other HTML is stripped. URLs are validated to be http(s) using PHP's
 *   FILTER_VALIDATE_URL and parsed scheme checks.
 * - Text content is escaped using htmlspecialchars after restoring the allowed
 *   inline tags, ensuring output is safe for inclusion in HTML.
 *
 * Usage example:
 * $themeManager = new ThemeManager(APP_ROOT . '/www/themes', 'default');
 * $converter = new EditorJsHtmlConverter($themeManager, fn() => $twig->getEnvironment());
 * $html = $converter->toHtml($editorJsJsonString);
 */

namespace TheatreCMS\Text;

use Closure;
use TheatreCMS\Theme\ThemeManager;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\Markup;

class EditorJsHtmlConverter
{
    private const INLINE_TAGS = [
        'b', 'strong', 'i', 'em', 'u', 'mark', 'code', 'del', 's', 'br', 'a', 'cite',
    ];

    /**
     * A CSS color value the text color tool can store: hex, rgb()/rgba()/hsl()/hsla() (how
     * browsers serialize colors), a CSS custom property, or a named color. The character set
     * keeps it from escaping the style attribute or adding declarations.
     */
    private const CSS_COLOR_PATTERN = '/^(?:#[0-9a-f]{3,8}|(?:rgba?|hsla?)\(\s*[0-9.%,\s\/+-]+\)'
        . '|var\(--[a-z0-9_-]+\)|[a-z]{3,30})$/i';

    /**
     * Ghost's kg-cta-bg-* background presets (see cards.min.css). Whitelisted
     * so a block's stored `backgroundColor` can only ever select one of these
     * real, styled classes.
     */
    private const CTA_BACKGROUND_PRESETS = [
        'purple', 'blue', 'green', 'yellow', 'red', 'pink', 'grey', 'white', 'none',
    ];

    /**
     * Used only when the active theme's theme.json doesn't declare a
     * settings.color.palette, so a callout block always has something to
     * render. Keep in sync with FALLBACK_COLOR_PALETTE in
     * www/assets/js/editorjs/callout.js.
     */
    private const FALLBACK_COLOR_PALETTE = [
        ['name' => 'grey', 'label' => 'Grey', 'color' => '#94a3b8'],
    ];

    /** A block type that can name a template file: blocks/<type>.html.twig. */
    private const BLOCK_TYPE_PATTERN = '/^[A-Za-z0-9_-]+$/';

    private ?Environment $twig = null;

    /**
     * @param (Closure(): Environment)|null $twigFactory The Twig environment to render block
     *        templates with, which resolves the active theme's overrides. Fetched on first
     *        render, since the app's Twig environment itself depends on this converter.
     *        Without it, only core's templates (templates/blocks/) are used.
     */
    public function __construct(
        private readonly ThemeManager $themeManager,
        private readonly ?Closure $twigFactory = null,
    ) {
    }

    /**
     * Convert an Editor.js payload to an HTML string.
     *
     * Accepts either a JSON string, a decoded array, or null. When given a
     * JSON string the method attempts to decode it and extract the `blocks`
     * array; when given an array it accepts either the full Editor.js object
     * (with `blocks`) or an array that already represents editor blocks. If the
     * payload cannot be decoded or contains no meaningful content an empty
     * string is returned.
     *
     * @param array|string|null $payload Editor.js payload (JSON string or decoded array)
     * @return string HTML representation (empty string when no content)
     */
    public function toHtml(array|string|null $payload): string
    {
        $blocks = $this->extractBlocks($payload);

        if ($blocks === []) {
            return '';
        }

        $html = [];
        foreach ($blocks as $block) {
            $rendered = $this->renderBlock($block);
            if ($rendered !== '') {
                $html[] = $rendered;
            }
        }

        return implode("\n", $html);
    }

    /**
     * Extract an array of Editor.js blocks from various payload shapes.
     *
     * - null => empty array
     * - JSON string => decoded and blocks extracted (if present)
     * - array => if contains `blocks` key, return that; if it already looks
     *   like a block array (each item is an array with a 'type') return it;
     *   otherwise coerce scalar segments into a single paragraph block.
     *
     * @param array|string|null $payload
     * @return array Array of blocks (each block is an associative array)
     */
    private function extractBlocks(array|string|null $payload): array
    {
        if ($payload === null) {
            return [];
        }

        if (is_string($payload)) {
            $trimmed = trim($payload);
            if ($trimmed !== '') {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    if (!empty($decoded['blocks']) && is_array($decoded['blocks'])) {
                        return $decoded['blocks'];
                    }
                    if ($this->isBlockArray($decoded)) {
                        return $decoded;
                    }
                }

                return [
                    [
                        'type' => 'paragraph',
                        'data' => ['text' => $trimmed],
                    ],
                ];
            }

            return [];
        }

        if (is_array($payload)) {
            if (!empty($payload['blocks']) && is_array($payload['blocks'])) {
                return $payload['blocks'];
            }

            if ($this->isBlockArray($payload)) {
                return $payload;
            }

            $text = implode("\n", array_map(static fn($segment) => is_scalar($segment) ? (string)$segment : '', $payload));
            if ($text === '') {
                return [];
            }

            return [
                [
                    'type' => 'paragraph',
                    'data' => ['text' => $text],
                ],
            ];
        }

        return [];
    }

    /**
     * Determine whether the given array already represents an Editor.js
     * blocks array.
     *
     * The method returns "true" if the array is non-empty and every element
     * is an array that contains at least a 'type' key.
     *
     * @param array $payload
     * @return bool
     */
    private function isBlockArray(array $payload): bool
    {
        foreach ($payload as $item) {
            if (!is_array($item) || empty($item['type'])) {
                return false;
            }
        }

        return !empty($payload);
    }

    /**
     * Render one block, then pass the HTML through the `theatrecms/render_block` filter
     * (WordPress's `render_block`) with the block, so plugins and themes can change a
     * block's markup or render block types core doesn't know. The filter also runs for
     * blocks inside columns. Its result is inserted as-is: a callback that adds content
     * from the block's data must sanitize it.
     *
     * @param array $block Block array with keys 'type' and optional 'data'
     * @return string Rendered HTML for the block (empty string if unsupported/empty)
     */
    private function renderBlock(array $block): string
    {
        return (string) apply_filters('theatrecms/render_block', $this->renderCoreBlock($block), $block);
    }

    /**
     * Render a block through its template, `blocks/<type>.html.twig`. Each core type's
     * method below validates and sanitizes the block's data into the template's variables
     * and decides when the block renders nothing. A type core doesn't know renders with
     * its template when a theme or plugin provides one (variables: `block` only), and as
     * a paragraph otherwise.
     */
    private function renderCoreBlock(array $block): string
    {
        $type = is_string($block['type'] ?? null) ? $block['type'] : 'paragraph';
        $data = is_array($block['data'] ?? null) ? $block['data'] : [];

        $vars = match ($type) {
            'paragraph'     => $this->paragraphVars($data),
            'header'        => $this->headerVars($data),
            'list'          => $this->listVars($data),
            'quote'         => $this->quoteVars($data),
            'callout'       => $this->calloutVars($data),
            'image'         => $this->imageVars($data),
            'imageGallery'  => $this->galleryVars($data),
            'carousel'      => $this->carouselVars($data),
            'linkTool'      => $this->bookmarkVars($data),
            'ctaCard'       => $this->ctaCardVars($data),
            'columns'       => $this->columnsVars($data),
            'checklist'     => $this->checklistVars($data),
            'code'          => $this->codeVars($data),
            'delimiter', 'sponsorBlock', 'scheduleBlock' => [],
            default         => false,
        };

        if ($vars === false) {
            if (preg_match(self::BLOCK_TYPE_PATTERN, $type) && $this->twig()->getLoader()->exists($this->templateName($type))) {
                return $this->renderTemplate($type, $block, []);
            }

            $type = 'paragraph';
            $vars = $this->paragraphVars($data);
        }

        return $vars === null ? '' : $this->renderTemplate($type, $block, $vars);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderTemplate(string $type, array $block, array $vars): string
    {
        return trim($this->twig()->render($this->templateName($type), ['block' => $block] + $vars));
    }

    private function templateName(string $type): string
    {
        return 'blocks/' . $type . '.html.twig';
    }

    private function twig(): Environment
    {
        if ($this->twig === null) {
            $this->twig = $this->twigFactory !== null
                ? ($this->twigFactory)()
                : new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), ['autoescape' => 'html']);
        }

        return $this->twig;
    }

    /**
     * Mark already-sanitized HTML as safe, so templates print it with `{{ }}` unescaped.
     */
    private function html(string $html): Markup
    {
        return new Markup($html, 'UTF-8');
    }

    /**
     * @param array $data Expecting ['cols' => [['blocks' => array], ...]]
     * @return array{columns: list<Markup>}|null Each column's rendered blocks; null when no column has content
     *
     * A columns block (@calumk/editorjs-columns) is side-by-side columns, each an Editor.js
     * document whose blocks render like top-level ones. Empty columns are kept so the others
     * stay in place. A columns block inside a column is skipped: the editor can't create one,
     * and skipping it bounds the recursion on hand-made payloads. Layout comes from
     * www/assets/css/columns.css.
     */
    private function columnsVars(array $data): ?array
    {
        $cols = $data['cols'] ?? [];
        if (!is_array($cols)) {
            return null;
        }

        $columns = [];
        $hasContent = false;

        foreach ($cols as $col) {
            $blocks = is_array($col) && is_array($col['blocks'] ?? null) ? $col['blocks'] : [];

            $html = [];
            foreach ($blocks as $block) {
                if (!is_array($block) || ($block['type'] ?? null) === 'columns' || !is_array($block['data'] ?? [])) {
                    continue;
                }

                $rendered = $this->renderBlock($block);
                if ($rendered !== '') {
                    $html[] = $rendered;
                }
            }

            $hasContent = $hasContent || $html !== [];
            $columns[] = $this->html(implode("\n", $html));
        }

        return $hasContent ? ['columns' => $columns] : null;
    }

    /**
     * @param array $data Expecting ['text' => string]
     */
    private function paragraphVars(array $data): ?array
    {
        $text = $this->sanitizeText((string) ($data['text'] ?? ''));

        return $text === '' ? null : ['text' => $this->html($text)];
    }

    /**
     * @param array $data Expecting ['level' => int, 'text' => string]
     */
    private function headerVars(array $data): ?array
    {
        $text = $this->sanitizeText((string) ($data['text'] ?? ''));
        if ($text === '') {
            return null;
        }

        return ['level' => max(1, min(6, (int) ($data['level'] ?? 1))), 'text' => $this->html($text)];
    }

    /**
     * Supports both the legacy flat Editor.js list format (`items` is an array of plain
     * strings) and the modern nested-list format (`items` is an array of `{content, items}`
     * objects, where `items` holds child list items of the same shape).
     *
     * @param array $data Expecting ['items' => array, 'style' => 'ordered'|'unordered']
     * @return array{tag: string, items: list<array{content: Markup, items: list<mixed>}>}|null
     */
    private function listVars(array $data): ?array
    {
        $items = $data['items'] ?? [];
        if (!is_array($items) || $items === []) {
            return null;
        }

        $listItems = $this->listItems($items);
        if ($listItems === []) {
            return null;
        }

        return ['tag' => ($data['style'] ?? 'unordered') === 'ordered' ? 'ol' : 'ul', 'items' => $listItems];
    }

    /**
     * @return list<array{content: Markup, items: list<mixed>}> The items with content or children
     */
    private function listItems(array $items): array
    {
        $listItems = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $text = $this->sanitizeText((string) ($item['content'] ?? ''));
                $children = is_array($item['items'] ?? null) ? $this->listItems($item['items']) : [];
            } else {
                $text = $this->sanitizeText((string) $item);
                $children = [];
            }

            if ($text !== '' || $children !== []) {
                $listItems[] = ['content' => $this->html($text), 'items' => $children];
            }
        }

        return $listItems;
    }

    /**
     * @param array $data Expecting ['text' => string, 'caption' => string|null]
     */
    private function quoteVars(array $data): ?array
    {
        $text = $this->sanitizeText((string) ($data['text'] ?? ''));
        if ($text === '') {
            return null;
        }

        return [
            'text' => $this->html($text),
            'caption' => $this->html($this->sanitizeText((string) ($data['caption'] ?? ''))),
        ];
    }

    /**
     * A callout: an icon + label header over body text, on a colored background.
     *
     * @param array $data Expecting ['text' => string, 'label' => string|null, 'icon' => string|null, 'colorScheme' => string|null]
     * @return array{text: Markup, label: Markup, icon: Markup, style: string}|null
     */
    private function calloutVars(array $data): ?array
    {
        $text = $this->sanitizeText((string) ($data['text'] ?? ''));
        if ($text === '') {
            return null;
        }

        $styles = [];
        $colorScheme = trim((string) ($data['colorScheme'] ?? ''));
        $themeColor = $this->findThemeColor($colorScheme);
        if ($themeColor !== null) {
            $styles['background-color'] = $themeColor;
        } else {
            foreach (
                [
                    'backgroundColor' => 'background-color',
                    'textColor' => 'color',
                ] as $dataKey => $property
            ) {
                $legacyColor = trim((string) ($data[$dataKey] ?? ''));
                if (ThemeManager::isValidCssColor($legacyColor)) {
                    $styles[$property] = $legacyColor;
                }
            }

            $legacyBorderColor = trim((string) ($data['borderColor'] ?? ''));
            if (ThemeManager::isValidCssColor($legacyBorderColor)) {
                $styles['border'] = '1px solid ' . $legacyBorderColor;
            }

            $styles['background-color'] ??= $this->resolveThemeColor('');
        }

        $style = '';
        foreach ($styles as $property => $value) {
            $style .= sprintf('%s: %s; ', $property, $value);
        }

        return [
            'text' => $this->html($text),
            'label' => $this->html($this->sanitizeText((string) ($data['label'] ?? ''))),
            'icon' => $this->html($this->sanitizeText((string) ($data['icon'] ?? ''))),
            'style' => rtrim($style),
        ];
    }

    /**
     * Resolve a block's stored `colorScheme` name to an actual CSS color
     * value, drawn from the active theme's `theme.json`
     * (`settings.color.palette`). Falls back to the palette's first entry
     * when the name is missing/unknown, and to FALLBACK_COLOR_PALETTE when
     * the active theme hasn't declared a palette at all.
     *
     * @param string $colorScheme
     * @return string CSS color value (already validated by ThemeManager)
     */
    private function resolveThemeColor(string $colorScheme): string
    {
        $color = $this->findThemeColor($colorScheme);
        if ($color !== null) {
            return $color;
        }

        return $this->themeColorPalette()[0]['color'];
    }

    private function findThemeColor(string $colorScheme): ?string
    {
        foreach ($this->themeColorPalette() as $entry) {
            if ($entry['name'] === $colorScheme) {
                return $entry['color'];
            }
        }

        return null;
    }

    /**
     * @return array<int, array{name: string, label: string, color: string}>
     */
    private function themeColorPalette(): array
    {
        $palette = $this->themeManager->getColorPalette();

        return $palette !== [] ? $palette : self::FALLBACK_COLOR_PALETTE;
    }

    /**
     * An image; null when its URL is invalid. The stretched/withBorder/withBackground
     * flags become CSS classes.
     *
     * @param array $data Expecting keys like 'file' (array with 'url'/'caption'), 'url', 'caption', 'stretched', 'withBorder', 'withBackground'
     * @return array{url: string, alt: string, caption: Markup, classes: list<string>}|null
     */
    private function imageVars(array $data): ?array
    {
        $file = is_array($data['file'] ?? null) ? $data['file'] : [];
        $url = $this->sanitizeImageUrl((string) ($file['url'] ?? $data['url'] ?? ''));
        if ($url === '') {
            return null;
        }

        $caption = $this->sanitizeText((string) ($data['caption'] ?? $file['caption'] ?? ''));
        $classes = ['editorjs-image'];
        if (!empty($data['stretched'])) {
            $classes[] = 'editorjs-image--stretched';
        }
        if (!empty($data['withBorder'])) {
            $classes[] = 'editorjs-image--bordered';
        }
        if (!empty($data['withBackground'])) {
            $classes[] = 'editorjs-image--background';
        }

        return ['url' => $url, 'alt' => $this->plainText($caption), 'caption' => $this->html($caption), 'classes' => $classes];
    }

    /**
     * @return list<array{url: string, alt: string, caption: Markup}> The items with a valid image URL
     */
    private function imageItems(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $images = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['url'] ?? null)) {
                continue;
            }

            $url = $this->sanitizeImageUrl($item['url']);
            if ($url === '') {
                continue;
            }

            $caption = is_string($item['caption'] ?? null) ? $this->sanitizeText($item['caption']) : '';
            $images[] = ['url' => $url, 'alt' => $this->plainText($caption), 'caption' => $this->html($caption)];
        }

        return $images;
    }

    /**
     * @param array $data Expecting ['items' => [['url' => string, 'caption' => string], ...], 'layout' => string, 'caption' => string]
     * @return array{items: list<array{url: string, alt: string, caption: Markup}>, layout: string, caption: Markup}|null
     */
    private function galleryVars(array $data): ?array
    {
        $items = $this->imageItems($data['items'] ?? []);
        if ($items === []) {
            return null;
        }

        return [
            'items' => $items,
            'layout' => in_array($data['layout'] ?? '', ['grid', 'list'], true) ? $data['layout'] : 'grid',
            'caption' => $this->html($this->sanitizeText((string) ($data['caption'] ?? ''))),
        ];
    }

    /**
     * A sliding carousel of images with optional captions, arrows, dots, and autoplay.
     *
     * @param array $data Expecting ['items' => [['url' => string, 'caption' => string], ...], 'autoplay' => bool, 'autoplaySpeed' => int, 'showArrows' => bool, 'showDots' => bool]
     * @return array{slides: list<array{url: string, alt: string, caption: Markup}>, autoplay: bool, autoplaySpeed: int, showArrows: bool, showDots: bool}|null
     */
    private function carouselVars(array $data): ?array
    {
        $slides = $this->imageItems($data['items'] ?? []);
        if ($slides === []) {
            return null;
        }

        return [
            'slides' => $slides,
            'autoplay' => !empty($data['autoplay']),
            'autoplaySpeed' => max(1000, (int) ($data['autoplaySpeed'] ?? 3000)),
            'showArrows' => !array_key_exists('showArrows', $data) || !empty($data['showArrows']),
            'showDots' => !array_key_exists('showDots', $data) || !empty($data['showDots']),
        ];
    }

    /**
     * A "linkTool" block (@editorjs/link's LinkTool) as a bookmark-style link card, in
     * Ghost's kg-bookmark-card markup so themes that ship Ghost's cards.css style it.
     *
     * @param array $data Expecting ['link' => string, 'meta' => ['title' => string, 'description' => string, 'image' => ['url' => string], 'publisher' => string, 'icon' => string]]
     * @return array{url: string, title: Markup, description: Markup, publisher: Markup, icon: string, image: string}|null
     */
    private function bookmarkVars(array $data): ?array
    {
        $url = $this->sanitizeUrl((string) ($data['link'] ?? ''));
        if ($url === '') {
            return null;
        }

        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];

        $title = $this->sanitizeText((string) ($meta['title'] ?? ''));
        if ($title === '') {
            $title = htmlspecialchars((string) (parse_url($url, PHP_URL_HOST) ?: $url), ENT_QUOTES, 'UTF-8');
        }

        return [
            'url' => $url,
            'title' => $this->html($title),
            'description' => $this->html($this->sanitizeText((string) ($meta['description'] ?? ''))),
            'publisher' => $this->html($this->sanitizeText((string) ($meta['publisher'] ?? $meta['author'] ?? ''))),
            'icon' => $this->sanitizeUrl((string) ($meta['icon'] ?? '')),
            'image' => $this->sanitizeUrl((string) ($meta['image']['url'] ?? '')),
        ];
    }

    /**
     * A "ctaCard" block: a short message plus a button on a colored background, in
     * Ghost's kg-cta-card markup (immersive, centered variant) so themes that ship
     * Ghost's cards.css style it. Null when the text or button link is missing/unsafe.
     *
     * @param array $data Expecting ['text' => string, 'buttonText' => string, 'buttonUrl' => string, 'backgroundColor' => string]
     * @return array{text: Markup, buttonText: Markup, buttonUrl: string, background: string}|null
     */
    private function ctaCardVars(array $data): ?array
    {
        $text = $this->sanitizeText((string) ($data['text'] ?? ''));
        $buttonUrl = $this->sanitizeLinkHref((string) ($data['buttonUrl'] ?? ''));

        if ($text === '' || $buttonUrl === '') {
            return null;
        }

        $buttonText = $this->sanitizeText((string) ($data['buttonText'] ?? ''));
        $background = (string) ($data['backgroundColor'] ?? 'purple');

        return [
            'text' => $this->html($text),
            'buttonText' => $this->html($buttonText !== '' ? $buttonText : 'Learn more'),
            'buttonUrl' => $buttonUrl,
            'background' => in_array($background, self::CTA_BACKGROUND_PRESETS, true) ? $background : 'purple',
        ];
    }

    /**
     * @param array $data Expecting ['items' => [['text' => string, 'checked' => bool], ...]]
     * @return array{items: list<array{text: Markup, checked: bool}>}|null
     */
    private function checklistVars(array $data): ?array
    {
        $items = $data['items'] ?? [];
        if (!is_array($items)) {
            return null;
        }

        $checklist = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $text = $this->sanitizeText((string) ($item['text'] ?? ''));
            if ($text !== '') {
                $checklist[] = ['text' => $this->html($text), 'checked' => !empty($item['checked'])];
            }
        }

        return $checklist === [] ? null : ['items' => $checklist];
    }

    /**
     * @param array $data Expecting ['code' => string]
     * @return array{code: string}|null The raw code; the template escapes it
     */
    private function codeVars(array $data): ?array
    {
        $code = $data['code'] ?? '';

        return is_string($code) && $code !== '' ? ['code' => $code] : null;
    }

    /**
     * Sanitized text as plain text (tags removed, entities decoded), for attributes like
     * an image's alt, which the template escapes.
     */
    private function plainText(string $sanitized): string
    {
        return html_entity_decode(strip_tags($sanitized), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Sanitize a user-supplied text fragment.
     *
     * - Strips disallowed tags while retaining a small set of inline tags.
     * - Removes attributes and non-inline tags.
     * - Escapes the remaining content to prevent XSS, then restores the
     *   allowed inline tags.
     *
     * @param string $value Raw HTML/text fragment
     * @return string Sanitized text safe for inclusion inside block HTML
     */
    private function sanitizeText(string $value): string
    {
        $stripped = strip_tags($value, $this->allowedTags());
        // Whether each open <span> was kept, so its closing tag is kept or dropped to match.
        $spanStack = [];
        $cleaned = preg_replace_callback(
            '/<\/?([a-z]+)[^>]*>/i',
            function (array $matches) use (&$spanStack): string {
                $tag = strtolower($matches[1]);
                $closing = str_starts_with($matches[0], '</');
                if ($tag === 'span') {
                    return $this->sanitizeColorSpan($closing, $matches[0], $spanStack);
                }
                if (!in_array($tag, self::INLINE_TAGS, true)) {
                    return '';
                }
                if ($tag === 'a') {
                    if ($closing) {
                        return '</a>';
                    }
                    if (
                        preg_match('/\bhref\s*=\s*"([^"]*)"/', $matches[0], $hrefMatch) ||
                        preg_match("/\\bhref\\s*=\\s*'([^']*)'/", $matches[0], $hrefMatch)
                    ) {
                        $href = html_entity_decode($hrefMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $safeHref = $this->sanitizeLinkHref($href);
                        if ($safeHref !== '') {
                            return sprintf('<a href="%s">', $safeHref);
                        }
                    }
                    return '';
                }
                return $closing ? sprintf('</%s>', $tag) : sprintf('<%s>', $tag);
            },
            $stripped
        );

        // Decode HTML entities to their UTF-8 characters before re-encoding,
        // so named entities from EditorJS (e.g. &nbsp;, &mdash;) are not
        // double-encoded into literal &amp;nbsp; in the output.
        $decoded = html_entity_decode((string) $cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $escaped = htmlspecialchars($decoded, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return trim($this->restoreAllowedTags($escaped));
    }

    /**
     * Sanitize one opening or closing <span>.
     *
     * An opening span with a valid text color becomes <span style="color: ...">, one without is
     * dropped. A closing span follows what happened to its opening span via $stack.
     *
     * @param list<bool> $stack whether each open span was kept
     */
    private function sanitizeColorSpan(bool $closing, string $html, array &$stack): string
    {
        if ($closing) {
            // A stray closing tag (no open one) pops null and is dropped.
            return array_pop($stack) === true ? '</span>' : '';
        }

        $style = $this->colorStyle($html);
        $stack[] = $style !== '';

        return $style === '' ? '' : sprintf('<span style="%s">', $style);
    }

    /**
     * A tag's text color as "color: <value>", or '' when it has no valid one. Reads the `color`
     * declaration of the `style` attribute; every other declaration is dropped.
     */
    private function colorStyle(string $html): string
    {
        $color = null;

        if (preg_match('/\bstyle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $attr)) {
            $style = html_entity_decode($attr[1] . ($attr[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            foreach (explode(';', $style) as $declaration) {
                [$property, $propertyValue] = array_pad(explode(':', $declaration, 2), 2, '');
                if (strtolower(trim($property)) === 'color') {
                    $color = $propertyValue;
                }
            }
        }

        $color = trim(html_entity_decode((string) $color, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return preg_match(self::CSS_COLOR_PATTERN, $color) ? 'color: ' . $color : '';
    }

    /**
     * Restore allowed inline tags that were escaped by htmlspecialchars.
     *
     * @param string $value
     * @return string
     */
    private function restoreAllowedTags(string $value): string
    {
        // Color spans from sanitizeColorTag(); the color's character set survives
        // htmlspecialchars unchanged, so this can only restore a validated color style.
        $value = (string) preg_replace(
            '/&lt;span style=&quot;(color: [a-z0-9#(),.%\/\s_+-]+)&quot;&gt;/i',
            '<span style="$1">',
            $value
        );
        $value = str_replace('&lt;/span&gt;', '</span>', $value);

        foreach (self::INLINE_TAGS as $tag) {
            if ($tag === 'br') {
                $value = str_replace(['&lt;br&gt;', '&lt;br/&gt;'], '<br>', $value);
                continue;
            }

            if ($tag === 'a') {
                $value = (string) preg_replace('/&lt;a href=&quot;(.+?)&quot;&gt;/', '<a href="$1">', $value);
                $value = str_replace('&lt;/a&gt;', '</a>', $value);
                continue;
            }

            $value = str_replace(
                ['&lt;' . $tag . '&gt;', '&lt;/' . $tag . '&gt;'],
                ["<$tag>", "</$tag>"],
                $value
            );
        }

        return $value;
    }

    /**
     * Build a strip_tags-allowed-tags string from the INLINE_TAGS constant.
     *
     * @return string e.g. '<b><strong><i>...'
     */
    private function allowedTags(): string
    {
        return '<' . implode('><', [...self::INLINE_TAGS, 'span']) . '>';
    }

    /**
     * Validate an image `src` value: either a root-relative path (e.g. the
     * `/uploads/<filename>` URLs produced by {@see \TheatreCMS\Controllers\ImageUploadController})
     * or a fully-qualified http(s) URL. Root-relative paths can only ever
     * resolve on this same origin, so they're safe without the stricter
     * absolute-URL check {@see sanitizeUrl()} applies to things like anchor
     * hrefs; protocol-relative ("//host/...") values are rejected as they
     * can point off-origin.
     *
     * @param string $value
     * @return string The path/URL unchanged, or empty string when invalid
     */
    private function sanitizeImageUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (
            str_starts_with($value, '/')
            && !str_starts_with($value, '//')
            && !str_starts_with($value, '/\\')
        ) {
            return preg_match('/[\s\x00-\x1F<>"\']/', $value) ? '' : $value;
        }

        return $this->sanitizeUrl($value);
    }

    /**
     * Validate a clickable link's href (inline <a> tags, CTA buttons): an http(s) URL as
     * sanitizeUrl() allows, a mailto: link whose addresses are all valid, or a tel: link holding
     * a phone number. Image and preview URLs use sanitizeUrl(), which stays http(s)-only.
     *
     * @return string The href (tel: numbers without spaces), or empty string when invalid
     */
    private function sanitizeLinkHref(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^mailto:([^?\s"\'<>]+)(\?[^\s"\'<>]*)?$/i', $value, $mailto)) {
            foreach (explode(',', rawurldecode($mailto[1])) as $address) {
                if (filter_var(trim($address), FILTER_VALIDATE_EMAIL) === false) {
                    return '';
                }
            }

            return 'mailto:' . $mailto[1] . ($mailto[2] ?? '');
        }

        if (preg_match('/^tel:(\+?[0-9().\- ]{3,32})$/i', $value, $tel)) {
            $number = str_replace(' ', '', $tel[1]);

            return preg_match('/[0-9]{3}/', preg_replace('/[^0-9]/', '', $number) ?? '') ? 'tel:' . $number : '';
        }

        return $this->sanitizeUrl($value);
    }

    /**
     * Validate and normalize a URL string. Only http/https schemes are allowed.
     *
     * @param string $value
     * @return string Normalized URL or empty string when invalid
     */
    private function sanitizeUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        // FILTER_FLAG_SCHEME_REQUIRED was removed in PHP 8.0 — validate the URL
        // normally and perform an explicit scheme check below.
        $normalized = filter_var($value, FILTER_VALIDATE_URL);
        if ($normalized === false) {
            return '';
        }

        $scheme = parse_url($normalized, PHP_URL_SCHEME);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return '';
        }

        return $normalized;
    }
}
