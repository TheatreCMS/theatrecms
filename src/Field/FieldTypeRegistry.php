<?php

namespace TheatreCMS\Field;

use InvalidArgumentException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use TheatreCMS\Routing\NamingRules;

/**
 * The field types `register_field()` can use, by name (e.g. `text`, `select`).
 *
 * A type is registered as an instance or as a class name. A class name is resolved through the
 * container on its first `get()` and cached, so types nobody uses are never built.
 */
class FieldTypeRegistry
{
    /**
     * @var array<string, FieldType|class-string<FieldType>> name => instance, or class until first resolved
     */
    private array $fieldTypes = [];

    private static ?self $instance = null;

    public function __construct(private readonly ContainerInterface $container)
    {
    }

    public static function setInstance(self $registry): void
    {
        self::$instance = $registry;
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            throw new RuntimeException('The FieldTypeRegistry has not been initialized.');
        }

        return self::$instance;
    }

    /**
     * @param FieldType|string $type an instance, or the name of a class implementing FieldType
     * @throws InvalidArgumentException for an invalid or already registered name, or a class that
     *        doesn't implement FieldType
     */
    public function register(string $name, FieldType|string $type): void
    {
        NamingRules::assertTypeName($name, 'field type');

        if ($this->has($name)) {
            throw new InvalidArgumentException(sprintf('Field type "%s" is already registered.', $name));
        }

        if (is_string($type) && !is_a($type, FieldType::class, true)) {
            throw new InvalidArgumentException(sprintf(
                'Field type "%s": "%s" is not a class implementing %s.',
                $name,
                $type,
                FieldType::class
            ));
        }

        $this->fieldTypes[$name] = $type;
    }

    public function has(string $name): bool
    {
        return isset($this->fieldTypes[$name]);
    }

    /**
     * @throws RuntimeException when a type registered by class name can't be built by the container
     */
    public function get(string $name): ?FieldType
    {
        if (!$this->has($name)) {
            return null;
        }

        $type = $this->fieldTypes[$name];

        if (is_string($type)) {
            try {
                $type = $this->container->get($type);
            } catch (ContainerExceptionInterface $e) {
                throw new RuntimeException(
                    sprintf('Field type "%s" (%s) could not be built.', $name, $type),
                    0,
                    $e
                );
            }
            $this->fieldTypes[$name] = $type;
        }

        return $type;
    }

    /**
     * @throws InvalidArgumentException when no type is registered under this name
     * @throws RuntimeException when the type can't be built by the container
     */
    public function require(string $name): FieldType
    {
        $type = $this->get($name);

        if ($type === null) {
            throw new InvalidArgumentException(sprintf('Unknown field type "%s".', $name));
        }

        return $type;
    }

    /**
     * Every registered type, resolving any not yet built. Meant for listings (admin, tests);
     * look a single type up with `get()` or `require()`.
     *
     * @return array<string, FieldType>
     * @throws RuntimeException when a type can't be built by the container
     */
    public function all(): array
    {
        $types = [];

        foreach (array_keys($this->fieldTypes) as $name) {
            $types[$name] = $this->require($name);
        }

        return $types;
    }
}
