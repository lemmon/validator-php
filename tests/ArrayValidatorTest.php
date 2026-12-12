<?php

declare(strict_types=1);

use Lemmon\Validator\ValidationCode;
use Lemmon\Validator\ValidationException;
use Lemmon\Validator\Validator;

it('should filter empty values and reindex array', function () {
    $validator = Validator::isArray()->filterEmpty();

    $input = ['apple', '', 'banana', null, 'cherry'];
    $result = $validator->validate($input);

    expect($result)->toBe(['apple', 'banana', 'cherry']);
    expect(array_keys($result))->toBe([0, 1, 2]); // Properly reindexed
});

it('should preserve valid falsy values when filtering', function () {
    $validator = Validator::isArray()->filterEmpty();

    $input = ['hello', '', 0, null, false, 'world'];
    $result = $validator->validate($input);

    expect($result)->toBe(['hello', 0, false, 'world']);
    expect(array_keys($result))->toBe([0, 1, 2, 3]); // Properly reindexed
});

it('should filter empty values with item validator', function () {
    $validator = Validator::isArray()->items(Validator::isString())->filterEmpty();

    $input = ['hello', '', 'world', null, 'test'];
    $result = $validator->validate($input);

    expect($result)->toBe(['hello', 'world', 'test']);
    expect(array_keys($result))->toBe([0, 1, 2]); // Properly reindexed
});

it('should handle empty array after filtering', function () {
    $validator = Validator::isArray()->filterEmpty();

    $input = ['', null, '', null];
    $result = $validator->validate($input);

    expect($result)->toBe([]);
});

it('should work without filtering when not enabled', function () {
    $validator = Validator::isArray();

    $input = ['apple', '', 'banana', null, 'cherry'];
    $result = $validator->validate($input);

    expect($result)->toBe(['apple', '', 'banana', null, 'cherry']); // No filtering
});

it('should validate plain arrays', function () {
    $validator = Validator::isArray();

    $data = $validator->validate([1, 2, 3, 'foo']);
    expect($data)->toBe([1, 2, 3, 'foo']);

    $data = $validator->validate(['a', 'b', 'c']);
    expect($data)->toBe(['a', 'b', 'c']);

    $data = $validator->validate([]);
    expect($data)->toBe([]);
});

it('should validate non-empty arrays', function () {
    $validator = Validator::isArray()->notEmpty();

    expect($validator->validate(['value']))->toBe(['value']);

    $validator->validate([]);
})->throws(ValidationException::class, 'Value must not be empty');

it('should use custom error message for notEmpty array validation', function () {
    $validator = Validator::isArray()->notEmpty('Array cannot be empty');
    $validator->validate([]);
})->throws(ValidationException::class, 'Array cannot be empty');

it('should reject associative arrays', function () {
    $validator = Validator::isArray();

    $validator->validate(['key' => 'value']);
})->throws(ValidationException::class);

it('should validate array items with type validator', function () {
    $validator = Validator::isArray()->items(Validator::isString());

    $data = $validator->validate(['foo', 'bar', 'baz']);
    expect($data)->toBe(['foo', 'bar', 'baz']);
});

it('should reject array items that do not match type validator', function () {
    $validator = Validator::isArray()->items(Validator::isString());

    $validator->validate(['foo', 123, 'baz']);
})->throws(ValidationException::class);

it('should coerce string to single-item array', function () {
    $validator = Validator::isArray()->coerce();

    // Any string becomes single-item array
    $data = $validator->validate('single');
    expect($data)->toBe(['single']);

    $data = $validator->validate('[1,2,3]');
    expect($data)->toBe(['[1,2,3]']);

    $data = $validator->validate('a,b,c');
    expect($data)->toBe(['a,b,c']);
});

it('should reindex sparse lists when coercing', function () {
    $validator = Validator::isArray()->coerce();

    // Form rows items[0], items[2] after the middle row was removed
    $data = $validator->validate([0 => 'first', 2 => 'third']);
    expect($data)->toBe(['first', 'third']);
});

it('should reject associative arrays when coercing instead of dropping their keys', function () {
    [$valid, , $errors] = Validator::isArray()
        ->coerce()
        ->items(Validator::isString())
        ->tryValidate(['key1' => 'value1', 'key2' => 'value2']);

    expect($valid)->toBeFalse();
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getPath())->toBe('');
    expect($errors[0]->getCode())->toBe(ValidationCode::INVALID_TYPE);
    expect($errors[0]->getParams())->toBe(['expected' => 'list']);
});

it('should reject a sparse list without coerce()', function () {
    [$valid, , $errors] = Validator::isArray()->tryValidate([0 => 'a', 2 => 'c']);

    expect($valid)->toBeFalse();
    expect($errors[0]->getParams())->toBe(['expected' => 'list']);
});

it('should validate the items of a reindexed sparse list by position', function () {
    $seen = [];
    [$valid, , $errors] = Validator::isArray()
        ->coerce()
        ->items(Validator::isString()->satisfies(static function ($value, $key, $input) use (&$seen): bool {
            $seen[] = [$key, $input];

            return $value !== 'bad';
        }))
        ->tryValidate([0 => 'a', 2 => 'bad']);

    expect($valid)->toBeFalse();
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getSegments())->toBe([1]);
    expect($seen)->toBe([['0', ['a', 'bad']], ['1', ['a', 'bad']]]);
});

it('should coerce scalar values to array', function () {
    $validator = Validator::isArray()->coerce();

    $data = $validator->validate(123);
    expect($data)->toBe([123]);

    $data = $validator->validate(true);
    expect($data)->toBe([true]);
});

it('should work with required and default values', function () {
    $validator = Validator::isArray()->default(['default']);

    $data = $validator->validate(null);
    expect($data)->toBe(['default']);

    // Test with required
    $validator = Validator::isArray()->required();
    $validator->validate(null);
})->throws(ValidationException::class);

// Note: in() is not available on ArrayValidator as array comparison doesn't make logical sense.
// Use satisfies() for custom array validation logic if needed.

it('should handle null correctly with coercion', function () {
    // Without required - null should stay null
    $validator = Validator::isArray()->coerce();
    $data = $validator->validate(null);
    expect($data)->toBe(null);

    // With default - null should use default
    $validator = Validator::isArray()->coerce()->default(['default']);
    $data = $validator->validate(null);
    expect($data)->toBe(['default']);

    // With required - null should throw error
    $validator = Validator::isArray()->coerce()->required();
    $validator->validate(null);
})->throws(ValidationException::class);

it('should allow null for optional array validator', function () {
    $validator = Validator::isArray();
    [$valid, $data, $errors] = $validator->tryValidate(null);
    expect($valid)->toBe(true);
    expect($data)->toBe(null);
    expect($errors)->toBe([]);
});

it('should coerce empty string to null for form safety', function () {
    $validator = Validator::isArray()->coerce();
    expect($validator->validate(''))->toBe(null);
});

it('should fail required for coerced empty string', function () {
    $validator = Validator::isArray()->coerce()->required();
    $validator->validate('');
})->throws(ValidationException::class, 'Value is required');

it('should apply default for coerced empty string', function () {
    $validator = Validator::isArray()->coerce()->default([]);
    expect($validator->validate(''))->toBe([]);
});

it('should nullify empty string and empty array when nullifyEmpty is called', function () {
    $arrayValidator = Validator::isArray()->nullifyEmpty();
    expect($arrayValidator->validate([]))->toBe(null);

    // Should not nullify non-empty values
    expect($arrayValidator->validate([1, 2]))->toBe([1, 2]);
});

it('should validate minimum items constraint', function () {
    $validator = Validator::isArray()->minItems(3);

    expect($validator->validate([1, 2, 3]))->toBe([1, 2, 3]);
    expect($validator->validate([1, 2, 3, 4]))->toBe([1, 2, 3, 4]);

    $validator->validate([1, 2]);
})->throws(ValidationException::class, 'Value must contain at least 3 items');

it('should validate maximum items constraint', function () {
    $validator = Validator::isArray()->maxItems(3);

    expect($validator->validate([1, 2, 3]))->toBe([1, 2, 3]);
    expect($validator->validate([1, 2]))->toBe([1, 2]);

    $validator->validate([1, 2, 3, 4]);
})->throws(ValidationException::class, 'Value must contain at most 3 items');

it('should validate minItems and maxItems together', function () {
    $validator = Validator::isArray()->minItems(2)->maxItems(4);

    expect($validator->validate([1, 2]))->toBe([1, 2]);
    expect($validator->validate([1, 2, 3, 4]))->toBe([1, 2, 3, 4]);

    $validator->validate([1]);
})->throws(ValidationException::class, 'Value must contain at least 2 items');

it('should validate maxItems constraint when exceeded', function () {
    $validator = Validator::isArray()->maxItems(4);
    $validator->validate([1, 2, 3, 4, 5]);
})->throws(ValidationException::class, 'Value must contain at most 4 items');

it('should use custom error message for minItems', function () {
    $validator = Validator::isArray()->minItems(3, 'Array must have at least 3 elements');
    $validator->validate([1, 2]);
})->throws(ValidationException::class, 'Array must have at least 3 elements');

it('should use custom error message for maxItems', function () {
    $validator = Validator::isArray()->maxItems(2, 'Array must have at most 2 elements');
    $validator->validate([1, 2, 3]);
})->throws(ValidationException::class, 'Array must have at most 2 elements');

it('should validate array contains specific value', function () {
    $validator = Validator::isArray()->contains('banana');

    expect($validator->validate(['apple', 'banana', 'cherry']))->toBe([
        'apple',
        'banana',
        'cherry',
    ]);

    $validator->validate(['apple', 'cherry']);
})->throws(ValidationException::class, 'Value must contain the required item');

it('should match an int contains() value against an item widened to float, as in() does', function () {
    $validator = Validator::isArray()->items(Validator::isFloat())->contains(1);

    expect($validator->validate([1, 2]))->toBe([1.0, 2.0]);
    expect(Validator::isArray()->contains(1.0)->validate([1]))->toBe([1]);
    // Beyond +/-2^53 an int and a float are never equal, even when the float is exact.
    expect(
        Validator::isArray()
            ->contains(2 ** 54)
            ->tryValidate([(float) 2 ** 54])[0],
    )->toBeFalse();
    expect(
        Validator::isArray()
            ->contains((float) 2 ** 54)
            ->tryValidate([2 ** 54])[0],
    )->toBeFalse();
    // Only int and float are bridged: other types still compare strictly.
    expect(Validator::isArray()->contains(1)->tryValidate(['1', true])[0])->toBeFalse();
});

it('should validate array contains value with strict comparison', function () {
    $validator = Validator::isArray()->contains(0);

    // Should find integer 0, not string '0'
    expect($validator->validate([0, 1, 2]))->toBe([0, 1, 2]);
    $validator->validate(['0', 1, 2]);
})->throws(ValidationException::class);

it('should validate array contains item matching validator', function () {
    $validator = Validator::isArray()->contains(Validator::isString()->email());

    expect($validator->validate(['not-email', 'test@example.com', 'also-not-email']))->toBe([
        'not-email',
        'test@example.com',
        'also-not-email',
    ]);

    $validator->validate(['not-email', 'also-not-email']);
})->throws(ValidationException::class, 'Value must contain the required item');

it('should validate array contains item matching complex validator', function () {
    $validator = Validator::isArray()->contains(Validator::isInt()->positive());

    expect($validator->validate([-1, 0, 5, -2]))->toBe([-1, 0, 5, -2]);

    $validator->validate([-1, 0, -2]);
})->throws(ValidationException::class);

it('should clone contains() validators without sharing nested validator state', function () {
    $inner = Validator::isArray()
        ->pipe(fn($value) => [5 => count($value)])
        ->satisfies(static fn($value) => array_is_list($value), 'Inner validator must still see a list')
        ->transform(static fn($value) => implode(',', $value));

    $original = Validator::isArray()->contains($inner);
    $copy = $original->clone();

    $input = [[1], [2]];

    expect($copy->validate($input))->toBe($input);
    expect($original->validate($input))->toBe($input);
});

it('should reject negative item-count constraints during configuration', function () {
    expect(fn() => Validator::isArray()->minItems(-1))
        ->toThrow(InvalidArgumentException::class, 'Minimum item count cannot be negative');
    expect(fn() => Validator::isArray()->maxItems(-1))
        ->toThrow(InvalidArgumentException::class, 'Maximum item count cannot be negative');
});

it('should reuse contains() validators across repeated validations', function () {
    $inner = Validator::isArray()
        ->pipe(fn($value) => [5 => count($value)])
        ->satisfies(static fn($value) => array_is_list($value), 'Inner validator must still see a list')
        ->transform(static fn($value) => implode(',', $value));

    $validator = Validator::isArray()->contains($inner);
    $input = [[1], [2]];

    expect($validator->validate($input))->toBe($input);
    expect($validator->validate($input))->toBe($input);
});

it('should use custom error message for contains', function () {
    $validator = Validator::isArray()->contains('required', 'Array must contain "required"');
    try {
        $validator->validate(['other', 'values']);
        expect(false)->toBe(true); // Should not reach here
    } catch (ValidationException $e) {
        expect($e->getErrors()[0]->getMessage())->toBe('Array must contain "required"');
    }
});

it('should work with contains and item validator together', function () {
    $validator = Validator::isArray()->items(Validator::isString())->contains('banana');

    expect($validator->validate(['apple', 'banana', 'cherry']))->toBe([
        'apple',
        'banana',
        'cherry',
    ]);

    // Should fail item validation first
    $validator->validate(['apple', 123, 'banana']);
})->throws(ValidationException::class);

it('should validate uniqueField passes when all field values are unique', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'name' => Validator::isString()->required(),
        ]))
        ->uniqueField('name');

    $result = $validator->validate([
        ['name' => 'alice'],
        ['name' => 'bob'],
        ['name' => 'charlie'],
    ]);

    expect($result)->toBe([
        ['name' => 'alice'],
        ['name' => 'bob'],
        ['name' => 'charlie'],
    ]);
});

it('should validate uniqueField rejects duplicate field values', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'destination' => Validator::isString()->required(),
        ]))
        ->uniqueField('destination');

    try {
        $validator->validate([
            ['destination' => '/path/a'],
            ['destination' => '/path/b'],
            ['destination' => '/path/a'],
        ]);
        expect(false)->toBe(true);
    } catch (ValidationException $e) {
        $byPath = [];
        foreach ($e->getErrors() as $err) {
            $byPath[$err->getPath()] = $err->getMessage();
        }
        expect($byPath)->toHaveKey('0.destination');
        expect($byPath)->toHaveKey('2.destination');
        expect($byPath['0.destination'])->toContain("'/path/a'");
        expect($byPath['0.destination'])->toContain('index 2');
        expect($byPath['2.destination'])->toContain("'/path/a'");
        expect($byPath['2.destination'])->toContain('index 0');
    }
});

it('should produce correct nested error paths from uniqueField', function () {
    $schema = Validator::isAssociative([
        'symlinks' => Validator::isArray()
            ->items(Validator::isAssociative([
                'source' => Validator::isString()->default('.'),
                'destination' => Validator::isString()->required(),
            ]))
            ->uniqueField('destination')
            ->required(),
    ]);

    try {
        $schema->validate([
            'symlinks' => [
                ['source' => 'a', 'destination' => '/same'],
                ['source' => 'b', 'destination' => '/unique'],
                ['source' => 'c', 'destination' => '/same'],
            ],
        ]);
        expect(false)->toBe(true);
    } catch (ValidationException $e) {
        $errors = $e->getErrors();
        expect($errors)->toHaveCount(2);
        $paths = array_map(fn($err) => $err->getPath(), $errors);
        expect($paths)->toContain('symlinks.0.destination');
        expect($paths)->toContain('symlinks.2.destination');
        expect($errors[0]->getMessage())->toContain("'/same'");
    }
});

it('should report multiple duplicates from uniqueField', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'id' => Validator::isInt()->required(),
        ]))
        ->uniqueField('id');

    try {
        $validator->validate([
            ['id' => 1],
            ['id' => 2],
            ['id' => 1],
            ['id' => 2],
            ['id' => 3],
        ]);
        expect(false)->toBe(true);
    } catch (ValidationException $e) {
        $paths = array_map(fn($err) => $err->getPath(), $e->getErrors());
        expect($paths)->toContain('0.id');
        expect($paths)->toContain('1.id');
        expect($paths)->toContain('2.id');
        expect($paths)->toContain('3.id');
        expect($paths)->not->toContain('4.id');
    }
});

it('should skip null and missing fields in uniqueField', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'tag' => Validator::isString(),
        ]))
        ->uniqueField('tag');

    $result = $validator->validate([
        ['tag' => 'a'],
        ['tag' => null],
        ['tag' => null],
        ['tag' => 'b'],
    ]);

    expect($result)->toHaveCount(4);
});

it('should use custom error message for uniqueField', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'email' => Validator::isString()->required(),
        ]))
        ->uniqueField('email', 'Duplicate email address');

    try {
        $validator->validate([
            ['email' => 'a@b.com'],
            ['email' => 'a@b.com'],
        ]);
        expect(false)->toBe(true);
    } catch (ValidationException $e) {
        $byPath = [];
        foreach ($e->getErrors() as $err) {
            $byPath[$err->getPath()] = $err->getMessage();
        }
        expect($byPath['0.email'])->toBe('Duplicate email address');
        expect($byPath['1.email'])->toBe('Duplicate email address');
    }
});

it('should work with uniqueField on object items', function () {
    $validator = Validator::isArray()->uniqueField('code');

    $items = [
        (object) ['code' => 'X'],
        (object) ['code' => 'Y'],
        (object) ['code' => 'X'],
    ];

    try {
        $validator->validate($items);
        expect(false)->toBe(true);
    } catch (ValidationException $e) {
        $paths = array_map(fn($err) => $err->getPath(), $e->getErrors());
        expect($paths)->toContain('0.code');
        expect($paths)->toContain('2.code');
    }
});

it('should pass uniqueField on empty array', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'name' => Validator::isString()->required(),
        ]))
        ->uniqueField('name');

    expect($validator->validate([]))->toBe([]);
});

it('should mark all occurrences when three or more duplicates exist in uniqueField', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'code' => Validator::isString()->required(),
        ]))
        ->uniqueField('code');

    try {
        $validator->validate([
            ['code' => 'A'],
            ['code' => 'B'],
            ['code' => 'A'],
            ['code' => 'A'],
        ]);
        expect(false)->toBe(true);
    } catch (ValidationException $e) {
        $byPath = [];
        foreach ($e->getErrors() as $err) {
            $byPath[$err->getPath()] = $err->getMessage();
        }
        expect($byPath)->toHaveKey('0.code');
        expect($byPath)->toHaveKey('2.code');
        expect($byPath)->toHaveKey('3.code');
        expect($byPath)->not->toHaveKey('1.code');
        expect($byPath['0.code'])->toContain('indices 2, 3');
        expect($byPath['2.code'])->toContain('indices 0, 3');
        expect($byPath['3.code'])->toContain('indices 0, 2');
    }
});

it('should skip scalar items silently in uniqueField', function () {
    $validator = Validator::isArray()->uniqueField('name');

    expect($validator->validate([1, 'hello', true]))->toBe([1, 'hello', true]);
});

it('should validate uniqueField after filterEmpty reindexes', function () {
    $validator = Validator::isArray()
        ->items(Validator::isAssociative([
            'dest' => Validator::isString()->required(),
        ]))
        ->filterEmpty()
        ->uniqueField('dest');

    try {
        $validator->validate([
            ['dest' => '/a'],
            ['dest' => '/a'],
        ]);
        expect(false)->toBe(true);
    } catch (ValidationException $e) {
        $paths = array_map(fn($err) => $err->getPath(), $e->getErrors());
        expect($paths)->toContain('0.dest');
        expect($paths)->toContain('1.dest');
    }
});

it('should distinguish types strictly in uniqueField', function () {
    $validator = Validator::isArray()->uniqueField('val');

    $result = $validator->validate([
        ['val' => 1],
        ['val' => '1'],
        ['val' => true],
    ]);

    expect($result)->toHaveCount(3);
});

it('should not treat distinct resources as duplicates in uniqueField', function () {
    $a = fopen('php://memory', 'r');
    $b = fopen('php://memory', 'r');
    $closed = fopen('php://memory', 'r');
    fclose($closed);

    [$valid] = Validator::isArray()
        ->uniqueField('handle')
        ->tryValidate([
            ['handle' => $a],
            ['handle' => $b],
            ['handle' => $closed],
        ]);

    expect($valid)->toBeTrue();
});

it('should flag a repeated resource handle as a duplicate in uniqueField', function () {
    $handle = fopen('php://memory', 'r');

    [$valid, , $errors] = Validator::isArray()
        ->uniqueField('handle')
        ->tryValidate([
            ['handle' => $handle],
            ['handle' => fopen('php://memory', 'r')],
            ['handle' => $handle],
        ]);

    expect($valid)->toBeFalse();
    $segments = array_map(static fn($error) => $error->getSegments(), $errors);
    expect($segments)->toBe([[0, 'handle'], [2, 'handle']]);
});

it('should treat values serialize() rejects as unique in uniqueField', function () {
    // An array holding a closure is not an object, so it takes the positional fallback key.
    $closure = static fn() => 1;

    [$valid] = Validator::isArray()
        ->uniqueField('payload')
        ->tryValidate([
            ['payload' => ['fn' => $closure]],
            ['payload' => ['fn' => $closure]],
        ]);

    expect($valid)->toBeTrue();
});

it('should coerce items when items() is called before coerceAll()', function () {
    $validator = Validator::isArray()
        ->items(Validator::isInt())
        ->coerceAll();

    $result = $validator->validate(['1', '2', '3']);
    expect($result)->toBe([1, 2, 3]);
});

it('should coerce items when coerceAll() is called before items()', function () {
    $validator = Validator::isArray()
        ->coerceAll()
        ->items(Validator::isInt());

    $result = $validator->validate(['1', '2', '3']);
    expect($result)->toBe([1, 2, 3]);
});

it('should snapshot item validator on assignment so later mutations do not leak', function () {
    $shared = Validator::isInt()->min(10);
    $arrayValidator = Validator::isArray()->items($shared);

    $shared->min(100);

    $result = $arrayValidator->validate([50]);
    expect($result)->toBe([50]);
});

it('should run items() and filterEmpty() before the pipeline wherever they are chained', function () {
    $validator = Validator::isArray()
        ->pipe(fn(array $list) => array_map(fn(string $s) => $s . 'x', $list))
        ->items(Validator::isString()->pipe('strtoupper'))
        ->filterEmpty();

    // Settings first: ['a', '', 'b'] -> filtered ['a', 'b'] -> items ['A', 'B'] -> pipe.
    // items() after the pipe would give ['AX', 'BX']; full chain order ['AX', 'X', 'BX'].
    expect($validator->validate(['a', '', 'b']))->toBe(['Ax', 'Bx']);
});

it('should report item errors by position in the list filterEmpty() leaves', function () {
    [$valid, , $errors] = Validator::isArray()
        ->filterEmpty()
        ->items(Validator::isInt())
        ->tryValidate(['', 'bad']);

    expect($valid)->toBeFalse();
    expect($errors)->toHaveCount(1);
    expect($errors[0]->getSegments())->toBe([0]);
});
