<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean;

use SanderMuller\FluentValidation\ValidatedInput;

/*
 * Runs the ternary the rule rewrites against the nullableBoolean() call it
 * emits, over the same validated values.
 */

const MISSING = '__missing__';

it('gives the same result as the filled() ternary for every value', function (mixed $value): void {
    $safe = new ValidatedInput($value === MISSING ? [] : ['is_featured' => $value]);

    expect($safe->nullableBoolean('is_featured'))->toBe($safe->filled('is_featured') ? $safe->boolean('is_featured') : null)
        ->and($safe->nullableBoolean('is_featured', true))->toBe($safe->filled('is_featured') ? $safe->boolean('is_featured') : true);
})->with([
    'missing key' => [MISSING],
    'null' => [null],
    'empty string' => [''],
    'whitespace' => ['  '],
    'true' => [true],
    'false' => [false],
    'one' => [1],
    'zero' => [0],
    'string one' => ['1'],
    'string zero' => ['0'],
    'string true' => ['true'],
    'string false' => ['false'],
    'string on' => ['on'],
    'non-boolean string' => ['abc'],
    'array' => [['a']],
])->skip(! method_exists(ValidatedInput::class, 'nullableBoolean'), 'Needs laravel-fluent-validation 1.58.0.');
