<?php

namespace TheatreCMS\Field;

/**
 * One problem with one field value: a stable code for code and tests, its parameters, and a
 * default message for people. The admin may show the message or word its own from the code.
 */
final class FieldError
{
    public const REQUIRED = 'required';
    public const INVALID = 'invalid';
    public const NOT_AN_OPTION = 'not_an_option';
    public const OUT_OF_RANGE = 'out_of_range';
    public const NOT_FOUND = 'not_found';
    public const WRONG_TYPE = 'wrong_type';

    /**
     * @param string $code one of the constants above, or a code a plugin field type adds
     * @param array<string, mixed> $params values the message refers to, e.g. `['min' => 1, 'max' => 10]`
     */
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly array $params = [],
    ) {
    }
}
