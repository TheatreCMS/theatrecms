<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit\Field\Type;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use TheatreCMS\Field\FieldDefinition;
use TheatreCMS\Field\FieldError;
use TheatreCMS\Field\FieldErrors;
use TheatreCMS\Field\Type\TextareaFieldType;

/**
 * @coversDefaultClass \TheatreCMS\Field\Type\TextareaFieldType
 */
class TextareaFieldTypeTest extends TestCase
{
    private TextareaFieldType $type;

    protected function setUp(): void
    {
        $this->type = new TextareaFieldType();
    }

    public function testAllowedArgs(): void
    {
        $this->assertEqualsCanonicalizing(['rows', 'cols', 'maxlength'], $this->type->allowedArgs());
    }

    public function testAMultilineValueRoundTripsUnchanged(): void
    {
        $field = $this->field();
        $stored = $this->type->serialize("Line one\nLine two", $field);

        $this->assertSame("Line one\nLine two", $stored);
        $this->assertSame("Line one\nLine two", $this->type->deserialize($stored, $field));
    }

    public function testNormalizeTrimsButKeepsInnerNewlines(): void
    {
        $this->assertSame("Line one\n\nLine two", $this->type->normalize("  Line one\n\nLine two \n", $this->field()));
    }

    public function testNormalizeFoldsCarriageReturnsToNewlines(): void
    {
        $this->assertSame("One\nTwo\nThree", $this->type->normalize("One\r\nTwo\rThree", $this->field()));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function emptyInputs(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'whitespace and line breaks' => [" \r\n\t\n"],
        ];
    }

    #[DataProvider('emptyInputs')]
    public function testEmptyInputNormalizesToNull(mixed $input): void
    {
        $this->assertNull($this->type->normalize($input, $this->field()));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function nonStrings(): array
    {
        return [
            'int' => [42],
            'bool' => [true],
            'array' => [['Hello']],
            'object' => [new stdClass()],
        ];
    }

    #[DataProvider('nonStrings')]
    public function testANonStringIsInvalidEvenWithAMaxlength(mixed $input): void
    {
        $field = $this->field(['maxlength' => 5]);
        $errors = new FieldErrors();

        $this->type->validate($this->type->normalize($input, $field), $field, $errors, 'notes');

        $this->assertSame([FieldError::INVALID], $this->codes($errors, 'notes'));
    }

    public function testWithoutMaxlengthAnyLengthIsValid(): void
    {
        $errors = new FieldErrors();

        $this->type->validate(str_repeat('a', 10000), $this->field(), $errors, 'notes');

        $this->assertTrue($errors->isEmpty());
    }

    public function testMaxlengthCountsCharactersNotBytes(): void
    {
        $errors = new FieldErrors();

        $this->type->validate('héllo', $this->field(['maxlength' => 5]), $errors, 'notes');

        $this->assertTrue($errors->isEmpty());
    }

    public function testAValueLongerThanMaxlengthIsOutOfRange(): void
    {
        $errors = new FieldErrors();

        $this->type->validate('abcdef', $this->field(['maxlength' => 5]), $errors, 'notes');

        $this->assertSame([FieldError::OUT_OF_RANGE], $this->codes($errors, 'notes'));
        $this->assertSame(['max' => 5], $errors->forPath('notes')[0]->params);
    }

    public function testValidArgsPass(): void
    {
        $this->expectNotToPerformAssertions();

        $this->type->assertArgs($this->field(['rows' => 4, 'cols' => 60, 'maxlength' => 500]));
        $this->type->assertArgs($this->field());
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidArgs(): array
    {
        return [
            'zero' => ['maxlength', 0],
            'negative' => ['rows', -3],
            'float' => ['cols', 1.5],
            'numeric string' => ['maxlength', '10'],
            'null' => ['rows', null],
            'bool' => ['cols', true],
        ];
    }

    #[DataProvider('invalidArgs')]
    public function testArgThatIsNotAPositiveIntegerThrows(string $arg, mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->type->assertArgs($this->field([$arg => $value]));
    }

    /**
     * @param array<string, mixed> $args
     */
    private function field(array $args = []): FieldDefinition
    {
        return new FieldDefinition('production', 'notes', 'textarea', args: $args);
    }

    /**
     * @return list<string>
     */
    private function codes(FieldErrors $errors, string $path): array
    {
        return array_map(static fn(FieldError $error): string => $error->code, $errors->forPath($path));
    }
}
