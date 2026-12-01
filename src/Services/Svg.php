<?php

namespace TheatreCMS\Services;

use enshrined\svgSanitize\Sanitizer;

/**
 * SVG handling for the media library. SVGs are XML that a browser can run scripts from, so
 * every uploaded SVG is sanitized before it's stored, and since they can't be resized like
 * raster images, their dimensions come from the markup rather than getimagesize().
 */
class Svg
{
    public const EXTENSION = 'svg';
    public const MIME_TYPE = 'image/svg+xml';

    public static function isSvg(string $filename): bool
    {
        return strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === self::EXTENSION;
    }

    /**
     * Strips scripts, event handlers, remote references and anything else outside
     * enshrined/svg-sanitize's allowlist.
     *
     * @throws \InvalidArgumentException when the markup isn't a parseable SVG.
     */
    public static function sanitize(string $markup): string
    {
        $sanitizer = new Sanitizer();
        $sanitizer->removeRemoteReferences(true);

        $clean = $sanitizer->sanitize($markup);

        if (!is_string($clean) || trim($clean) === '') {
            throw new \InvalidArgumentException('That file is not a valid SVG image.');
        }

        return $clean;
    }

    /**
     * Width and height from the root element's viewBox, falling back to its width and
     * height attributes; null when neither gives positive numbers.
     *
     * @return array{0: int, 1: int}|null [width, height]
     */
    public static function dimensions(string $markup): ?array
    {
        // loadXML() throws a ValueError for empty input rather than returning false.
        if (trim($markup) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $loaded = $document->loadXML($markup, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $document->documentElement : null;
        if ($root === null || strtolower($root->localName) !== 'svg') {
            return null;
        }

        $viewBox = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox'))) ?: [];
        if (count($viewBox) === 4 && is_numeric($viewBox[2]) && is_numeric($viewBox[3])) {
            $dimensions = [(int) round((float) $viewBox[2]), (int) round((float) $viewBox[3])];
        } else {
            $dimensions = [self::length($root->getAttribute('width')), self::length($root->getAttribute('height'))];
        }

        return $dimensions[0] > 0 && $dimensions[1] > 0 ? $dimensions : null;
    }

    /**
     * A plain or px length as whole pixels; 0 for anything else (percentages, em, ...).
     */
    private static function length(string $value): int
    {
        return preg_match('/^\s*(\d+(?:\.\d+)?)\s*(px)?\s*$/i', $value, $match) === 1
            ? (int) round((float) $match[1])
            : 0;
    }
}
