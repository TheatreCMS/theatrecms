<?php

namespace TheatreCMS\DI;

use DI\Container;
use Doctrine\ORM\EntityManager;
use Intervention\Image\ImageManager;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Logger;
use Psr\Container\ContainerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\App;
use Slim\Csrf\Guard;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Views\Twig;
use Slim\Views\TwigMiddleware;
use Twig\Environment;
use TheatreCMS\Admin\AdminMenuRegistry;
use TheatreCMS\Field\FieldTypeRegistry;
use TheatreCMS\Auth\AuthorizationService;
use TheatreCMS\Console\ConsoleApplicationFactory;
use TheatreCMS\Auth\CapabilityRegistry;
use TheatreCMS\Controllers\EventController;
use TheatreCMS\Controllers\MediaController;
use TheatreCMS\Controllers\ImageUploadController;
use TheatreCMS\Controllers\LinkPreviewController;
use TheatreCMS\Controllers\MenuController;
use TheatreCMS\Controllers\PageController;
use TheatreCMS\Controllers\LoginController;
use TheatreCMS\Controllers\PersonController;
use TheatreCMS\Controllers\ProductionController;
use TheatreCMS\Controllers\ProfileController;
use TheatreCMS\Controllers\SeasonController;
use TheatreCMS\Controllers\SettingsController;
use TheatreCMS\Controllers\SponsorController;
use TheatreCMS\Controllers\ThemesController;
use TheatreCMS\Controllers\TermController;
use TheatreCMS\Controllers\UsersController;
use TheatreCMS\Controllers\VenueController;
use TheatreCMS\Controllers\WorksController;
use TheatreCMS\Menus\MenuItemResolver;
use TheatreCMS\Plugin\DirectoryPluginDiscovery;
use TheatreCMS\Plugin\PluginDiscovery;
use TheatreCMS\Migrations\MigrationLocator;
use TheatreCMS\Migrations\Migrator;
use TheatreCMS\Plugin\PluginManager;
use TheatreCMS\Scheduler\ProcessTaskRunner;
use TheatreCMS\Scheduler\ScheduledTaskRegistry;
use TheatreCMS\Scheduler\Scheduler;
use TheatreCMS\Scheduler\SystemClock;
use TheatreCMS\Scheduler\TaskLocker;
use TheatreCMS\Scheduler\TaskRunner;
use TheatreCMS\Settings\SiteSettings;
use TheatreCMS\Taxonomy\TaxonomyRegistry;
use TheatreCMS\Taxonomy\TermArchiveQuery;
use TheatreCMS\Repositories\ContentMetaRepository;
use TheatreCMS\Repositories\EventRepository;
use TheatreCMS\Repositories\MediaRepository;
use TheatreCMS\Repositories\MenuRepository;
use TheatreCMS\Repositories\PageRepository;
use TheatreCMS\Repositories\EntryRepository;
use TheatreCMS\Repositories\ScheduledTaskRunRepository;
use TheatreCMS\Repositories\SchemaMigrationRepository;
use TheatreCMS\Repositories\PersonRepository;
use TheatreCMS\Repositories\ProductionRepository;
use TheatreCMS\Repositories\SeasonRepository;
use TheatreCMS\Repositories\SponsorRepository;
use TheatreCMS\Repositories\TermRelationshipRepository;
use TheatreCMS\Repositories\TermRepository;
use TheatreCMS\Repositories\UserRepository;
use TheatreCMS\Repositories\VenueRepository;
use TheatreCMS\Repositories\WorkRepository;
use TheatreCMS\Services\ImageBackfillService;
use TheatreCMS\Services\ImageVariantGenerator;
use TheatreCMS\Services\MediaFilenameBackfillService;
use TheatreCMS\Services\MediaUploadService;
use TheatreCMS\Services\MediaVariantBackfillService;
use TheatreCMS\Services\LinkPreviewService;
use TheatreCMS\Services\RemoteImageFetcher;
use TheatreCMS\Services\MediaImporter;
use TheatreCMS\Services\MenuLinkTargetOptionsService;
use TheatreCMS\Services\ProductionFormOptionsService;
use TheatreCMS\Text\EditorJsHtmlConverter;
use TheatreCMS\Theme\AddressResolver;
use TheatreCMS\Theme\ContentResolver;
use TheatreCMS\ContentType\ContentRepositoryLocator;
use TheatreCMS\ContentType\ContentTypeRegistry;
use TheatreCMS\Routing\UrlPrefixRegistry;
use TheatreCMS\Theme\DateResolver;
use TheatreCMS\Theme\ExcerptResolver;
use TheatreCMS\Hooks\HookManager;
use TheatreCMS\Theme\ImageSizeRegistry;
use TheatreCMS\Theme\MenuLocationRegistry;
use TheatreCMS\Theme\FeaturedImageResolver;
use TheatreCMS\ContentType\PermalinkResolver;
use TheatreCMS\ContentType\QueriedObject;
use TheatreCMS\Theme\SeoDescriptionResolver;
use TheatreCMS\Theme\SeoTagBuilder;
use TheatreCMS\Theme\SlugResolver;
use TheatreCMS\Theme\SponsorsResolver;
use TheatreCMS\Theme\StartDateResolver;
use TheatreCMS\Theme\StructuredDataBuilder;
use TheatreCMS\Theme\TemplateResolver;
use TheatreCMS\Theme\ThemeManager;
use TheatreCMS\Theme\TitleResolver;
use TheatreCMS\Twig\AddressExtension;
use TheatreCMS\Twig\AdminMenuExtension;
use TheatreCMS\Twig\AssetExtension;
use TheatreCMS\Twig\CapabilityExtension;
use TheatreCMS\Twig\ConditionalTagsExtension;
use TheatreCMS\Twig\ContentExtension;
use TheatreCMS\Twig\DateExtension;
use TheatreCMS\Twig\EditorJsExtension;
use TheatreCMS\Twig\ExcerptExtension;
use TheatreCMS\Twig\FeaturedImageExtension;
use TheatreCMS\Twig\MediaTypeIconExtension;
use TheatreCMS\Twig\HooksExtension;
use TheatreCMS\Twig\MenuExtension;
use TheatreCMS\Twig\PermalinkExtension;
use TheatreCMS\Twig\SlugExtension;
use TheatreCMS\Twig\SponsorsExtension;
use TheatreCMS\Twig\StartDateExtension;
use TheatreCMS\Twig\TaxonomyExtension;
use TheatreCMS\Twig\TermsExtension;
use TheatreCMS\Twig\ThemeHeadExtension;
use TheatreCMS\Twig\TitleExtension;
use Delight\Auth\Auth;
use TheatreCMS\Theme\EndDateResolver;
use TheatreCMS\Twig\EndDateExtension;

/**
 * Centralizes the project's dependency-injection wiring.
 *
 * Replaces the previous inline registration in `app/bootstrap.php` with a single entry point
 * that configures shared services, discovers repositories, and wires controllers.
 */
class ServiceRegistrar
{
    public static function register(Container $container): void
    {
        self::registerSharedServices($container);
        self::registerRepositories($container);
        self::registerControllers($container);
    }

    /**
     * Registers the shared services that underpin the admin UI and theme configuration.
     *
     * @param Container $container
     */
    public static function registerSharedServices(Container $container): void
    {
        $container->set(SiteSettings::class, static function (): SiteSettings {
            return new SiteSettings(APP_ROOT . '/config.yaml');
        });

        $container->set(HookManager::class, static fn(): HookManager => new HookManager());

        // Goes to PHP's error log, alongside Slim's own error logging.
        $container->set(LoggerInterface::class, static function (): LoggerInterface {
            return new Logger('theatrecms', [new ErrorLogHandler()]);
        });

        $container->set(PluginDiscovery::class, static function (ContainerInterface $c): PluginDiscovery {
            $pluginsDir = $c->get('settings')['plugins']['dir'] ?? APP_ROOT . '/plugins';
            return new DirectoryPluginDiscovery($pluginsDir, $c->get(LoggerInterface::class));
        });
        $container->set(PluginManager::class, static function (ContainerInterface $c): PluginManager {
            return new PluginManager($c->get(PluginDiscovery::class), $c->get(LoggerInterface::class));
        });
        $container->set(AdminMenuRegistry::class, static fn(): AdminMenuRegistry => new AdminMenuRegistry());
        $container->set(
            FieldTypeRegistry::class,
            static fn(ContainerInterface $c): FieldTypeRegistry => new FieldTypeRegistry($c)
        );

        // Console (bin/theatrecms) and scheduler (schedule:run); see documentation/console.md.
        $container->set(ConsoleApplicationFactory::class, static function (ContainerInterface $c): ConsoleApplicationFactory {
            return new ConsoleApplicationFactory($c, $c->get(PluginManager::class), $c->get(LoggerInterface::class));
        });
        $container->set(ScheduledTaskRegistry::class, static fn(): ScheduledTaskRegistry => new ScheduledTaskRegistry());
        $container->set(MigrationLocator::class, static function (ContainerInterface $c): MigrationLocator {
            return new MigrationLocator(APP_ROOT . '/migrations', $c->get(PluginManager::class));
        });
        $container->set(Migrator::class, static function (ContainerInterface $c): Migrator {
            return new Migrator(
                $c->get(MigrationLocator::class),
                $c->get(SchemaMigrationRepository::class),
                $c->get(EntityManager::class)->getConnection(),
            );
        });
        $container->set(ClockInterface::class, static fn(): ClockInterface => new SystemClock());
        $container->set(TaskRunner::class, static fn(): TaskRunner => new ProcessTaskRunner(APP_ROOT . '/bin/theatrecms', APP_ROOT));
        $container->set(TaskLocker::class, static fn(): TaskLocker => new TaskLocker(APP_ROOT . '/var/locks'));
        $container->set(Scheduler::class, static function (ContainerInterface $c): Scheduler {
            return new Scheduler(
                $c->get(ScheduledTaskRegistry::class),
                $c->get(ScheduledTaskRunRepository::class),
                $c->get(TaskRunner::class),
                $c->get(TaskLocker::class),
                $c->get(ClockInterface::class),
                $c->get(LoggerInterface::class),
            );
        });

        $container->set(TitleResolver::class, static fn(): TitleResolver => new TitleResolver());

        $container->set(SlugResolver::class, static fn(): SlugResolver => new SlugResolver());

        $container->set(FeaturedImageResolver::class, static fn(): FeaturedImageResolver => new FeaturedImageResolver());

        $container->set(SponsorsResolver::class, static fn(): SponsorsResolver => new SponsorsResolver());

        // One shared set of URL prefix claims, so a content type and a taxonomy can't use the same prefix.
        $container->set(UrlPrefixRegistry::class, static fn(): UrlPrefixRegistry => new UrlPrefixRegistry());

        $container->set(ContentTypeRegistry::class, static function (ContainerInterface $c): ContentTypeRegistry {
            $settings = $c->get('settings');
            return new ContentTypeRegistry(
                $settings['content_types'] ?? [],
                $c->get(UrlPrefixRegistry::class)
            );
        });

        $container->set(PermalinkResolver::class, static function (ContainerInterface $c): PermalinkResolver {
            return new PermalinkResolver($c->get(ContentTypeRegistry::class), $c->get(TaxonomyRegistry::class));
        });

        $container->set(DateResolver::class, static fn(): DateResolver => new DateResolver());

        $container->set(StartDateResolver::class, static fn(): StartDateResolver => new StartDateResolver());

        $container->set(EndDateResolver::class, static fn(): EndDateResolver => new EndDateResolver());

        $container->set(QueriedObject::class, static fn(): QueriedObject => new QueriedObject());

        $container->set(SeoDescriptionResolver::class, static function (ContainerInterface $c): SeoDescriptionResolver {
            return new SeoDescriptionResolver(
                $c->get(EditorJsHtmlConverter::class),
                $c->get(ExcerptResolver::class)
            );
        });

        $container->set(SeoTagBuilder::class, static function (ContainerInterface $c): SeoTagBuilder {
            return new SeoTagBuilder(
                $c->get(SiteSettings::class),
                $c->get(TitleResolver::class),
                $c->get(PermalinkResolver::class),
                $c->get(SeoDescriptionResolver::class),
                $c->get(ContentTypeRegistry::class),
            );
        });

        $container->set(TemplateResolver::class, static function (ContainerInterface $c): TemplateResolver {
            return new TemplateResolver(
                $c->get(TitleResolver::class),
                $c->get(QueriedObject::class),
                $c->get(SeoTagBuilder::class),
            );
        });

        $container->set(EditorJsHtmlConverter::class, static function (ContainerInterface $c): EditorJsHtmlConverter {
            // Twig is fetched lazily: its own factory below depends on this converter.
            return new EditorJsHtmlConverter(
                $c->get(ThemeManager::class),
                static fn(): Environment => $c->get(Twig::class)->getEnvironment(),
            );
        });

        $container->set(ContentResolver::class, static function (ContainerInterface $c): ContentResolver {
            return new ContentResolver($c->get(EditorJsHtmlConverter::class));
        });

        $container->set(StructuredDataBuilder::class, static function (ContainerInterface $c): StructuredDataBuilder {
            return new StructuredDataBuilder($c->get(SiteSettings::class), $c->get(EditorJsHtmlConverter::class));
        });

        $container->set(ThemeHeadExtension::class, static function (ContainerInterface $c): ThemeHeadExtension {
            return new ThemeHeadExtension($c->get(StructuredDataBuilder::class));
        });

        $container->set(CapabilityRegistry::class, static fn(): CapabilityRegistry => new CapabilityRegistry());

        $container->set(AuthorizationService::class, static function (ContainerInterface $c): AuthorizationService {
            return new AuthorizationService($c->get(Auth::class), $c->get(CapabilityRegistry::class));
        });

        $container->set(MediaUploadService::class, static fn(): MediaUploadService => new MediaUploadService(APP_ROOT . '/www'));

        $container->set(ImageBackfillService::class, static function (ContainerInterface $c): ImageBackfillService {
            return new ImageBackfillService(
                $c->get(EntityManager::class)->getConnection(),
                $c->get(MediaRepository::class),
                $c->get(MediaUploadService::class),
            );
        });

        $container->set(ImageSizeRegistry::class, static fn(): ImageSizeRegistry => new ImageSizeRegistry());

        $container->set(ImageManager::class, static fn(): ImageManager => ImageManager::gd());

        $container->set(ImageVariantGenerator::class, static function (ContainerInterface $c): ImageVariantGenerator {
            return new ImageVariantGenerator(
                $c->get(ImageManager::class),
                $c->get(MediaUploadService::class),
                $c->get(EntityManager::class),
                $c->get(ImageSizeRegistry::class),
            );
        });

        $container->set(MediaImporter::class, static function (ContainerInterface $c): MediaImporter {
            return new MediaImporter(
                $c->get(MediaUploadService::class),
                $c->get(MediaRepository::class),
                $c->get(ImageVariantGenerator::class),
            );
        });

        $container->set(MediaVariantBackfillService::class, static function (
            ContainerInterface $c
        ): MediaVariantBackfillService {
            return new MediaVariantBackfillService(
                $c->get(EntityManager::class),
                $c->get(ImageVariantGenerator::class),
                $c->get(ImageSizeRegistry::class),
            );
        });

        $container->set(MediaFilenameBackfillService::class, static function (
            ContainerInterface $c
        ): MediaFilenameBackfillService {
            return new MediaFilenameBackfillService(
                $c->get(EntityManager::class),
                $c->get(MediaUploadService::class),
                $c->get(ImageVariantGenerator::class),
            );
        });

        $container->set(LinkPreviewService::class, static fn(): LinkPreviewService => new LinkPreviewService(new \GuzzleHttp\Client()));
        $container->set(
            RemoteImageFetcher::class,
            static fn(): RemoteImageFetcher => new RemoteImageFetcher(new \GuzzleHttp\Client())
        );

        $container->set(ProductionFormOptionsService::class, static function (
            ContainerInterface $c
        ): ProductionFormOptionsService {
            return new ProductionFormOptionsService(
                $c->get(SeasonRepository::class),
                $c->get(PersonRepository::class),
                $c->get(WorkRepository::class),
                $c->get(SponsorRepository::class),
                $c->get(VenueRepository::class),
                $c->get(EventRepository::class),
            );
        });

        $container->set(MenuLinkTargetOptionsService::class, static function (
            ContainerInterface $c
        ): MenuLinkTargetOptionsService {
            return new MenuLinkTargetOptionsService(
                $c->get(ContentRepositoryLocator::class),
                $c->get(TitleResolver::class),
            );
        });

        $container->set(MenuLocationRegistry::class, static fn(): MenuLocationRegistry => new MenuLocationRegistry());

        $container->set(TaxonomyRegistry::class, static function (ContainerInterface $c): TaxonomyRegistry {
            return new TaxonomyRegistry($c->get(ContentTypeRegistry::class), $c->get(UrlPrefixRegistry::class));
        });

        $container->set(MenuItemResolver::class, static function (ContainerInterface $c): MenuItemResolver {
            return new MenuItemResolver(
                $c->get(ContentRepositoryLocator::class),
                $c->get(ContentTypeRegistry::class),
                $c->get(PermalinkResolver::class),
                $c->get(TitleResolver::class),
            );
        });

        $container->set(ResponseFactoryInterface::class, static fn(): ResponseFactoryInterface => new ResponseFactory());

        $container->set(ThemeManager::class, static function (ContainerInterface $c): ThemeManager {
            $settings = $c->get('settings');
            $themesDir = $settings['themes']['dir'] ?? APP_ROOT . '/themes';
            $activeTheme = $settings['themes']['active'] ?? 'default';
            return new ThemeManager($themesDir, $activeTheme);
        });

        //initialize Twig and configure extensions
        $container->set(Twig::class, static function (ContainerInterface $c): Twig {
            $settings = $c->get('settings');
            $viewSettings = $settings['view'] ?? [];
            $templateDir = $viewSettings['template_path'] ?? APP_ROOT . '/templates';
            $cacheEnabled = $viewSettings['cache_enabled'] ?? false;
            $cache = $cacheEnabled ? ($viewSettings['cache'] ?? false) : false;

            $twig = Twig::create($templateDir, [
                'cache' => $cache,
                'debug' => $viewSettings['debug'] ?? false,
                'auto_reload' => $viewSettings['debug'] ?? false,
            ]);

            $themeManager = $c->get(ThemeManager::class);
            $themeManager->configureTwig($twig, $templateDir);
            $c->get(PluginManager::class)->configureTwig($twig);
            $twig->addExtension(new EditorJsExtension($c->get(EditorJsHtmlConverter::class)));
            $twig->addExtension(new MenuExtension($c->get(MenuRepository::class), $c->get(MenuItemResolver::class)));
            $twig->addExtension(new CapabilityExtension($c->get(AuthorizationService::class)));
            $twig->addExtension($c->get(ThemeHeadExtension::class));
            $twig->addExtension(new TitleExtension($c->get(TitleResolver::class)));
            $twig->addExtension(new SlugExtension($c->get(SlugResolver::class)));
            $twig->addExtension(new FeaturedImageExtension($c->get(FeaturedImageResolver::class)));
            $twig->addExtension(new MediaTypeIconExtension());
            $twig->addExtension(new SponsorsExtension($c->get(SponsorsResolver::class)));
            $twig->addExtension(new PermalinkExtension($c->get(PermalinkResolver::class)));
            $twig->addExtension(new AssetExtension(APP_ROOT . '/www'));
            $twig->addExtension(new DateExtension($c->get(DateResolver::class)));
            $twig->addExtension(new StartDateExtension($c->get(StartDateResolver::class)));
            $twig->addExtension(new EndDateExtension($c->get(EndDateResolver::class)));
            $twig->addExtension(new TermsExtension($c->get(TermRelationshipRepository::class)));
            $twig->addExtension(new TaxonomyExtension(
                $c->get(TaxonomyRegistry::class),
                $c->get(AuthorizationService::class),
                $c->get(TermRepository::class),
            ));
            $twig->addExtension(new ContentExtension($c->get(ContentResolver::class)));
            $twig->addExtension(new AddressExtension($c->get(AddressResolver::class)));
            $twig->addExtension(new ExcerptExtension($c->get(ExcerptResolver::class)));
            $twig->addExtension(new HooksExtension());
            $twig->addExtension(new ConditionalTagsExtension());
            $twig->addExtension(new AdminMenuExtension($c->get(AdminMenuRegistry::class)));
            $twig->getEnvironment()->addGlobal('theme', $themeManager->getMetadata());
            $twig->getEnvironment()->addGlobal('theme_color_palette', $themeManager->getColorPalette());

            $auth = $c->get(Auth::class);
            $twig->getEnvironment()->addGlobal('current_user', [
                'name' => $auth->getUsername() ?? $auth->getEmail(),
            ]);

            $siteSettings = $c->get(SiteSettings::class);
            foreach ($siteSettings->all() as $key => $value) {
                $twig->getEnvironment()->addGlobal($key, $value);
            }

            return $twig;
        });

        $container->set(TwigMiddleware::class, static function (): callable {
            return fn(App $app, string $containerKey = 'view') => TwigMiddleware::createFromContainer($app, $containerKey);
        });

        $container->set(Auth::class, static function (ContainerInterface $c): Auth {
            return new Auth($c->get(EntityManager::class)->getConnection()->getNativeConnection());
        });

        $container->set(Guard::class, static function (ContainerInterface $c): Guard {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }
            $responseFactory = $c->get(ResponseFactoryInterface::class);
            // $storage is taken by reference, so it can't be passed a literal; omitting it uses $_SESSION.
            return new Guard($responseFactory, persistentTokenMode: true);
        });
    }

    public static function registerRepositories(Container $container): void
    {
        foreach (self::discoverRepositoryClasses() as $repositoryClass) {
            $container->set($repositoryClass, static function (ContainerInterface $c) use ($repositoryClass) {
                return new $repositoryClass($c->get(EntityManager::class));
            });
        }

        $container->set(UserRepository::class, static function (ContainerInterface $c): UserRepository {
            $entityManager = $c->get(EntityManager::class);

            return new UserRepository($entityManager->getConnection(), $c->get(Auth::class));
        });

        $container->set(ProductionRepository::class, static function (ContainerInterface $c): ProductionRepository {
            return new ProductionRepository($c->get(EntityManager::class), $c->get(ContentMetaRepository::class));
        });

        $container->set(PersonRepository::class, static function (ContainerInterface $c): PersonRepository {
            return new PersonRepository($c->get(EntityManager::class), $c->get(ContentMetaRepository::class));
        });

        // Unbound: callers scope it with forType() (route handlers get one per type).
        $container->set(EntryRepository::class, static function (ContainerInterface $c): EntryRepository {
            return new EntryRepository($c->get(EntityManager::class), $c->get(ContentMetaRepository::class));
        });

        $container->set(SeasonRepository::class, static function (ContainerInterface $c): SeasonRepository {
            return new SeasonRepository($c->get(EntityManager::class), $c->get(ContentMetaRepository::class));
        });

        $container->set(VenueRepository::class, static function (ContainerInterface $c): VenueRepository {
            return new VenueRepository($c->get(EntityManager::class), $c->get(ContentMetaRepository::class));
        });

        $container->set(PageRepository::class, static function (ContainerInterface $c): PageRepository {
            return new PageRepository($c->get(EntityManager::class), $c->get(ContentMetaRepository::class));
        });

        $container->set(TermRepository::class, static function (ContainerInterface $c): TermRepository {
            return new TermRepository($c->get(EntityManager::class), $c->get(TaxonomyRegistry::class));
        });

        $container->set(
            TermRelationshipRepository::class,
            static function (ContainerInterface $c): TermRelationshipRepository {
                return new TermRelationshipRepository(
                    $c->get(EntityManager::class),
                    $c->get(TaxonomyRegistry::class),
                );
            }
        );

        $container->set(TermArchiveQuery::class, static function (ContainerInterface $c): TermArchiveQuery {
            return new TermArchiveQuery(
                $c->get(TermRelationshipRepository::class),
                $c->get(ContentRepositoryLocator::class),
            );
        });

        $container->set(ContentRepositoryLocator::class, static function (
            ContainerInterface $c
        ): ContentRepositoryLocator {
            // Entry types (posts and plugin types) resolve through EntryRepository; only the
            // model-backed core types need mapping here.
            return new ContentRepositoryLocator(
                $c->get(ContentTypeRegistry::class),
                $c->get(EntryRepository::class),
                [
                    'season'     => $c->get(SeasonRepository::class),
                    'production' => $c->get(ProductionRepository::class),
                    'person'     => $c->get(PersonRepository::class),
                    'work'       => $c->get(WorkRepository::class),
                    'venue'      => $c->get(VenueRepository::class),
                    'event'      => $c->get(EventRepository::class),
                    'page'       => $c->get(PageRepository::class),
                    // Not public by default (the locator skips it), but a site can make it public.
                    'sponsor'    => $c->get(SponsorRepository::class),
                ],
            );
        });
    }

    /**
     * Registers controller factories in one place so the bootstrap file stays thin.
     *
     * @param Container $container
     */
    public static function registerControllers(Container $container): void
    {
        foreach (self::controllerFactories() as $controller => $factory) {
            $container->set($controller, $factory);
        }
    }

    /**
     * Maps controller classes to their factory closures.
     */
    private static function controllerFactories(): array
    {
        return [
            LoginController::class => static function (ContainerInterface $c): LoginController {
                return new LoginController(
                    $c->get(UserRepository::class),
                    $c->get(Twig::class),
                    $c->get(Auth::class),
                );
            },
            UsersController::class => static function (ContainerInterface $c): UsersController {
                return new UsersController(
                    $c->get(UserRepository::class),
                    $c->get(Twig::class),
                    $c->get(Auth::class),
                );
            },
            ProfileController::class => static function (ContainerInterface $c): ProfileController {
                return new ProfileController(
                    $c->get(UserRepository::class),
                    $c->get(Twig::class),
                    $c->get(Auth::class),
                );
            },
            ProductionController::class => static function (ContainerInterface $c): ProductionController {
                return new ProductionController(
                    $c->get(ProductionRepository::class),
                    $c->get(EntityManager::class),
                    $c->get(Twig::class),
                    $c->get(ProductionFormOptionsService::class),
                    $c->get(ContentMetaRepository::class),
                    $c->get(TemplateResolver::class),
                );
            },
            SeasonController::class => static function (ContainerInterface $c): SeasonController {
                return new SeasonController(
                    $c->get(SeasonRepository::class),
                    $c->get(EntityManager::class),
                    $c->get(Twig::class),
                    $c->get(SponsorRepository::class),
                    $c->get(ContentMetaRepository::class),
                    $c->get(TemplateResolver::class),
                    $c->get(ProductionRepository::class),
                    $c->get(EventRepository::class),
                );
            },
            EventController::class => static function (ContainerInterface $c): EventController {
                return new EventController(
                    $c->get(EventRepository::class),
                    $c->get(EntityManager::class),
                    $c->get(Twig::class),
                    $c->get(ProductionRepository::class),
                    $c->get(VenueRepository::class),
                    $c->get(TemplateResolver::class),
                );
            },
            PageController::class => static function (ContainerInterface $c): PageController {
                return new PageController(
                    $c->get(PageRepository::class),
                    $c->get(EntityManager::class),
                    $c->get(Twig::class),
                    $c->get(TemplateResolver::class),
                    $c->get(ContentMetaRepository::class),
                );
            },
            MenuController::class => static function (ContainerInterface $c): MenuController {
                return new MenuController(
                    $c->get(MenuRepository::class),
                    $c->get(EntityManager::class),
                    $c->get(Twig::class),
                    $c->get(MenuLocationRegistry::class),
                    $c->get(MenuItemResolver::class),
                    $c->get(MenuLinkTargetOptionsService::class),
                );
            },
            VenueController::class => static function (ContainerInterface $c): VenueController {
                return new VenueController(
                    $c->get(VenueRepository::class),
                    $c->get(EntityManager::class),
                    $c->get(Twig::class),
                    $c->get(ContentMetaRepository::class),
                    $c->get(TemplateResolver::class),
                );
            },
            PersonController::class => static function (ContainerInterface $c): PersonController {
                return new PersonController(
                    $c->get(PersonRepository::class),
                    $c->get(Twig::class),
                    $c->get(EntityManager::class),
                    $c->get(ContentMetaRepository::class),
                    $c->get(TemplateResolver::class),
                );
            },
            SponsorController::class => static function (ContainerInterface $c): SponsorController {
                return new SponsorController(
                    $c->get(SponsorRepository::class),
                    $c->get(Twig::class),
                    $c->get(MediaUploadService::class),
                    $c->get(TemplateResolver::class),
                );
            },
            TermController::class => static function (ContainerInterface $c): TermController {
                return new TermController(
                    $c->get(TermRepository::class),
                    $c->get(Twig::class),
                    $c->get(TermRelationshipRepository::class),
                    $c->get(TaxonomyRegistry::class),
                    $c->get(AuthorizationService::class),
                    $c->get(TemplateResolver::class),
                    $c->get(TermArchiveQuery::class),
                );
            },
            WorksController::class => static function (ContainerInterface $c): WorksController {
                return new WorksController(
                    $c->get(WorkRepository::class),
                    $c->get(Twig::class),
                    $c->get(PersonRepository::class),
                    $c->get(TermRelationshipRepository::class),
                    $c->get(TemplateResolver::class),
                );
            },
            ImageUploadController::class => static function (ContainerInterface $c): ImageUploadController {
                return new ImageUploadController(
                    $c->get(MediaImporter::class),
                    $c->get(RemoteImageFetcher::class)
                );
            },
            MediaController::class => static function (ContainerInterface $c): MediaController {
                return new MediaController(
                    $c->get(MediaRepository::class),
                    $c->get(Twig::class),
                    $c->get(MediaUploadService::class),
                    $c->get(ImageVariantGenerator::class),
                    $c->get(MediaImporter::class),
                );
            },
            LinkPreviewController::class => static function (ContainerInterface $c): LinkPreviewController {
                return new LinkPreviewController($c->get(LinkPreviewService::class));
            },
            SettingsController::class => static function (ContainerInterface $c): SettingsController {
                return new SettingsController(
                    $c->get(SiteSettings::class),
                    $c->get(Twig::class),
                );
            },
            ThemesController::class => static function (ContainerInterface $c): ThemesController {
                return new ThemesController(
                    $c->get(ThemeManager::class),
                    $c->get(SiteSettings::class),
                    $c->get(Twig::class),
                );
            },
        ];
    }

    /**
     * Finds repository classes by scanning the Repositories directory.
     */
    private static function discoverRepositoryClasses(): array
    {
        $directory = APP_ROOT . '/src/Repositories';
        if (!is_dir($directory)) {
            return [];
        }

        $files = glob($directory . '/*Repository.php') ?: [];
        $classes = [];

        foreach ($files as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            if (
                in_array($name, [
                'BaseRepository',
                'UserRepository',
                'ProductionRepository',
                'PersonRepository',
                'EntryRepository',
                'SeasonRepository',
                'VenueRepository',
                'TermRepository',
                'TermRelationshipRepository',
                ], true)
            ) {
                continue;
            }

            $class = sprintf('TheatreCMS\\Repositories\\%s', $name);
            if (!class_exists($class)) {
                continue;
            }

            $classes[] = $class;
        }

        sort($classes);

        return array_unique($classes);
    }
}
