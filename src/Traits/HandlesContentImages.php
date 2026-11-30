<?php

namespace TheatreCMS\Traits;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use TheatreCMS\ContentType\ContentTypeDefinition;
use TheatreCMS\Models\Media;

/**
 * Shared featured-image + hero-image write path (apply on store/update, remove action)
 * for any BaseController subclass whose entity uses the HasFeaturedImage and
 * HasHeroImage model traits.
 *
 * Using classes must inject ContentMetaRepository as $this->contentMeta and implement
 * contentType() (used as the content_meta key and the shared image-field partial's
 * entityType param). routePrefix() defaults to contentType() . 's' — override it when
 * that's wrong (e.g. Person -> 'people').
 */
trait HandlesContentImages
{
    private const HERO_IMAGE_META_KEY = 'hero_image_id';

    private const HERO_TEXT_META_KEY = 'hero_text';

    abstract protected function contentType(): string;

    protected function routePrefix(): string
    {
        return $this->contentType() . 's';
    }

    protected function applyFeaturedImage(object $entity, mixed $featuredImageId): void
    {
        if (empty($featuredImageId)) {
            $entity->setFeaturedImage(null);
            return;
        }

        $image = $this->entityManager->getRepository(Media::class)->find((int) $featuredImageId);

        if ($image instanceof Media && !$image->isImage()) {
            throw new \InvalidArgumentException('Featured media must be an image.');
        }

        $entity->setFeaturedImage($image);
    }

    /**
     * Whether the request's content type supports a hero image (`supports: hero_image`). The
     * definition is attached to every content-type route's request (see app/routes.php); a
     * request without one, e.g. in a unit test, counts as supporting it.
     */
    protected function supportsHeroImage(Request $request): bool
    {
        $definition = $request->getAttribute(ContentTypeDefinition::class);

        return !$definition instanceof ContentTypeDefinition || $definition->supports('hero_image');
    }

    /**
     * applyHeroImage(), skipped for a type that doesn't support hero images, so turning the
     * feature off leaves any stored hero image alone.
     */
    protected function applyHeroImageIfSupported(Request $request, int $entityId, mixed $heroImageId): void
    {
        if ($this->supportsHeroImage($request)) {
            $this->applyHeroImage($entityId, $heroImageId);
        }
    }

    /**
     * An error response when the submitted hero media exists but isn't an image, or null
     * when it's fine (or the type doesn't support hero images). Call it before writing
     * anything, so a bad pick doesn't leave a half-saved or newly created item behind.
     * A missing or unknown ID is fine: applyHeroImage() treats it as clearing the hero image.
     */
    protected function invalidHeroImageResponse(Request $request, Response $response, mixed $heroImageId): ?Response
    {
        if (!$this->supportsHeroImage($request) || empty($heroImageId)) {
            return null;
        }

        $media = $this->entityManager->getRepository(Media::class)->find((int) $heroImageId);

        if (!$media instanceof Media || $media->isImage()) {
            return null;
        }

        $message = 'Hero media must be an image.';

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                'type'    => 'error',
                'message' => $message,
            ]);
        }

        $response->getBody()->write($message);
        return $response->withStatus(400);
    }

    protected function applyHeroImage(int $entityId, mixed $heroImageId): void
    {
        if (empty($heroImageId)) {
            $this->contentMeta->delete($this->contentType(), $entityId, self::HERO_IMAGE_META_KEY);
            return;
        }

        $image = $this->entityManager->getRepository(Media::class)->find((int) $heroImageId);

        if (!$image instanceof Media) {
            $this->contentMeta->delete($this->contentType(), $entityId, self::HERO_IMAGE_META_KEY);
            return;
        }

        if (!$image->isImage()) {
            throw new \InvalidArgumentException('Hero media must be an image.');
        }

        $this->contentMeta->set($this->contentType(), $entityId, self::HERO_IMAGE_META_KEY, (string) $image->getId());
    }

    /**
     * applyHeroText(), skipped for a type that doesn't support hero images, like applyHeroImageIfSupported().
     */
    protected function applyHeroTextIfSupported(Request $request, int $entityId, mixed $heroText): void
    {
        if ($this->supportsHeroImage($request)) {
            $this->applyHeroText($entityId, $heroText);
        }
    }

    /**
     * Stores the text shown with the hero image; blank text removes it.
     */
    protected function applyHeroText(int $entityId, mixed $heroText): void
    {
        $heroText = trim((string) ($heroText ?? ''));

        if ($heroText === '') {
            $this->contentMeta->delete($this->contentType(), $entityId, self::HERO_TEXT_META_KEY);
            return;
        }

        $this->contentMeta->set($this->contentType(), $entityId, self::HERO_TEXT_META_KEY, $heroText);
    }

    public function removeFeaturedImage(Request $request, Response $response, array $args = []): Response
    {
        $entity = $this->repository->fetch((int) ($args['id'] ?? 0));

        if ($entity === null) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => ucfirst($this->contentType()) . ' not found.',
                ]);
            }

            return $response->withStatus(404);
        }

        $entity->setFeaturedImage(null);
        $this->repository->update($entity);

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render($response, 'admin/partials/_featured_image_field.html.twig', [
                'entityType'       => $this->contentType(),
                'entityId'         => $entity->getId(),
                'featuredImageUrl' => null,
                'featuredImageId'  => null,
            ]);
        }

        return $response->withHeader('Location', '/admin/' . $this->routePrefix() . '/edit/' . $entity->getId());
    }

    public function removeHeroImage(Request $request, Response $response, array $args = []): Response
    {
        $entity = $this->repository->fetch((int) ($args['id'] ?? 0));

        if ($entity === null) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => ucfirst($this->contentType()) . ' not found.',
                ]);
            }

            return $response->withStatus(404);
        }

        $this->contentMeta->delete($this->contentType(), $entity->getId(), self::HERO_IMAGE_META_KEY);

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render($response, 'admin/partials/_featured_image_field.html.twig', [
                'entityType'       => $this->contentType(),
                'entityId'         => $entity->getId(),
                'field'            => 'hero',
                'label'            => 'Hero Image',
                'deleteUrl'        => '/admin/' . $this->routePrefix() . '/' . $entity->getId() . '/hero-image',
                'featuredImageUrl' => null,
                'featuredImageId'  => null,
            ]);
        }

        return $response->withHeader('Location', '/admin/' . $this->routePrefix() . '/edit/' . $entity->getId());
    }
}
