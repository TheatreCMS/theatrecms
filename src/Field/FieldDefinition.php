<?php

namespace TheatreCMS\Field;

/**
 * A registered field: where it attaches, its key and type, the common settings every field has,
 * and the settings only its type understands (`args`).
 *
 * Sub-fields of a group or repeater are definitions too, with their parent's target.
 */
final class FieldDefinition
{
    public readonly string $label;

    /**
     * @param string $target what the field attaches to: a content-type key (`production`),
     *        `term:{taxonomy}`, `menu_item` or `options:{slug}`; stored in `content_meta.content_type`
     * @param string $key the field's key, stored in `content_meta.meta_key`
     * @param string $type the registered field type's name, e.g. `select`
     * @param string|null $label defaults to the key with underscores as spaces, first letter capitalized
     * @param string|null $section the admin fieldset it is shown in; null for the default one
     * @param int $position order within its target; lower comes first
     * @param array<string, mixed> $args the type-specific args, e.g. `['options' => [...]]`
     */
    public function __construct(
        public readonly string $target,
        public readonly string $key,
        public readonly string $type,
        ?string $label = null,
        public readonly string $help = '',
        public readonly bool $required = false,
        public readonly mixed $default = null,
        public readonly ?string $section = null,
        public readonly int $position = 0,
        public readonly array $args = [],
    ) {
        $this->label = $label ?? ucfirst(str_replace('_', ' ', $key));
    }
}
