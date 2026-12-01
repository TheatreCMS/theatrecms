<?php

namespace TheatreCMS\Controllers;

use TheatreCMS\Models\Media;
use TheatreCMS\Repositories\SponsorRepository;
use TheatreCMS\Services\MediaTypeClassifier;
use TheatreCMS\Services\MediaUploadService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Views\Twig;
use TheatreCMS\Theme\TemplateResolver;
use TheatreCMS\Traits\RendersPublicContent;

/**
 * @extends BaseController<SponsorRepository>
 */
class SponsorController extends BaseController implements PublicContentController, HasAdditionalAdminRoutes
{
    use RendersPublicContent;

    protected SponsorRepository $sponsorRepository;
    private MediaUploadService $imageUploadService;

    public static function additionalAdminRoutes(): array
    {
        return [
            ['get', '/quick-create', 'quickCreate'],
            ['post', '/quick-create', 'quickStore'],
            ['delete', '/{id}/logo', 'removeLogo'],
        ];
    }

    public function __construct(
        SponsorRepository $repository,
        Twig $twig,
        MediaUploadService $imageUploadService,
        private readonly TemplateResolver $templateResolver,
    ) {
        parent::__construct($repository, $twig);
        $this->sponsorRepository  = $repository;
        $this->imageUploadService = $imageUploadService;
    }

    protected function templateResolver(): TemplateResolver
    {
        return $this->templateResolver;
    }

    public function index(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render(
            $response,
            'admin/sponsors/index.html.twig',
            $this->buildPaginatedViewData($request, $this->sponsorRepository, 'sponsors', '/admin/sponsors')
        );
    }

    public function create(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render($response, 'admin/sponsors/create.html.twig');
    }

    public function edit(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render($response, 'admin/sponsors/edit.html.twig', [
            'sponsor' => $this->sponsorRepository->fetch($args['id']),
        ]);
    }

    public function destroy(Request $request, Response $response, array $args = []): Response
    {
        $sponsor = $this->sponsorRepository->fetch(intval($args['id']));
        if ($sponsor) {
            $this->sponsorRepository->delete($sponsor);
        }

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render(
                $response,
                'admin/sponsors/_list.html.twig',
                $this->buildPaginatedViewData($request, $this->sponsorRepository, 'sponsors', '/admin/sponsors')
            );
        }

        return $this->buildListRedirect($response, $request, '/admin/sponsors');
    }

    public function removeLogo(Request $request, Response $response, array $args = []): Response
    {
        $sponsor = $this->sponsorRepository->fetch(intval($args['id']));

        if (is_null($sponsor)) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => 'Sponsor not found.',
                ]);
            }
            return $response->withStatus(404);
        }

        $this->imageUploadService->delete($sponsor->getLogoUrl());
        $sponsor->setLogoUrl('');
        $this->sponsorRepository->update($sponsor);

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render($response, 'admin/sponsors/_logo_removed.html.twig', [
                'sponsor' => $sponsor,
            ]);
        }

        return $response->withHeader('Location', '/admin/sponsors/edit/' . $sponsor->getId());
    }

    public function store(Request $request, Response $response, array $args = []): Response
    {
        $data = $request->getParsedBody();

        if (empty($data)) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => 'Unable to create sponsor. Please check your input.',
                ]);
            }
            return $response->withStatus(400);
        }

        $data = $this->parseArgs($data, [
            'name' => null,
            'logoUrl' => null,
            'websiteUrl' => null,
        ]);

        $sponsor = $this->sponsorRepository->create($data);
        $editUrl = '/admin/sponsors/edit/' . $sponsor->getId();

        if ($request->getHeaderLine('HX-Request')) {
            return $response->withHeader('HX-Redirect', $editUrl);
        }

        return $response->withHeader('Location', $editUrl);
    }

    public function quickCreate(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render($response, 'admin/sponsors/_quick_create_modal.html.twig');
    }

    public function quickStore(Request $request, Response $response, array $args = []): Response
    {
        $data = $request->getParsedBody();
        $name = trim($data['name'] ?? '');

        if (empty($name)) {
            return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                'type'    => 'error',
                'message' => 'A name is required to create a sponsor.',
            ]);
        }

        $sponsor = $this->sponsorRepository->create([
            'name'       => $name,
            'websiteUrl' => trim($data['websiteUrl'] ?? '') ?: null,
            'logoUrl'    => null,
        ]);

        $trigger = json_encode([
            'entityCreated' => [
                'id'   => $sponsor->getId(),
                'name' => $sponsor->getName(),
                'type' => 'sponsor',
            ],
        ]);

        $response = $this->twig->render($response, 'admin/partials/_alert.html.twig', [
            'type'    => 'success',
            'message' => $sponsor->getName() . ' was added.',
        ]);

        return $response->withHeader('HX-Trigger', $trigger);
    }

    public function update(Request $request, Response $response, array $args = []): Response
    {
        $data = $request->getParsedBody();

        if (empty($data)) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => 'Unable to save sponsor. Please check your input.',
                ]);
            }
            return $response->withStatus(400);
        }

        $data = $this->parseArgs($data, [
            'sponsorId' => 0,
            'name' => null,
            'logoUrl' => null,
            'websiteUrl' => null,
        ]);

        try {
            $logoUploadUrl = $this->storeLogoUpload($request);
        } catch (\InvalidArgumentException $e) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => $e->getMessage(),
                ]);
            }
            return $response->withStatus(400);
        }
        if ($logoUploadUrl !== null) {
            $data['logoUrl'] = $logoUploadUrl;
        }

        $sponsor = $this->sponsorRepository->fetch(intval($data['sponsorId']));

        if (is_null($sponsor)) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => 'Sponsor not found.',
                ]);
            }
            return $response->withStatus(404);
        }

        $sponsor->setName($data['name'])
            ->setLogoUrl($data['logoUrl'])
            ->setWebsiteUrl($data['websiteUrl']);

        $this->sponsorRepository->update($sponsor);

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render($response, 'admin/sponsors/_saved.html.twig', [
                'sponsor' => $sponsor,
            ]);
        }

        return $response->withHeader('Location', '/admin/sponsors');
    }

    /**
     * @throws \InvalidArgumentException if an SVG logo can't be parsed.
     */
    private function storeLogoUpload(Request $request): ?string
    {
        $uploadedFiles = $request->getUploadedFiles();
        $logo = $uploadedFiles['logoImage'] ?? null;

        if (!$logo instanceof UploadedFileInterface || $logo->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $extension = pathinfo($logo->getClientFilename() ?? '', PATHINFO_EXTENSION);
        $mediaType = MediaTypeClassifier::classify($logo->getClientMediaType(), $extension);

        if ($logo->getError() !== UPLOAD_ERR_OK || $mediaType !== Media::TYPE_IMAGE) {
            return null;
        }

        return $this->imageUploadService->store($logo);
    }
}
