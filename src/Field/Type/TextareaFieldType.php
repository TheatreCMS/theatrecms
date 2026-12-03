<?php

namespace TheatreCMS\Field\Type;

use InvalidArgumentException;
use TheatreCMS\Field\FieldDefinition;
use TheatreCMS\Field\FieldError;
use TheatreCMS\Field\FieldErrors;

/**
 * Multiple lines of plain text, trimmed, with newlines kept as `\n`.
 *
 * Args: `maxlength` (the most characters allowed), and `rows` and `cols` (the input's size).
 */
class TextareaFieldType extends TextFieldType
{
    private const POSITIVE_INT_ARGS = ['rows', 'cols', 'maxlength'];

    public function allowedArgs(): array
    {
        return self::POSITIVE_INT_ARGS;
    }

    public function assertArgs(FieldDefinition $field): void
    {
        foreach (self::POSITIVE_INT_ARGS as $arg) {
            if (!array_key_exists($arg, $field->args)) {
                continue;
            }

            $value = $field->args[$arg];

            if (!is_int($value) || $value < 1) {
                throw new InvalidArgumentException(
                    sprintf('The textarea field "%s" needs "%s" to be a positive integer.', $field->key, $arg)
                );
            }
        }
    }

    /**
     * Browsers submit a textarea's line breaks as `\r\n`; they're stored as `\n`.
     */
    public function normalize(mixed $input, FieldDefinition $field): mixed
    {
        if (is_string($input)) {
            $input = str_replace(["\r\n", "\r"], "\n", $input);
        }

        return parent::normalize($input, $field);
    }

    public function validate(mixed $value, FieldDefinition $field, FieldErrors $errors, string $path): void
    {
        if (!is_string($value)) {
            $errors->add($path, FieldError::INVALID, 'Must be text.');
            return;
        }

        $max = $field->args['maxlength'] ?? null;

        if ($max !== null && mb_strlen($value) > $max) {
            $errors->add(
                $path,
                FieldError::OUT_OF_RANGE,
                sprintf('Must be at most %d characters.', $max),
                ['max' => $max]
            );
        }
    }
}
