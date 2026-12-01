<?php

namespace TheatreCMS\Services;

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
     * @throws \Throwable whatever image-size generation throws, after the upload is removed.
     * @throws \RuntimeException if the uploads directory can't be created.
     */
    public function import(UploadedFileInterface $file, string $mediaType): Media
    {
        $url = $this->mediaUploadService->store($file);
        $path = $this->mediaUploadService->resolvePath($url);
        $dimensions = $mediaType === Media::TYPE_IMAGE && $path !== null ? ImageDimensions::ofFile($path) : null;
        // An SVG is stored sanitized, so the upload's own size and type don't describe it.
        $isSvg = Svg::isSvg($url);
        $size = $isSvg && $path !== null ? filesize($path) : $file->getSize();

        try {
            $media = $this->mediaRepository->create([
                'url'              => $url,
                'filename'         => basename($url),
                'originalFilename' => $file->getClientFilename(),
                'mimeType'         => $isSvg ? Svg::MIME_TYPE : $file->getClientMediaType(),
                'sizeBytes'        => $size !== false ? $size : null,
                'mediaType'        => $mediaType,
                'width'            => $dimensions[0] ?? null,
                'height'           => $dimensions[1] ?? null,
            ]);
        } catch (\Throwable $e) {
            // Don't leave a file on disk that the library doesn't know about.
            $this->mediaUploadService->delete($url);
            throw $e;
        }

        try {
            $this->imageVariantGenerator->generate($media);
        } catch (\Throwable $e) {
            // An image that can't be decoded fails here, after its record exists: remove the
            // record, the file and any sizes already written, so a retry doesn't duplicate it.
            $this->imageVariantGenerator->deleteFiles($media);
            $this->mediaRepository->delete($media);
            $this->mediaUploadService->delete($url);
            throw $e;
        }

        return $media;
    }
}
