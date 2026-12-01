<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TheatreCMS\Services\Svg;

class SvgTest extends TestCase
{
    public function testSanitizeStripsScriptsEventHandlersAndRemoteReferences(): void
    {
        $clean = Svg::sanitize(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" onload="alert(1)">'
            . '<script>alert(2)</script>'
            . '<a xlink:href="javascript:alert(3)"><circle r="5" onmouseover="alert(4)"/></a>'
            . '<image xlink:href="https://tracker.example/pixel.png"/>'
            . '</svg>'
        );

        $this->assertStringContainsString('<circle', $clean);
        foreach (['script', 'onload', 'onmouseover', 'javascript:', 'tracker.example'] as $payload) {
            $this->assertStringNotContainsStringIgnoringCase($payload, $clean);
        }
    }

    public function testSanitizeRejectsMarkupThatIsNotXml(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Svg::sanitize('not an svg');
    }

    /**
     * @return array<string, array{0: string, 1: array{0: int, 1: int}|null}>
     */
    public static function dimensionCases(): array
    {
        return [
            'viewBox' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40"/>', [120, 40]],
            'viewBox with commas and decimals' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0,0,99.6,40.2"/>', [100, 40]],
            'viewBox wins over attributes' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40" width="240" height="80"/>', [120, 40]],
            'width and height attributes' => ['<svg xmlns="http://www.w3.org/2000/svg" width="64px" height="32"/>', [64, 32]],
            'relative units only' => ['<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="2em"/>', null],
            'no size at all' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', null],
            'not an svg root' => ['<html viewBox="0 0 10 10"/>', null],
            'not xml' => ['nope', null],
            'empty' => ['', null],
            'whitespace only' => ["  \n", null],
        ];
    }

    /**
     * @param array{0: int, 1: int}|null $expected
     */
    #[DataProvider('dimensionCases')]
    public function testDimensions(string $markup, ?array $expected): void
    {
        $this->assertSame($expected, Svg::dimensions($markup));
    }

    public function testIsSvgMatchesTheExtensionCaseInsensitively(): void
    {
        $this->assertTrue(Svg::isSvg('/uploads/Logo.SVG'));
        $this->assertFalse(Svg::isSvg('/uploads/logo.svg.png'));
    }
}
