<?php

namespace TheatreCMS\Services;

use GuzzleHttp\Psr7\UploadedFile;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\UploadedFileInterface;
use TheatreCMS\Models\Media;
use TheatreCMS\Repositories\MediaRepository;

/**
 * Adds an uploaded file to the media library: stores it under /uploads, creates its Media
 * row and generates its image sizes. Every upload path goes through here (the media library
 * and featured-image picker, and the EditorJS image, gallery and carousel blocks), so every
 * uploaded file is listed in the library and gets the theme's image sizes.
 */
class MediaImporter
{
    public function __construct(
        private readonly MediaUploadService $mediaUploadService,
        private readonly MediaRepository $mediaRepository,
        private readonly ImageVariantGenerator $imageVariantGenerator
    ) {
    }

    /**
     * @param string $mediaType one of Media::ALL_TYPES; callers classify the file first.
     *
     * @throws \InvalidArgumentException if the file's extension or $mediaType isn't supported,
     *         or an SVG can't be parsed.
     * @throws \RuntimeException if the uploads directory can't be created.
     */
    public function import(UploadedFileInterface $file, string $mediaType): Media
    {
        if (Svg::isSvg($file->getClientFilename() ?? '')) {
            $file = $this->sanitizedSvg($file);
        }

        $url = $this->mediaUploadService->store($file);
        $path = $this->mediaUploadService->resolvePath($url);
        $dimensions = $mediaType === Media::TYPE_IMAGE && $path !== null ? ImageDimensions::ofFile($path) : null;

        try {
            $media = $this->mediaRepository->create([
                'url'              => $url,
                'filename'         => basename($url),
                'originalFilename' => $file->getClientFilename(),
                'mimeType'         => $file->getClientMediaType(),
                'sizeBytes'        => $file->getSize(),
                'mediaType'        => $mediaType,
                'width'            => $dimensions[0] ?? null,
                'height'           => $dimensions[1] ?? null,
            ]);
        } catch (\Throwable $e) {
            // Don't leave a file on disk that the library doesn't know about.
            $this->mediaUploadService->delete($url);
            throw $e;
        }

        $this->imageVariantGenerator->generate($media);

        return $media;
    }

    /**
     * The upload with its SVG markup sanitized, so nothing unsanitized ever reaches /uploads.
     *
     * @throws \InvalidArgumentException if the file isn't a parseable SVG.
     */
    private function sanitizedSvg(UploadedFileInterface $file): UploadedFileInterface
    {
        $clean = Svg::sanitize((string) $file->getStream());

        return new UploadedFile(
            Utils::streamFor($clean),
            strlen($clean),
            UPLOAD_ERR_OK,
            $file->getClientFilename(),
            Svg::MIME_TYPE
        );
    }
}
