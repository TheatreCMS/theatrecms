<?php

use TheatreCMS\Field\Type\SelectFieldType;
use TheatreCMS\Field\Type\TextareaFieldType;
use TheatreCMS\Field\Type\TextFieldType;

// Core's field types. Plugins and themes add their own with register_field_type().

register_field_type('text', TextFieldType::class);
register_field_type('textarea', TextareaFieldType::class);
register_field_type('select', SelectFieldType::class);
