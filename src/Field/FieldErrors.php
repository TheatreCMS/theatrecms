<?php

namespace TheatreCMS\Field;

/**
 * The validation errors for a set of field values, keyed by dot path: `subtitle` for a field,
 * `credits.2.name` for a sub-field inside a repeater row.
 */
final class FieldErrors
{
    /** @var array<string, list<FieldError>> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $params
     */
    public function add(string $path, string $code, string $message, array $params = []): void
    {
        $this->errors[$path][] = new FieldError($code, $message, $params);
    }

    public function isEmpty(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return array<string, list<FieldError>>
     */
    public function all(): array
    {
        return $this->errors;
    }

    /**
     * @return list<FieldError>
     */
    public function forPath(string $path): array
    {
        return $this->errors[$path] ?? [];
    }
}
