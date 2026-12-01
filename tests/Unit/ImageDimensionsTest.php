<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TheatreCMS\Services\ImageDimensions;

class ImageDimensionsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/theatrecms-image-dimensions-test-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testReadsRasterImageDimensions(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('The gd extension is not available.');
        }

        imagepng(imagecreatetruecolor(40, 30), $this->dir . '/photo.png');

        $this->assertSame([40, 30], ImageDimensions::ofFile($this->dir . '/photo.png'));
    }

    public function testReadsSvgDimensionsFromTheMarkup(): void
    {
        file_put_contents($this->dir . '/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40"/>');

        $this->assertSame([120, 40], ImageDimensions::ofFile($this->dir . '/logo.svg'));
    }

    public function testReturnsNullForMissingOrUnreadableFiles(): void
    {
        file_put_contents($this->dir . '/broken.jpg', 'not an image');

        $this->assertNull(ImageDimensions::ofFile($this->dir . '/missing.png'));
        $this->assertNull(ImageDimensions::ofFile($this->dir . '/broken.jpg'));
    }
}
