<?php

declare(strict_types=1);

use Lemmon\Validator\Validator;

it('should handle mixed numeric constraints via trait', function () {
    // Test that int validator works with float constraints (via union types)
    $intValidator = Validator::isInt()->min(1.5)->max(10.5);
    expect($intValidator->validate(5))->toBe(5);

    // Test that float validator works with int constraints
    $floatValidator = Validator::isFloat()->min(1)->max(10);
    expect($floatValidator->validate(5.5))->toBe(5.5);

    // Test multipleOf works correctly for both
    $intMultiple = Validator::isInt()->multipleOf(3);
    expect($intMultiple->validate(9))->toBe(9);

    $floatMultiple = Validator::isFloat()->multipleOf(2.5);
    expect($floatMultiple->validate(7.5))->toBe(7.5);
});

it('should support comparison helpers and clamp across numeric validators', function () {
    $intValidator = Validator::isInt()->clampToRange(1, 2)->gt(0)->lte(3);
    expect($intValidator->validate(3))->toBe(2);

    $floatValidator = Validator::isFloat()->clampToRange(1.6, 2.4)->gt(0)->lt(3);
    expect($floatValidator->validate(1.4))->toBe(1.6);
    expect($floatValidator->validate(2.45))->toBe(2.4);
});

it('should throw when clamp is misconfigured', function () {
    Validator::isInt()->clampToRange(5, 1);
})->throws(InvalidArgumentException::class, 'Minimum cannot be greater than maximum for clamp');

it('should reject float clamp bounds for an int on every run, not only out of range', function () {
    $message = 'clampToRange() received an int but has a float bound; use integer bounds';

    expect(fn() => Validator::isInt()->clampToRange(0.0, 100)->tryValidate(50))
        ->toThrow(LogicException::class, $message);
    expect(fn() => Validator::isInt()->clampToRange(0, 100.0)->tryValidate(150))
        ->toThrow(LogicException::class, $message);
});

it('should accept float clamp bounds once a transform() has made the value a float', function () {
    expect(Validator::isInt()->transform('floatval')->clampToRange(0.5, 2.5)->validate(3))->toBe(2.5);
});

it('should throw when between is misconfigured', function () {
    Validator::isInt()->between(5, 1);
})->throws(InvalidArgumentException::class, 'Minimum cannot be greater than maximum for between');

it('should treat negative divisors as their positive equivalent', function () {
    expect(Validator::isInt()->multipleOf(-3)->validate(9))->toBe(9);
    expect(Validator::isFloat()->multipleOf(-0.5)->validate(1.5))->toBe(1.5);
});

it('should clamp a float to integer bounds and return a float', function () {
    $validator = Validator::isFloat()->clampToRange(0, 100);

    expect($validator->validate(101.5))->toBe(100.0);
    expect($validator->validate(-0.5))->toBe(0.0);
    expect($validator->validate(50.5))->toBe(50.5);
    expect(Validator::isInt()->clampToRange(0, 100)->validate(150))->toBe(100);
});

dataset('non-finite numeric bounds', [
    'min(NAN)' => [fn() => Validator::isFloat()->min(NAN), 'min()'],
    'max(INF)' => [fn() => Validator::isFloat()->max(INF), 'max()'],
    'between(NAN, 10)' => [fn() => Validator::isFloat()->between(NAN, 10), 'between()'],
    'between(0, INF)' => [fn() => Validator::isInt()->between(0, INF), 'between()'],
    'gt(-INF)' => [fn() => Validator::isFloat()->gt(-INF), 'gt()'],
    'gte(NAN)' => [fn() => Validator::isFloat()->gte(NAN), 'gte()'],
    'lt(INF)' => [fn() => Validator::isFloat()->lt(INF), 'lt()'],
    'lte(NAN)' => [fn() => Validator::isFloat()->lte(NAN), 'lte()'],
    'multipleOf(NAN)' => [fn() => Validator::isFloat()->multipleOf(NAN), 'multipleOf()'],
    'clampToRange(NAN, 10)' => [fn() => Validator::isFloat()->clampToRange(NAN, 10), 'clampToRange()'],
]);

it('should reject a NAN or INF bound when the rule is built', function (Closure $build, string $method) {
    // NAN compares false with everything, so clampToRange(NAN, 10) would skip its min <= max
    // check and then leave every value below the bound unchanged.
    expect($build)->toThrow(InvalidArgumentException::class, "{$method} requires a finite number");
})->with('non-finite numeric bounds');
