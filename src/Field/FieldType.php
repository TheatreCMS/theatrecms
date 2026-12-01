<?php

namespace TheatreCMS\Field;

use InvalidArgumentException;

/**
 * A kind of field value (text, select, media, …): how input becomes a PHP value, how that value
 * is checked, and how it is stored as the string in `content_meta.meta_value`.
 *
 * One instance serves every field of its type; a field's own settings (its options, its targets)
 * arrive in the `FieldDefinition` passed to each method.
 */
interface FieldType
{
    /**
     * The type-specific args this type accepts beyond the common ones, e.g. `['options', 'multiple']`.
     *
     * @return list<string>
     */
    public function allowedArgs(): array;

    /**
     * Checks the field's type-specific args at registration.
     *
     * @throws InvalidArgumentException when the args are unusable, e.g. a select with no options
     */
    public function assertArgs(FieldDefinition $field): void;

    /**
     * Turns form input or a PHP value into the canonical PHP value, or null when it is empty.
     * Never throws: input it can't make sense of is returned for `validate()` to reject.
     */
    public function normalize(mixed $input, FieldDefinition $field): mixed;

    /**
     * Records on $errors, under $path, every problem with a normalized, non-null value.
     */
    public function validate(mixed $value, FieldDefinition $field, FieldErrors $errors, string $path): void;

    /**
     * Turns a normalized, valid, non-null value into the string that is stored.
     */
    public function serialize(mixed $value, FieldDefinition $field): string;

    /**
     * Turns a stored string back into the PHP value. Unreadable data returns null rather than throwing.
     */
    public function deserialize(string $stored, FieldDefinition $field): mixed;
}
