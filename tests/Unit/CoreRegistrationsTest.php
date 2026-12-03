<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit;

use DI\Container;
use Delight\Auth\Role;
use PHPUnit\Framework\TestCase;
use TheatreCMS\Auth\CapabilityRegistry;
use TheatreCMS\ContentType\ContentTypeRegistry;
use TheatreCMS\Field\FieldTypeRegistry;
use TheatreCMS\Field\Type\SelectFieldType;
use TheatreCMS\Field\Type\TextareaFieldType;
use TheatreCMS\Field\Type\TextFieldType;
use TheatreCMS\Routing\UrlPrefixRegistry;
use TheatreCMS\Taxonomy\TaxonomyRegistry;

/**
 * Core's own content types and taxonomies, registered at bootstrap from app/core-*.php.
 */
class CoreRegistrationsTest extends TestCase
{
    private const APP_DIR = __DIR__ . '/../../app';

    public static function setUpBeforeClass(): void
    {
        require_once self::APP_DIR . '/content-types.php';
        require_once self::APP_DIR . '/taxonomies.php';
        require_once self::APP_DIR . '/field-types.php';
    }

    public function testCoreContentTypesFileRegistersTheBuiltIns(): void
    {
        $registry = $this->registerCoreContentTypes();

        foreach (['page', 'season', 'production', 'person', 'work', 'venue', 'event', 'sponsor', 'post'] as $type) {
            $this->assertTrue($registry->has($type), "Core content type '{$type}' is not registered.");
        }
        $this->assertSame('people', $registry->prefix('person'));
        $this->assertSame('People', $registry->label('person'));
        $this->assertSame('Person', $registry->require('person')->singularLabel);
    }

    public function testPagesAreServedAtTheRootAndNest(): void
    {
        $page = $this->registerCoreContentTypes()->require('page');

        $this->assertSame('', $page->urlPrefix);
        $this->assertFalse($page->hasArchive);
        $this->assertTrue($page->hierarchical);
    }

    public function testSponsorsAreNotPublicButEventsHaveAnArchive(): void
    {
        $registry = $this->registerCoreContentTypes();

        $this->assertFalse($registry->require('sponsor')->public);
        $this->assertTrue($registry->require('event')->public);
        $this->assertTrue($registry->require('event')->hasArchive);
    }

    public function testConfigOverrideAppliesToACoreContentType(): void
    {
        $registry = $this->registerCoreContentTypes(['season' => ['urlPrefix' => 'shows']]);

        $this->assertSame('shows', $registry->prefix('season'));
    }

    public function testCoreTaxonomiesFileRegistersGenreAndPostCategory(): void
    {
        $registry = new TaxonomyRegistry($this->registerCoreContentTypes());
        TaxonomyRegistry::setInstance($registry);

        require self::APP_DIR . '/core-taxonomies.php';

        $this->assertSame(['genre', 'post_category'], array_keys($registry->all()));
        $this->assertSame('category', $registry->require('post_category')->urlPrefix);
    }

    public function testCoreContentTypesAndTaxonomiesCanShareOneSetOfPrefixes(): void
    {
        $urlPrefixes = new UrlPrefixRegistry();
        $contentTypes = $this->registerCoreContentTypes([], $urlPrefixes);
        TaxonomyRegistry::setInstance(new TaxonomyRegistry($contentTypes, $urlPrefixes));

        require self::APP_DIR . '/core-taxonomies.php';

        $this->assertTrue(TaxonomyRegistry::getInstance()->has('genre'));
    }

    public function testAdminHoldsEveryCoreContentTypeAndTaxonomyCapability(): void
    {
        $capabilities = new CapabilityRegistry();
        CapabilityRegistry::setInstance($capabilities);
        require self::APP_DIR . '/capabilities.php';

        $contentTypes = $this->registerCoreContentTypes();
        $taxonomies = new TaxonomyRegistry($contentTypes);
        TaxonomyRegistry::setInstance($taxonomies);
        require self::APP_DIR . '/core-taxonomies.php';

        $required = array_merge(
            array_map(static fn($type) => $type->capability, $contentTypes->all()),
            array_map(static fn($taxonomy) => $taxonomy->capability, $taxonomies->all()),
        );

        $this->assertSame([], array_values(array_diff($required, $capabilities->capabilitiesFor(Role::ADMIN))));
    }

    public function testCoreFieldTypesFileRegistersTheBuiltIns(): void
    {
        $registry = $this->registerCoreFieldTypes();

        $this->assertInstanceOf(TextFieldType::class, $registry->require('text'));
        $this->assertInstanceOf(TextareaFieldType::class, $registry->require('textarea'));
        $this->assertInstanceOf(SelectFieldType::class, $registry->require('select'));
    }

    private function registerCoreFieldTypes(): FieldTypeRegistry
    {
        $registry = new FieldTypeRegistry(new Container());
        FieldTypeRegistry::setInstance($registry);

        require self::APP_DIR . '/core-field-types.php';

        return $registry;
    }

    /**
     * @param array<string, array<string, mixed>> $overrides
     */
    private function registerCoreContentTypes(
        array $overrides = [],
        ?UrlPrefixRegistry $urlPrefixes = null
    ): ContentTypeRegistry {
        $registry = new ContentTypeRegistry($overrides, $urlPrefixes);
        ContentTypeRegistry::setInstance($registry);

        require self::APP_DIR . '/core-content-types.php';

        return $registry;
    }
}
