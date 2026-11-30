<?php

namespace TheatreCMS\Controllers;

use TheatreCMS\Models\Production;
use TheatreCMS\Models\Season;
use TheatreCMS\Models\Sponsor;
use TheatreCMS\Models\Sponsorship;
use TheatreCMS\Repositories\ContentMetaRepository;
use TheatreCMS\Repositories\EventRepository;
use TheatreCMS\Repositories\ProductionRepository;
use TheatreCMS\Repositories\SeasonRepository;
use TheatreCMS\Repositories\SponsorRepository;
use TheatreCMS\Traits\HandlesContentImages;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;
use TheatreCMS\Theme\TemplateResolver;
use TheatreCMS\Traits\RendersProductionPage;
use TheatreCMS\Traits\RendersPublicContent;

/**
 * Class SeasonController
 * @package TheatreCMS\Controllers
 *
 * @extends BaseController<SeasonRepository>
 */
class SeasonController extends BaseController implements PublicContentController, HasAdditionalAdminRoutes
{
    use RendersPublicContent;
    use RendersProductionPage;
    use HandlesContentImages;

    private SponsorRepository $sponsorRepo;

    public static function additionalAdminRoutes(): array
    {
        return [
            ['get', '/{id}', 'show'],
        ];
    }

    public function __construct(
        SeasonRepository $repository,
        EntityManagerInterface $em,
        Twig $twig,
        SponsorRepository $sponsorRepo,
        private readonly ContentMetaRepository $contentMeta,
        private readonly TemplateResolver $templateResolver,
        private readonly ProductionRepository $productions,
        private readonly EventRepository $events,
    ) {
        parent::__construct($repository, $twig, $em);
        $this->sponsorRepo = $sponsorRepo;
    }

    protected function templateResolver(): TemplateResolver
    {
        return $this->templateResolver;
    }

    protected function eventRepository(): EventRepository
    {
        return $this->events;
    }

    /**
     * A production's page nested under its season, at `/{seasonPrefix}/{slug}/{productionSlug}`.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function additionalPublicRoutes(): array
    {
        return [
            ['get', '/{slug}/{productionSlug}', 'production'],
        ];
    }

    /**
     * The nested production page: 404 unless the production belongs to the season in the URL.
     */
    public function production(Request $request, Response $response, array $args = []): Response
    {
        $season = $this->repository->fetchPublicBySlug((string) ($args['slug'] ?? ''));
        $production = $season instanceof Season
            ? $this->productions->fetchPublicBySeasonAndSlug($season, (string) ($args['productionSlug'] ?? ''))
            : null;

        if (!$production instanceof Production) {
            $response->getBody()->write('Production not found in this season');

            return $response->withStatus(404);
        }

        return $this->renderProductionPage($request, $response, $args, $production);
    }

    protected function contentType(): string
    {
        return 'season';
    }

    public function index(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render(
            $response,
            'admin/seasons/index.html.twig',
            $this->buildPaginatedViewData($request, $this->repository(), 'seasons', '/admin/seasons')
        );
    }

    public function create(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render($response, 'admin/seasons/create.html.twig', [
            'sponsors' => $this->sponsorRepo->fetchAll(),
        ]);
    }

    public function edit(Request $request, Response $response, array $args = []): Response
    {
        /** @var Season $season */
        $season = $this->repository()->fetch($args['id']);

        return $this->twig->render($response, 'admin/seasons/edit.html.twig', [
            'supportsHeroImage' => $this->supportsHeroImage($request),
            'season'   => $season,
            'sponsors' => $this->sponsorRepo->fetchAll(),
            'heroImageId' => $this->contentMeta->get($this->contentType(), $season->getId(), self::HERO_IMAGE_META_KEY),
        ]);
    }

    public function show(Request $request, Response $response, array $args = []): Response
    {
        return $this->twig->render($response, 'seasons/show.html.twig', [
            'season' => $this->repository()->fetch($args['id']),
        ]);
    }

    public function destroy(Request $request, Response $response, array $args = []): Response
    {
        $season = $this->repository()->fetch($args['id']);
        try {
            if ($season) {
                $this->repository()->delete($season);
            }
        } catch (\Exception $e) {
            trigger_error("Unable to delete season: {$e->getMessage()}");
        }

        $data = $this->buildPaginatedViewData($request, $this->repository(), 'seasons', '/admin/seasons');

        if ($request->getHeaderLine('HX-Request')) {
            return $this->twig->render($response, 'admin/seasons/_list.html.twig', $data);
        }

        return $this->buildListRedirect($response, $request, '/admin/seasons');
    }

    public function store(Request $request, Response $response, array $args = []): Response
    {
        $data = $request->getParsedBody();

        if (empty($data)) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => 'Unable to create season. Please check your input.',
                ]);
            }
            return $response->withStatus(400);
        }

        $heroError = $this->invalidHeroImageResponse($request, $response, $data['heroImageId'] ?? null);
        if ($heroError !== null) {
            return $heroError;
        }

        $season = $this->repository->create($data);
        $this->applyFeaturedImage($season, $data['featuredImageId'] ?? null);
        $this->applyHeroImageIfSupported($request, $season->getId(), $data['heroImageId'] ?? null);
        $this->applyHeroTextIfSupported($request, $season->getId(), $data['heroText'] ?? null);
        $this->syncSponsorships($season, $data['sponsorshipSponsorIds'] ?? []);
        $this->entityManager->flush();

        $editUrl = '/admin/seasons/edit/' . $season->getId();

        if ($request->getHeaderLine('HX-Request')) {
            return $response->withHeader('HX-Redirect', $editUrl);
        }

        return $response->withHeader('Location', $editUrl);
    }

    public function update(Request $request, Response $response, array $args = []): Response
    {
        $data = $request->getParsedBody();

        $data = array_merge([
            'label' => null,
            'startDate' => null,
            'endDate' => null,
            'overview' => null,
            'featuredImageId' => null,
            'heroImageId' => null,
            'heroText'    => null,
            'sponsorshipSponsorIds' => [],
        ], $data);

        $seasonId = $data['seasonId'] ?? null;

        if (!$seasonId) {
            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/partials/_alert.html.twig', [
                    'type'    => 'error',
                    'message' => 'Unable to save season. Please check your input.',
                ]);
            }
            return $response->withStatus(400);
        }

        $heroError = $this->invalidHeroImageResponse($request, $response, $data['heroImageId']);
        if ($heroError !== null) {
            return $heroError;
        }

        try {
            $start = new \DateTime($data['startDate']);
            $end   = new \DateTime($data['endDate']);

            /** @var Season $item */
            $item = $this->repository()->fetch($seasonId);
            $item->setLabel($data['label']);
            $item->setStartDate($start);
            $item->setEndDate($end);
            $item->setOverview($data['overview']);
            $this->applyFeaturedImage($item, $data['featuredImageId']);
            $this->applyHeroImageIfSupported($request, $item->getId(), $data['heroImageId']);
            $this->applyHeroTextIfSupported($request, $item->getId(), $data['heroText']);
            $this->syncSponsorships($item, $data['sponsorshipSponsorIds']);
            $this->repository()->update($item);

            if ($request->getHeaderLine('HX-Request')) {
                return $this->twig->render($response, 'admin/seasons/_saved.html.twig', [
                    'season' => $item,
                ]);
            }

            return $response->withHeader('Location', '/admin/seasons');
        } catch (\InvalidArgumentException $e) {
            return $response->withStatus(403)->withHeader('Location', '/admin/seasons/edit/' . $seasonId);
        }
    }

    private function syncSponsorships(Season $season, array|string $sponsorIds): void
    {
        $ids = [];

        if (is_string($sponsorIds)) {
            $ids = array_filter(array_map('trim', explode(',', $sponsorIds)), fn($value) => $value !== '');
        } elseif (is_array($sponsorIds)) {
            $ids = $sponsorIds;
        }

        $ids = array_filter($ids, fn($value) => $value !== '');
        $ids = array_map(static fn($value) => (int)$value, $ids);
        $ids = array_values(array_unique($ids));

        $existing = [];
        foreach ($season->getSponsorships() as $sponsorship) {
            $existing[$sponsorship->getSponsor()->getId()] = $sponsorship;
        }

        foreach ($existing as $sponsorId => $sponsorship) {
            if (!in_array($sponsorId, $ids, true)) {
                $season->getSponsorships()->removeElement($sponsorship);
                $this->entityManager->remove($sponsorship);
                unset($existing[$sponsorId]);
            }
        }

        $sponsorRepository = $this->entityManager->getRepository(Sponsor::class);
        foreach ($ids as $sponsorId) {
            if (isset($existing[$sponsorId])) {
                continue;
            }

            $sponsor = $sponsorRepository->find($sponsorId);
            if (!$sponsor) {
                continue;
            }

            $newSponsorship = new Sponsorship($sponsor);
            $newSponsorship->setSeason($season);
            $season->addSponsorship($newSponsorship);
            $this->entityManager->persist($newSponsorship);
        }
    }
}
