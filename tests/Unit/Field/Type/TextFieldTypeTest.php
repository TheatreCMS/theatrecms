<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit\Field\Type;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use TheatreCMS\Field\FieldDefinition;
use TheatreCMS\Field\FieldError;
use TheatreCMS\Field\FieldErrors;
use TheatreCMS\Field\Type\TextFieldType;

/**
 * @coversDefaultClass \TheatreCMS\Field\Type\TextFieldType
 */
class TextFieldTypeTest extends TestCase
{
    private TextFieldType $type;
    private FieldDefinition $field;

    protected function setUp(): void
    {
        $this->type = new TextFieldType();
        $this->field = new FieldDefinition('production', 'subtitle', 'text');
    }

    public function testItHasNoTypeSpecificArgs(): void
    {
        $this->assertSame([], $this->type->allowedArgs());
    }

    public function testAValueRoundTripsUnchanged(): void
    {
        $stored = $this->type->serialize('Hello, world', $this->field);

        $this->assertSame('Hello, world', $stored);
        $this->assertSame('Hello, world', $this->type->deserialize($stored, $this->field));
    }

    public function testNormalizeTrims(): void
    {
        $this->assertSame('Hello', $this->type->normalize("  Hello \n", $this->field));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function emptyInputs(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'whitespace' => [" \t\n"],
        ];
    }

    #[DataProvider('emptyInputs')]
    public function testEmptyInputNormalizesToNull(mixed $input): void
    {
        $this->assertNull($this->type->normalize($input, $this->field));
    }

    public function testAStringIsValid(): void
    {
        $errors = new FieldErrors();

        $this->type->validate('Hello', $this->field, $errors, 'subtitle');

        $this->assertTrue($errors->isEmpty());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function nonStrings(): array
    {
        return [
            'int' => [42],
            'float' => [1.5],
            'bool' => [true],
            'array' => [['Hello']],
            'object' => [new stdClass()],
        ];
    }

    #[DataProvider('nonStrings')]
    public function testANonStringIsInvalid(mixed $input): void
    {
        $errors = new FieldErrors();
        $value = $this->type->normalize($input, $this->field);

        $this->type->validate($value, $this->field, $errors, 'subtitle');

        $this->assertSame([FieldError::INVALID], $this->codes($errors, 'subtitle'));
    }

    /**
     * @return list<string>
     */
    private function codes(FieldErrors $errors, string $path): array
    {
        return array_map(static fn(FieldError $error): string => $error->code, $errors->forPath($path));
    }
}
