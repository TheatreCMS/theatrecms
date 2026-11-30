<?php

namespace TheatreCMS\Controllers;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;
use TheatreCMS\ContentType\ContentTypeDefinition;
use TheatreCMS\Enums\ContentStatus;
use TheatreCMS\Repositories\ContentMetaRepository;
use TheatreCMS\Repositories\PageRepository;
use TheatreCMS\Theme\TemplateResolver;
use TheatreCMS\Traits\HandlesContentImages;
use TheatreCMS\Traits\RendersPublicContent;

/**
 * @extends BaseController<PageRepository>
 */
class PageController extends BaseController implements PublicContentController
{
    use RendersPublicContent;
    use HandlesContentImages;

    public function __construct(
        PageRepository $repository,
        EntityManagerInterface $em,
        Twig $twig,
        private readonly TemplateResolver $templateResolver,
        private readonly ContentMetaRepository $contentMeta,
    ) {
        parent::__construct($repository, $twig, $em);
    }

    protected function contentType(): string
    {
        return 'page';
    }

    protected function templateResolver(): TemplateResolver
    {
        return $this->templateResolver;
    }

    /**
     * Pages are hierarchical, so a page is found by its path (`about/board-of-directors`).
     */
    protected function fetchPublicItem(ContentTypeDefinition $definition, array $args): ?object
    {
        return $this->repository->fetchPublicByPath((string) ($args['path'] ?? ''));
    }

    public function index(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render(
            $response,
            'admin/pages/index.html.twig',
            $this->buildPaginatedViewData(
                $request,
                $this->repository,
                'pages',
                '/admin/pages',
                ['statuses' => ContentStatus::labels()]
            )
        );
    }

    public function create(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render($response, 'admin/pages/create.html.twig', [
            'statuses' => ContentStatus::labels(),
            'parents'  => $this->repository->fetchPossibleParents(null),
            'supportsHeroImage' => $this->supportsHeroImage($request),
        ]);
    }

    public function edit(Request $request, Response $response, array $args = []): Response
    {
        $page = $this->repository->fetch($args['id']);

        if (!$page) {
            return $response->withStatus(404);
        }

        return $this->twig->render($response, 'admin/pages/edit.html.twig', [
            'page'     => $page,
            'statuses' => ContentStatus::labels(),
            'parents'  => $this->repository->fetchPossibleParents($page),
            'supportsHeroImage' => $this->supportsHeroImage($request),
            'heroImageId' => $this->contentMeta->get($this->contentType(), $page->getId(), self::HERO_IMAGE_META_KEY),
        ]);
    }

    public function destroy(Request $request, Response $response, array $args = []): Response
    {
        $page = $this->repository->fetch($args['id']);
        if ($page) {
            try {
                $this->repository->delete($page);
            } catch (\Exception $e) {
                trigger_error("Unable to delete page: {$e->getMessage()}");
            }
        }

        $data = $this->buildPaginatedViewData(
            $request,
            $this->repository,
            'pages',
            '/admin/pages',
            ['statuses' => ContentStatus::labels()]
        );

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render($response, 'admin/pages/_list.html.twig', $data);
        }

        return $this->buildListRedirect($response, $request, '/admin/pages');
    }

    public function store(Request $request, Response $response, array $args = []): Response
    {
        $isHtmx = (bool) $request->getHeaderLine('HX-Request');
        $data = $request->getParsedBody();

        if (empty($data)) {
            if ($isHtmx) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type' => 'error', 'message' => 'No data received.',
                ]);
            }
            return $response->withStatus(400);
        }

        $heroError = $this->invalidHeroImageResponse($request, $response, $data['heroImageId'] ?? null);
        if ($heroError !== null) {
            return $heroError;
        }

        try {
            $page = $this->repository->create([
                'title'   => $data['title'] ?? null,
                'status'  => $data['status'] ?? ContentStatus::DRAFT->value,
                'content' => $data['content'] ?? null,
                'parentId' => $data['parentId'] ?? null,
            ]);
            $this->applyHeroImageIfSupported($request, $page->getId(), $data['heroImageId'] ?? null);
            $this->applyHeroTextIfSupported($request, $page->getId(), $data['heroText'] ?? null);
        } catch (\InvalidArgumentException $e) {
            if ($isHtmx) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type' => 'error', 'message' => $e->getMessage(),
                ]);
            }
            $response->getBody()->write($e->getMessage());
            return $response->withStatus(400);
        }

        $editUrl = '/admin/pages/edit/' . $page->getId();

        if ($isHtmx) {
            // The create form always submits via HTMX; HX-Redirect tells htmx to
            // navigate the whole page rather than swap the (unrendered) response body.
            return $response->withHeader('HX-Redirect', $editUrl);
        }

        return $response->withHeader('Location', $editUrl);
    }

    public function update(Request $request, Response $response, array $args = []): Response
    {
        $isHtmx = (bool) $request->getHeaderLine('HX-Request');
        $data = $request->getParsedBody();

        if (empty($data)) {
            if ($isHtmx) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type' => 'error', 'message' => 'No data received.',
                ]);
            }
            return $response->withStatus(400);
        }

        $data = $this->parseArgs($data, [
            'pageId' => 0, 'title' => null, 'status' => ContentStatus::DRAFT->value, 'content' => null, 'slug' => null,
            'parentId' => null, 'heroImageId' => null, 'heroText' => null,
        ]);

        $page = $this->repository->fetch((int) $data['pageId']);

        if (!$page) {
            if ($isHtmx) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type' => 'error', 'message' => 'Page not found.',
                ]);
            }
            return $response->withStatus(404);
        }

        if (empty($data['title']) || empty($data['content'])) {
            if ($isHtmx) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type' => 'error', 'message' => 'Title and content are required.',
                ]);
            }
            return $response->withStatus(400);
        }

        $status = ContentStatus::tryFrom($data['status']);
        if ($status === null) {
            if ($isHtmx) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type' => 'error', 'message' => 'Invalid status.',
                ]);
            }
            return $response->withStatus(400);
        }

        $heroError = $this->invalidHeroImageResponse($request, $response, $data['heroImageId']);
        if ($heroError !== null) {
            return $heroError;
        }

        try {
            $this->repository->moveTo($page, $this->repository->resolveParent($data['parentId']));
        } catch (\InvalidArgumentException $e) {
            if ($isHtmx) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type' => 'error', 'message' => $e->getMessage(),
                ]);
            }
            return $response->withStatus(400);
        }

        $page->setTitle($data['title']);
        $page->setStatus($status);
        $page->setContent($data['content']);
        $page->touchModified();

        if (!empty($data['slug'])) {
            $this->repository->updateSlug($page, $data['slug']);
        }

        $this->repository->update($page);
        $this->applyHeroImageIfSupported($request, $page->getId(), $data['heroImageId']);
        $this->applyHeroTextIfSupported($request, $page->getId(), $data['heroText']);

        if ($isHtmx) {
            return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                'type' => 'success', 'message' => 'Page saved successfully.',
            ]);
        }

        return $response->withHeader('Location', '/admin/pages');
    }
}
