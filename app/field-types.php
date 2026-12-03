<?php

use TheatreCMS\Field\FieldType;
use TheatreCMS\Field\FieldTypeRegistry;

/**
 * Declares a field type that register_field() can use by name (e.g. 'text').
 *
 * @param string $name machine name: lowercase letters and underscores (see `TheatreCMS\Routing\NamingRules`)
 * @param FieldType|string $type an instance, or the name of a class implementing FieldType; a class
 *        name is built through the container the first time the type is used
 */
function register_field_type(string $name, FieldType|string $type): void
{
    FieldTypeRegistry::getInstance()->register($name, $type);
}
