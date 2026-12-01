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
use TheatreCMS\Field\Type\SelectFieldType;

/**
 * @coversDefaultClass \TheatreCMS\Field\Type\SelectFieldType
 */
class SelectFieldTypeTest extends TestCase
{
    private const OPTIONS = ['comedy' => 'Comedy', 'drama' => 'Drama'];

    private SelectFieldType $type;

    protected function setUp(): void
    {
        $this->type = new SelectFieldType();
    }

    public function testItAcceptsOptionsAndMultiple(): void
    {
        $this->assertSame(['options', 'multiple'], $this->type->allowedArgs());
    }

    public function testValidArgsPass(): void
    {
        $this->type->assertArgs($this->field(['options' => self::OPTIONS, 'multiple' => true]));

        $this->addToAssertionCount(1);
    }

    public function testAZeroOptionValueIsAllowed(): void
    {
        // Not ['0' => …, '1' => …]: PHP makes those keys 0 and 1, a list, which is rejected as labels only.
        $this->type->assertArgs($this->field(['options' => ['0' => 'None', 'some' => 'Some']]));

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidArgs(): array
    {
        return [
            'no options' => [[]],
            'options not an array' => [['options' => 'comedy']],
            'empty' => [['options' => []]],
            'plain list' => [['options' => ['Comedy', 'Drama']]],
            'empty value' => [['options' => ['' => 'None', 'comedy' => 'Comedy']]],
            'empty label' => [['options' => ['comedy' => '', 'drama' => 'Drama']]],
            'non-string label' => [['options' => ['comedy' => 1, 'drama' => 'Drama']]],
            'non-bool multiple' => [['options' => self::OPTIONS, 'multiple' => 'yes']],
        ];
    }

    /**
     * @param array<string, mixed> $args
     */
    #[DataProvider('invalidArgs')]
    public function testInvalidArgsThrow(array $args): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->type->assertArgs($this->field($args));
    }

    public function testAValueRoundTripsUnchanged(): void
    {
        $field = $this->field();
        $stored = $this->type->serialize('drama', $field);

        $this->assertSame('drama', $stored);
        $this->assertSame('drama', $this->type->deserialize($stored, $field));
    }

    public function testAnEmptyStringNormalizesToNull(): void
    {
        $this->assertNull($this->type->normalize('', $this->field()));
    }

    public function testAnIntNormalizesToItsString(): void
    {
        $this->assertSame('2026', $this->type->normalize(2026, $this->field()));
    }

    public function testAnOptionsValueIsValid(): void
    {
        $this->assertSame([], $this->codes('comedy', $this->field()));
    }

    public function testANumericOptionsValueIsValidAsAString(): void
    {
        // PHP turns the key '2026' into the int 2026; a submitted value is still the string.
        $field = $this->field(['options' => ['2026' => '2026 season', 'archive' => 'Archive']]);

        $this->assertSame([], $this->codes('2026', $field));
    }

    public function testAValueNotInTheOptionsIsNotAnOption(): void
    {
        $this->assertSame([FieldError::NOT_AN_OPTION], $this->codes('musical', $this->field()));
    }

    public function testAnOptionsLabelIsNotAnOption(): void
    {
        $this->assertSame([FieldError::NOT_AN_OPTION], $this->codes('Comedy', $this->field()));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function nonStrings(): array
    {
        return [
            'float' => [1.5],
            'bool' => [true],
            'array' => [['comedy']],
            'object' => [new stdClass()],
        ];
    }

    #[DataProvider('nonStrings')]
    public function testANonStringIsInvalid(mixed $value): void
    {
        $this->assertSame([FieldError::INVALID], $this->codes($value, $this->field()));
    }

    public function testMultipleDropsEmptyValues(): void
    {
        $field = $this->multipleField();

        $this->assertSame(['comedy', 'drama'], $this->type->normalize(['', 'comedy', '', 'drama'], $field));
    }

    public function testMultipleWithOnlyEmptyValuesNormalizesToNull(): void
    {
        $this->assertNull($this->type->normalize([''], $this->multipleField()));
    }

    public function testMultipleListOfOptionsIsValid(): void
    {
        $this->assertSame([], $this->codes(['comedy', 'drama'], $this->multipleField()));
    }

    public function testMultipleReportsABadItemAtItsIndex(): void
    {
        $errors = new FieldErrors();

        $this->type->validate(['comedy', 'musical'], $this->multipleField(), $errors, 'genre');

        $this->assertSame(['genre.1'], array_keys($errors->all()));
        $this->assertSame(FieldError::NOT_AN_OPTION, $errors->forPath('genre.1')[0]->code);
    }

    public function testMultipleNeedsAList(): void
    {
        $field = $this->multipleField();
        $value = $this->type->normalize('comedy', $field);

        $this->assertSame([FieldError::INVALID], $this->codes($value, $field));
    }

    public function testMultipleRoundTripsAsJson(): void
    {
        $field = $this->multipleField();
        $stored = $this->type->serialize(['drama', 'comedy'], $field);

        $this->assertSame(['drama', 'comedy'], json_decode($stored, true));
        $this->assertSame(['drama', 'comedy'], $this->type->deserialize($stored, $field));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableMultiples(): array
    {
        return [
            'not JSON' => ['comedy'],
            'JSON object' => ['{"a":"comedy"}'],
            'non-string item' => ['["comedy",2]'],
        ];
    }

    #[DataProvider('unreadableMultiples')]
    public function testAnUnreadableStoredMultipleIsNull(string $stored): void
    {
        $this->assertNull($this->type->deserialize($stored, $this->multipleField()));
    }

    /**
     * @param array<string, mixed> $args
     */
    private function field(array $args = ['options' => self::OPTIONS]): FieldDefinition
    {
        return new FieldDefinition('production', 'genre', 'select', args: $args);
    }

    private function multipleField(): FieldDefinition
    {
        return $this->field(['options' => self::OPTIONS, 'multiple' => true]);
    }

    /**
     * The error codes recorded at the field's own path.
     *
     * @return list<string>
     */
    private function codes(mixed $value, FieldDefinition $field): array
    {
        $errors = new FieldErrors();
        $this->type->validate($value, $field, $errors, 'genre');

        return array_map(static fn(FieldError $error): string => $error->code, $errors->forPath('genre'));
    }
}
