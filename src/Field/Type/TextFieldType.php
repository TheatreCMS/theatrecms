<?php

namespace TheatreCMS\Field\Type;

use TheatreCMS\Field\FieldDefinition;
use TheatreCMS\Field\FieldError;
use TheatreCMS\Field\FieldErrors;
use TheatreCMS\Field\FieldType;

/**
 * A single line of plain text, stored as-is after trimming.
 */
class TextFieldType implements FieldType
{
    public function allowedArgs(): array
    {
        return [];
    }

    public function assertArgs(FieldDefinition $field): void
    {
    }

    public function normalize(mixed $input, FieldDefinition $field): mixed
    {
        if (!is_string($input)) {
            return $input;
        }

        $trimmed = trim($input);

        return $trimmed === '' ? null : $trimmed;
    }

    public function validate(mixed $value, FieldDefinition $field, FieldErrors $errors, string $path): void
    {
        if (!is_string($value)) {
            $errors->add($path, FieldError::INVALID, 'Must be text.');
        }
    }

    public function serialize(mixed $value, FieldDefinition $field): string
    {
        return $value;
    }

    public function deserialize(string $stored, FieldDefinition $field): mixed
    {
        return $stored;
    }
}
