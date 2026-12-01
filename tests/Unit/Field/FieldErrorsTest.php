<?php

declare(strict_types=1);

namespace TheatreCMS\Tests\Unit\Field;

use PHPUnit\Framework\TestCase;
use TheatreCMS\Field\FieldError;
use TheatreCMS\Field\FieldErrors;
use TheatreCMS\Field\FieldValidationException;

/**
 * @coversDefaultClass \TheatreCMS\Field\FieldErrors
 */
class FieldErrorsTest extends TestCase
{
    public function testItStartsEmpty(): void
    {
        $errors = new FieldErrors();

        $this->assertTrue($errors->isEmpty());
        $this->assertSame([], $errors->all());
    }

    public function testAnErrorIsRecordedAtItsPath(): void
    {
        $errors = new FieldErrors();

        $errors->add('credits.2.name', FieldError::OUT_OF_RANGE, 'Too long.', ['max' => 10]);

        $this->assertFalse($errors->isEmpty());
        $this->assertSame(['credits.2.name'], array_keys($errors->all()));

        $error = $errors->forPath('credits.2.name')[0];
        $this->assertSame(FieldError::OUT_OF_RANGE, $error->code);
        $this->assertSame(['max' => 10], $error->params);
    }

    public function testErrorsAtOnePathKeepTheirOrder(): void
    {
        $errors = new FieldErrors();

        $errors->add('genre', FieldError::INVALID, 'First.');
        $errors->add('genre', FieldError::NOT_AN_OPTION, 'Second.');

        $codes = array_map(static fn(FieldError $error): string => $error->code, $errors->forPath('genre'));
        $this->assertSame([FieldError::INVALID, FieldError::NOT_AN_OPTION], $codes);
    }

    public function testAPathWithoutErrorsHasNone(): void
    {
        $this->assertSame([], (new FieldErrors())->forPath('subtitle'));
    }

    public function testTheExceptionCarriesTheErrors(): void
    {
        $errors = new FieldErrors();
        $errors->add('subtitle', FieldError::REQUIRED, 'Required.');

        $this->assertSame($errors, (new FieldValidationException($errors))->getErrors());
    }
}
