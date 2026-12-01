<?php

namespace TheatreCMS\Field\Type;

use InvalidArgumentException;
use TheatreCMS\Field\FieldDefinition;
use TheatreCMS\Field\FieldError;
use TheatreCMS\Field\FieldErrors;
use TheatreCMS\Field\FieldType;

/**
 * One value (or, with `multiple`, a list of values) from a fixed set of options.
 *
 * Args:
 * - `options` (required): `value => label` pairs, e.g. `['comedy' => 'Comedy']`
 * - `multiple` (default false): allow several values, stored as a JSON list
 */
class SelectFieldType implements FieldType
{
    public function allowedArgs(): array
    {
        return ['options', 'multiple'];
    }

    public function assertArgs(FieldDefinition $field): void
    {
        $options = $field->args['options'] ?? null;

        // A list has no values of its own, only labels.
        if (!is_array($options) || $options === [] || array_is_list($options)) {
            throw new InvalidArgumentException(
                sprintf('The select field "%s" needs options as value => label pairs.', $field->key)
            );
        }

        foreach ($options as $value => $label) {
            if ((string) $value === '' || !is_string($label) || $label === '') {
                throw new InvalidArgumentException(
                    sprintf('The select field "%s" has an option with an empty value or label.', $field->key)
                );
            }
        }

        if (isset($field->args['multiple']) && !is_bool($field->args['multiple'])) {
            throw new InvalidArgumentException(
                sprintf('The select field "%s" needs "multiple" to be true or false.', $field->key)
            );
        }
    }

    public function normalize(mixed $input, FieldDefinition $field): mixed
    {
        if (!$this->isMultiple($field)) {
            return $this->normalizeOne($input);
        }

        if (!is_array($input)) {
            return $input;
        }

        // Forms send an empty hidden input so a cleared select still arrives; it isn't a value.
        $values = array_values(array_filter(
            array_map($this->normalizeOne(...), $input),
            static fn(mixed $value): bool => $value !== null
        ));

        return $values === [] ? null : $values;
    }

    public function validate(mixed $value, FieldDefinition $field, FieldErrors $errors, string $path): void
    {
        if (!$this->isMultiple($field)) {
            $this->validateOne($value, $field, $errors, $path);
            return;
        }

        if (!is_array($value) || !array_is_list($value)) {
            $errors->add($path, FieldError::INVALID, 'Must be a list of options.');
            return;
        }

        foreach ($value as $index => $item) {
            $this->validateOne($item, $field, $errors, $path . '.' . $index);
        }
    }

    public function serialize(mixed $value, FieldDefinition $field): string
    {
        if (!$this->isMultiple($field)) {
            return $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function deserialize(string $stored, FieldDefinition $field): mixed
    {
        if (!$this->isMultiple($field)) {
            return $stored;
        }

        $values = json_decode($stored, true);

        if (!is_array($values) || !array_is_list($values)) {
            return null;
        }

        foreach ($values as $value) {
            if (!is_string($value)) {
                return null;
            }
        }

        return $values;
    }

    private function isMultiple(FieldDefinition $field): bool
    {
        return ($field->args['multiple'] ?? false) === true;
    }

    /**
     * Option values are strings, but PHP turns numeric array keys into ints, so an int is accepted
     * as its string form (`2026` for the option `'2026'`).
     */
    private function normalizeOne(mixed $input): mixed
    {
        if (is_int($input)) {
            return (string) $input;
        }

        return $input === '' ? null : $input;
    }

    private function validateOne(mixed $value, FieldDefinition $field, FieldErrors $errors, string $path): void
    {
        if (!is_string($value)) {
            $errors->add($path, FieldError::INVALID, 'Must be one of the options.');
            return;
        }

        if (!array_key_exists($value, $field->args['options'])) {
            $errors->add($path, FieldError::NOT_AN_OPTION, 'Must be one of the options.', ['value' => $value]);
        }
    }
}
