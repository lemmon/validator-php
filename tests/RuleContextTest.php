<?php

declare(strict_types=1);

use Lemmon\Validator\FieldValidator;
use Lemmon\Validator\Validator;

/**
 * Returns a string validator that records the ($key, $input) context its rule receives.
 *
 * @param list<array{string, mixed}> $seen
 */
function context_recorder(array &$seen): FieldValidator
{
    return Validator::isString()->satisfies(static function ($value, $key, $input) use (&$seen): bool {
        $seen[] = [$key, $input];

        return true;
    });
}

it('takes only the value on validate() and tryValidate()', function () {
    foreach (['validate', 'tryValidate'] as $method) {
        $parameters = (new \ReflectionMethod(FieldValidator::class, $method))->getParameters();

        expect($parameters)->toHaveCount(1);
        expect($parameters[0]->getName())->toBe('value');
    }
});

it('gives a root rule an empty key and a null input', function () {
    $seen = [];
    context_recorder($seen)->validate('x');

    expect($seen)->toBe([['', null]]);
});

it('gives a nested field its immediate parent, not the root payload', function () {
    $seen = [];
    Validator::isAssociative([
        'id' => Validator::isString(),
        'address' => Validator::isAssociative([
            'city' => context_recorder($seen),
        ]),
    ])->validate(['id' => 'a', 'address' => ['city' => 'Bratislava']]);

    expect($seen)->toBe([['city', ['city' => 'Bratislava']]]);
});

it('gives a field its siblings raw: not coerced, transformed, or defaulted', function () {
    $seen = [];
    Validator::isAssociative([
        // Validated before the recorder, so a processed view would already exist
        'count' => Validator::isInt()->coerce(),
        'name' => Validator::isString()->transform('strtoupper'),
        'role' => Validator::isString()->default('user'),
        'probe' => context_recorder($seen),
    ])->validate(['count' => '5', 'name' => 'ada', 'probe' => 'x']);

    expect($seen)->toBe([['probe', ['count' => '5', 'name' => 'ada', 'probe' => 'x']]]);
});

it('gives a field the container after the parent\'s own coercion', function () {
    $seen = [];
    Validator::isObject(['probe' => context_recorder($seen)])
        ->coerce()
        ->validate(['probe' => 'x']);

    expect($seen[0][0])->toBe('probe');
    expect($seen[0][1])->toEqual((object) ['probe' => 'x']);

    $seen = [];
    Validator::isAssociative(['probe' => context_recorder($seen)])
        ->coerce()
        ->validate((object) ['probe' => 'x']);

    expect($seen)->toBe([['probe', ['probe' => 'x']]]);
});

it('gives a list item the filtered list and its position in it', function () {
    $seen = [];
    Validator::isArray()
        ->filterEmpty()
        ->items(context_recorder($seen))
        ->validate(['', 'x']);

    expect($seen)->toBe([['0', ['x']]]);
});

it('forwards the context to a validator operand', function () {
    $seen = [];
    $input = ['other' => 'o', 'viaSatisfies' => 'a', 'viaAllOf' => 'b', 'viaAnyOf' => 'c', 'viaNot' => 'd'];

    // satisfies(), allOf(), anyOf(), and not() each forward through their own rule builder.
    // The recorder passes, so not() fails; only the recorded context matters here.
    Validator::isAssociative([
        'other' => Validator::isString(),
        'viaSatisfies' => Validator::isString()->satisfies(context_recorder($seen)),
        'viaAllOf' => Validator::allOf([context_recorder($seen)]),
        'viaAnyOf' => Validator::anyOf([context_recorder($seen)]),
        'viaNot' => Validator::not(context_recorder($seen)),
    ])->tryValidate($input);

    expect($seen)->toBe([
        ['viaSatisfies', $input],
        ['viaAllOf',     $input],
        ['viaAnyOf',     $input],
        ['viaNot',       $input],
    ]);
});

it('runs a contains() operand on each item on its own', function () {
    $seen = [];
    Validator::isAssociative([
        'tags' => Validator::isArray()->contains(context_recorder($seen)),
    ])->validate(['tags' => ['a']]);

    expect($seen)->toBe([['', null]]);
});

it('rejects the removed $key and $input arguments instead of silently dropping them', function () {
    // A 0.19 caller passing them would otherwise run its rules with a null $input and pass.
    $seen = [];
    $validator = context_recorder($seen);

    expect(fn() => $validator->validate('x', 'name', ['name' => 'x']))
        ->toThrow(
            ArgumentCountError::class,
            'validate() takes only the value',
        );
    expect(fn() => $validator->tryValidate('x', 'name'))
        ->toThrow(
            ArgumentCountError::class,
            'tryValidate() takes only the value',
        );
    expect($seen)->toBe([]);
});

it('keeps validate() and tryValidate() final', function () {
    foreach (['validate', 'tryValidate'] as $method) {
        expect((new \ReflectionMethod(FieldValidator::class, $method))->isFinal())->toBeTrue();
    }
});
