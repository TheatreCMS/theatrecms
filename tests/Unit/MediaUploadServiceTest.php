<?php

namespace TheatreCMS\Tests\Unit;

use GuzzleHttp\Psr7\UploadedFile;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use TheatreCMS\Services\MediaUploadService;

/**
 * @coversDefaultClass \TheatreCMS\Services\MediaUploadService
 */
class MediaUploadServiceTest extends TestCase
{
    private string $publicRoot;
    private string $uploadsDir;
    private MediaUploadService $service;

    protected function setUp(): void
    {
        $this->publicRoot = __DIR__ . '/.theatrecms-upload-test-' . uniqid();
        $this->uploadsDir = $this->publicRoot . '/uploads';
        mkdir($this->uploadsDir, 0755, true);

        $this->service = new MediaUploadService($this->publicRoot);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->uploadsDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->uploadsDir);
        rmdir($this->publicRoot);
    }

    public function testGenerateUniqueFilenameSlugifiesPunctuationAndSpaces(): void
    {
        $filename = $this->service->generateUniqueFilename('My Great Poster!', 'jpg', $this->uploadsDir);

        $this->assertSame('my-great-poster.jpg', $filename);
    }

    public function testGenerateUniqueFilenameTransliteratesAccentedCharacters(): void
    {
        $filename = $this->service->generateUniqueFilename('Café Menu', 'jpg', $this->uploadsDir);

        $this->assertSame('cafe-menu.jpg', $filename);
    }

    public function testGenerateUniqueFilenameFallsBackToFileWhenNothingSurvivesSlugification(): void
    {
        $filename = $this->service->generateUniqueFilename('★★★', 'jpg', $this->uploadsDir);

        $this->assertSame('file.jpg', $filename);
    }

    public function testGenerateUniqueFilenameAppendsIncrementingSuffixOnCollision(): void
    {
        touch($this->uploadsDir . '/poster.jpg');

        $second = $this->service->generateUniqueFilename('poster', 'jpg', $this->uploadsDir);
        $this->assertSame('poster-1.jpg', $second);

        touch($this->uploadsDir . '/poster-1.jpg');

        $third = $this->service->generateUniqueFilename('poster', 'jpg', $this->uploadsDir);
        $this->assertSame('poster-2.jpg', $third);
    }

    public function testGenerateUniqueFilenameTreatsTheExcludedFilenameAsNotACollision(): void
    {
        touch($this->uploadsDir . '/poster.jpg');

        $filename = $this->service->generateUniqueFilename('poster', 'jpg', $this->uploadsDir, 'poster.jpg');

        $this->assertSame('poster.jpg', $filename);
    }

    public function testGenerateUniqueFilenameDoesNotTouchTheFilesystem(): void
    {
        $this->service->generateUniqueFilename('poster', 'jpg', $this->uploadsDir);

        $this->assertSame([], glob($this->uploadsDir . '/*'));
    }

    public function testRenameToMovesTheFileAndReturnsTheNewUrl(): void
    {
        file_put_contents($this->uploadsDir . '/3ddfb7a0765f10f8c7b6c495.jpg', 'fake-bytes');

        $newUrl = $this->service->renameTo('/uploads/3ddfb7a0765f10f8c7b6c495.jpg', 'poster.jpg');

        $this->assertSame('/uploads/poster.jpg', $newUrl);
        $this->assertFileExists($this->uploadsDir . '/poster.jpg');
        $this->assertFileDoesNotExist($this->uploadsDir . '/3ddfb7a0765f10f8c7b6c495.jpg');
    }

    public function testRenameToReturnsNullForAMissingSourceFile(): void
    {
        $newUrl = $this->service->renameTo('/uploads/does-not-exist.jpg', 'poster.jpg');

        $this->assertNull($newUrl);
    }

    public function testRenameToReturnsNullAndPreservesFilesOnDestinationCollision(): void
    {
        file_put_contents($this->uploadsDir . '/source.jpg', 'source-bytes');
        file_put_contents($this->uploadsDir . '/poster.jpg', 'destination-bytes');

        $newUrl = $this->service->renameTo('/uploads/source.jpg', 'poster.jpg');

        $this->assertNull($newUrl);
        $this->assertSame('source-bytes', file_get_contents($this->uploadsDir . '/source.jpg'));
        $this->assertSame('destination-bytes', file_get_contents($this->uploadsDir . '/poster.jpg'));
    }

    public function testRenameToReturnsNullWhenFilesystemRenameFails(): void
    {
        file_put_contents($this->uploadsDir . '/source.jpg', 'source-bytes');

        $newUrl = $this->service->renameTo('/uploads/source.jpg', 'missing/poster.jpg');

        $this->assertNull($newUrl);
        $this->assertFileExists($this->uploadsDir . '/source.jpg');
    }

    private function svgUpload(string $markup): UploadedFile
    {
        return new UploadedFile(Utils::streamFor($markup), strlen($markup), UPLOAD_ERR_OK, 'Logo.svg', 'image/svg+xml');
    }

    public function testStoreSanitizesSvgs(): void
    {
        $url = $this->service->store($this->svgUpload(
            '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script><rect/></svg>'
        ));

        $this->assertSame('/uploads/logo.svg', $url);
        $stored = (string) file_get_contents($this->uploadsDir . '/logo.svg');
        $this->assertStringContainsString('<rect', $stored);
        $this->assertStringNotContainsStringIgnoringCase('script', $stored);
        $this->assertStringNotContainsStringIgnoringCase('onload', $stored);
    }

    public function testStoreRejectsAnUnparseableSvgWithoutWritingIt(): void
    {
        try {
            $this->service->store($this->svgUpload('not an svg'));
            $this->fail('Expected the SVG to be rejected.');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame([], glob($this->uploadsDir . '/*'));
    }
}
