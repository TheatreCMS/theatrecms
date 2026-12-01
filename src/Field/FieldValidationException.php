<?php

namespace TheatreCMS\Field;

use InvalidArgumentException;

/**
 * Thrown when field values fail validation and nothing was saved. The errors say which values and why.
 */
final class FieldValidationException extends InvalidArgumentException
{
    public function __construct(private readonly FieldErrors $errors)
    {
        parent::__construct('Field values failed validation.');
    }

    public function getErrors(): FieldErrors
    {
        return $this->errors;
    }
}
