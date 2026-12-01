<?php

namespace TheatreCMS\Services;

/**
 * Reads an image file's pixel dimensions: SVGs from their markup (see Svg::dimensions()),
 * everything else with getimagesize().
 */
class ImageDimensions
{
    /**
     * @return array{0: int, 1: int}|null [width, height]; null when the file is missing or
     *         its size can't be determined.
     */
    public static function ofFile(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        if (Svg::isSvg($path)) {
            $markup = file_get_contents($path);

            return $markup !== false ? Svg::dimensions($markup) : null;
        }

        $size = @getimagesize($path);

        return $size !== false ? [$size[0], $size[1]] : null;
    }
}
