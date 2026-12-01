<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit\Field;

use PHPUnit\Framework\TestCase;
use TheatreCMS\Field\FieldDefinition;

/**
 * @coversDefaultClass \TheatreCMS\Field\FieldDefinition
 */
class FieldDefinitionTest extends TestCase
{
    public function testTheLabelDefaultsToTheKey(): void
    {
        $field = new FieldDefinition('production', 'running_time', 'number');

        $this->assertSame('Running time', $field->label);
    }

    public function testAGivenLabelIsKept(): void
    {
        $field = new FieldDefinition('production', 'running_time', 'number', label: 'Duration');

        $this->assertSame('Duration', $field->label);
    }

    public function testTheCommonArgsDefault(): void
    {
        $field = new FieldDefinition('production', 'subtitle', 'text');

        $this->assertSame('', $field->help);
        $this->assertFalse($field->required);
        $this->assertNull($field->default);
        $this->assertNull($field->section);
        $this->assertSame(0, $field->position);
        $this->assertSame([], $field->args);
    }
}
