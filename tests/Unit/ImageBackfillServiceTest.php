<?php

namespace TheatreCMS\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use TheatreCMS\Models\Media;
use TheatreCMS\Models\MediaVariant;
use TheatreCMS\Models\Season;
use TheatreCMS\Repositories\MediaRepository;
use TheatreCMS\Services\ImageBackfillService;
use TheatreCMS\Services\MediaUploadService;

/**
 * @coversDefaultClass \TheatreCMS\Services\ImageBackfillService
 *
 * Simulates the real rollout scenario: the `featured_image_url` column still
 * physically exists on productions/seasons (added back manually here,
 * since current entity mapping no longer declares it) while the app has
 * already moved to `featured_image_id`. See migrations/20260903_*.sql and
 * documentation/DEPLOYMENT.md for the actual rollout ordering this mirrors.
 */
class ImageBackfillServiceTest extends TestCase
{
    private EntityManager $em;
    private MediaRepository $mediaRepository;
    private ImageBackfillService $backfillService;
    private string $publicRoot;
    private string $uploadsDir;

    protected function setUp(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers())) {
            $this->markTestSkipped('PDO SQLite driver is not available; skipping integration test.');
        }

        $paths = [__DIR__ . '/../../src/Models'];
        $config = ORMSetup::createAttributeMetadataConfiguration($paths, true);
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->em = new EntityManager($connection, $config);

        $schemaTool = new SchemaTool($this->em);
        $schemaTool->createSchema($this->em->getMetadataFactory()->getAllMetadata());

        // Simulate the post-migration, pre-drop rollout window: the legacy
        // column still exists on disk even though it's no longer mapped.
        foreach (['productions', 'seasons'] as $table) {
            $this->em->getConnection()->executeStatement(
                "ALTER TABLE {$table} ADD COLUMN featured_image_url VARCHAR(255) DEFAULT NULL"
            );
        }

        $this->mediaRepository = new MediaRepository($this->em);

        $this->publicRoot = __DIR__ . '/.theatrecms-backfill-test-' . uniqid();
        $this->uploadsDir = $this->publicRoot . '/uploads';
        mkdir($this->uploadsDir, 0755, true);

        $this->backfillService = new ImageBackfillService(
            $this->em->getConnection(),
            $this->mediaRepository,
            new MediaUploadService($this->publicRoot)
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->uploadsDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->uploadsDir)) {
            rmdir($this->uploadsDir);
        }
        if (is_dir($this->publicRoot)) {
            rmdir($this->publicRoot);
        }
    }

    public function testScanUploadsCreatesAnImageRowPerFile(): void
    {
        file_put_contents($this->uploadsDir . '/photo1.jpg', 'fake-bytes');
        file_put_contents($this->uploadsDir . '/photo2.png', 'fake-bytes');

        $created = $this->backfillService->scanUploads();

        $this->assertSame(2, $created);
        $this->assertNotNull($this->mediaRepository->findByUrl('/uploads/photo1.jpg'));
        $this->assertNotNull($this->mediaRepository->findByUrl('/uploads/photo2.png'));
    }

    public function testScanUploadsRecordsImageDimensions(): void
    {
        file_put_contents(
            $this->uploadsDir . '/logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40"/>'
        );

        $this->backfillService->scanUploads();

        $media = $this->mediaRepository->findByUrl('/uploads/logo.svg');
        $this->assertNotNull($media);
        $this->assertSame(120, $media->getWidth());
        $this->assertSame(40, $media->getHeight());
    }

    public function testScanUploadsRegistersAnEmptySvgWithoutDimensions(): void
    {
        touch($this->uploadsDir . '/empty.svg');
        file_put_contents($this->uploadsDir . '/photo.jpg', 'fake-bytes');

        $this->assertSame(2, $this->backfillService->scanUploads());

        $media = $this->mediaRepository->findByUrl('/uploads/empty.svg');
        $this->assertNotNull($media);
        $this->assertNull($media->getWidth());
    }

    public function testScanUploadsIsIdempotent(): void
    {
        file_put_contents($this->uploadsDir . '/photo1.jpg', 'fake-bytes');

        $this->assertSame(1, $this->backfillService->scanUploads());
        $this->assertSame(0, $this->backfillService->scanUploads());
    }

    public function testScanUploadsDryRunCreatesNothing(): void
    {
        file_put_contents($this->uploadsDir . '/photo1.jpg', 'fake-bytes');

        $created = $this->backfillService->scanUploads(true);

        $this->assertSame(1, $created);
        $this->assertNull($this->mediaRepository->findByUrl('/uploads/photo1.jpg'));
    }

    public function testScanUploadsExcludesFilesRepresentedByMediaVariants(): void
    {
        file_put_contents($this->uploadsDir . '/photo.jpg', 'source');
        file_put_contents($this->uploadsDir . '/photo-thumbnail.jpg', 'variant');

        $media = $this->mediaRepository->create([
            'url' => '/uploads/photo.jpg',
            'filename' => 'photo.jpg',
            'mediaType' => Media::TYPE_IMAGE,
        ]);
        $variant = new MediaVariant(
            $media,
            'thumbnail',
            '/uploads/photo-thumbnail.jpg',
            150,
            150
        );
        $media->addVariant($variant);
        $this->em->persist($variant);
        $this->em->flush();

        $this->assertSame(0, $this->backfillService->scanUploads(true));
        $this->assertSame(0, $this->backfillService->scanUploads());
        $this->assertSame(0, $this->backfillService->scanUploads());
        $this->assertNull($this->mediaRepository->findByUrl('/uploads/photo-thumbnail.jpg'));
    }

    public function testRepointAllMatchesLegacyUrlToImageAndSetsForeignKey(): void
    {
        $season = (new Season('2026', '2026 Season'))
            ->setStartDate(new \DateTime('2026-09-01'))
            ->setEndDate(new \DateTime('2027-06-30'));
        $this->em->persist($season);
        $this->em->flush();

        $this->em->getConnection()->update(
            'seasons',
            ['featured_image_url' => '/uploads/legacy.jpg'],
            ['id' => $season->getId()]
        );

        $this->mediaRepository->create([
            'url' => '/uploads/legacy.jpg',
            'filename' => 'legacy.jpg',
            'mediaType' => Media::TYPE_IMAGE,
        ]);

        $counts = $this->backfillService->repointAll();

        $this->assertSame(1, $counts['seasons']);

        $row = $this->em->getConnection()->fetchAssociative(
            'SELECT featured_image_id FROM seasons WHERE id = ?',
            [$season->getId()]
        );
        $media = $this->mediaRepository->findByUrl('/uploads/legacy.jpg');

        $this->assertSame($media->getId(), (int) $row['featured_image_id']);
    }

    public function testRepointAllSkipsRowsAlreadyRepointed(): void
    {
        $season = (new Season('2026', '2026 Season'))
            ->setStartDate(new \DateTime('2026-09-01'))
            ->setEndDate(new \DateTime('2027-06-30'));
        $this->em->persist($season);
        $this->em->flush();

        $media = $this->mediaRepository->create([
            'url' => '/uploads/legacy.jpg',
            'filename' => 'legacy.jpg',
            'mediaType' => Media::TYPE_IMAGE,
        ]);
        $this->em->getConnection()->update('seasons', [
            'featured_image_url' => '/uploads/legacy.jpg',
            'featured_image_id' => $media->getId(),
        ], ['id' => $season->getId()]);

        $counts = $this->backfillService->repointAll();

        $this->assertSame(0, $counts['seasons']);
    }

    public function testRepointAllSkipsTablesWithoutTheLegacyColumn(): void
    {
        // The current schema: the migration dropped the column from seasons and
        // the baseline never created it.
        $this->em->getConnection()->executeStatement('ALTER TABLE seasons DROP COLUMN featured_image_url');

        $counts = $this->backfillService->repointAll();

        $this->assertSame(['productions' => 0], $counts);
    }
}
