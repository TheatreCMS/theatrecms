<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit\Field;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;
use TheatreCMS\Field\FieldTypeRegistry;
use TheatreCMS\Field\Type\SelectFieldType;
use TheatreCMS\Field\Type\TextFieldType;

/**
 * @coversDefaultClass \TheatreCMS\Field\FieldTypeRegistry
 */
class FieldTypeRegistryTest extends TestCase
{
    public function testRegisteredInstanceIsReturnedAsIs(): void
    {
        $registry = new FieldTypeRegistry($this->createStub(ContainerInterface::class));
        $text = new TextFieldType();

        $registry->register('text', $text);

        $this->assertTrue($registry->has('text'));
        $this->assertSame($text, $registry->get('text'));
        $this->assertSame($text, $registry->require('text'));
    }

    public function testClassNameIsResolvedThroughTheContainerOnceOnFirstGet(): void
    {
        $text = new TextFieldType();
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->once())
            ->method('get')
            ->with(TextFieldType::class)
            ->willReturn($text);

        $registry = new FieldTypeRegistry($container);
        $registry->register('text', TextFieldType::class);

        $this->assertSame($text, $registry->get('text'));
        $this->assertSame($text, $registry->get('text'));
    }

    public function testRegisteringAClassNameDoesNotResolveIt(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->never())->method('get');

        $registry = new FieldTypeRegistry($container);
        $registry->register('text', TextFieldType::class);

        $this->assertTrue($registry->has('text'));
    }

    public function testClassTheContainerCannotBuildThrowsRuntimeExceptionFromGet(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willThrowException(
            new class ('cannot build') extends \Exception implements ContainerExceptionInterface {
            }
        );

        $registry = new FieldTypeRegistry($container);
        $registry->register('text', TextFieldType::class);

        try {
            $registry->get('text');
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertInstanceOf(ContainerExceptionInterface::class, $e->getPrevious());
        }
    }

    public function testUnknownTypeIsNullFromGetAndThrowsFromRequire(): void
    {
        $registry = new FieldTypeRegistry($this->createStub(ContainerInterface::class));

        $this->assertFalse($registry->has('text'));
        $this->assertNull($registry->get('text'));

        $this->expectException(InvalidArgumentException::class);
        $registry->require('text');
    }

    public function testRegisteringANameTwiceThrows(): void
    {
        $registry = new FieldTypeRegistry($this->createStub(ContainerInterface::class));
        $registry->register('text', new TextFieldType());

        $this->expectException(InvalidArgumentException::class);
        $registry->register('text', TextFieldType::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidNames(): array
    {
        return [
            'empty' => [''],
            'uppercase' => ['Text'],
            'hyphen' => ['rich-text'],
            'digit' => ['text2'],
            'space' => ['rich text'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function testInvalidNameThrows(string $name): void
    {
        $registry = new FieldTypeRegistry($this->createStub(ContainerInterface::class));

        $this->expectException(InvalidArgumentException::class);
        $registry->register($name, new TextFieldType());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonFieldTypeClasses(): array
    {
        return [
            'missing class' => ['TheatreCMS\\Field\\Type\\NoSuchFieldType'],
            'class not implementing FieldType' => [stdClass::class],
        ];
    }

    #[DataProvider('nonFieldTypeClasses')]
    public function testClassNameNotImplementingFieldTypeThrowsAtRegistration(string $class): void
    {
        $registry = new FieldTypeRegistry($this->createStub(ContainerInterface::class));

        $this->expectException(InvalidArgumentException::class);
        $registry->register('text', $class);
    }

    public function testAllResolvesEveryTypeKeyedByName(): void
    {
        $select = new SelectFieldType();
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnMap([[SelectFieldType::class, $select]]);

        $registry = new FieldTypeRegistry($container);
        $text = new TextFieldType();
        $registry->register('text', $text);
        $registry->register('select', SelectFieldType::class);

        $this->assertSame(['text' => $text, 'select' => $select], $registry->all());
    }

    public function testGetInstanceReturnsTheInstalledRegistry(): void
    {
        $registry = new FieldTypeRegistry($this->createStub(ContainerInterface::class));

        FieldTypeRegistry::setInstance($registry);

        $this->assertSame($registry, FieldTypeRegistry::getInstance());
    }
}
