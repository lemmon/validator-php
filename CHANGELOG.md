# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [0.20.1] - 2026-12-15

### Added

- Every type factory (`isString()`, `isInt()`, `isFloat()`, `isBool()`, `isArray()`,
  `isAssociative()`, `isObject()`, `isInstance()`) takes an optional last `$message` for the
  validator's own type check (`INVALID_TYPE`), as `required()` and the combinators take one for
  theirs: `Validator::isObject($schema, message: 'Request body must be a JSON object')`. The
  constructors accept it too, so a subclass can pass it on. The code and `expected` param are
  unchanged; nested fields and items keep their own messages (#3)

### Changed

- The default `INVALID_TYPE` messages describe the input instead of the PHP type: `isArray()` reports
  "Value must be a list" (was "Value must be an array" or "Value must be an indexed array (list)"),
  `isAssociative()` and `isObject()` report "Value must be an object" (was "Input must be an
  associative array" and "Input must be a stdClass object"), and `isFloat()` reports "Value must be a
  number" and "Value must be a finite number" (was "... a float" and "... a finite float"). Code
  that matches on message text needs updating; codes and `expected` are unchanged (#3)

- `isInt()->coerce()`, `isFloat()->coerce()`, and `isBool()->coerce()` now trim surrounding ASCII
  whitespace (space, tab, newline, carriage return, vertical tab, form feed) before converting a
  string, so form input such as `' 100.50'`, `"42\n"` (as returned by `fgets()`), or `'true '`
  converts instead of failing with `INVALID_TYPE`. A whitespace-only string becomes `null`, like
  `''`. This reverses the 0.20 whitespace rule for `isFloat()` and `isInt()`, which gave a schema no
  way to trim, since `pipe()` runs after the type check. NUL bytes, non-breaking spaces, and inner
  whitespace (`'1 000'`) still fail; a string that fails is left as submitted. `isString()` is
  unchanged (#4)

### Fixed

- `ValidationException::__construct()` now throws `InvalidArgumentException` when an entry is not a
  `ValidationError`. Passing the pre-0.16 list of message strings used to construct without
  complaint and fail later, as an `Error` in whatever read `getErrors()` (#2)

## [0.20.0] - 2026-12-14

### Changed

- **BREAKING:** fluent methods declared on `FieldValidator` (`required()`, `default()`,
  `satisfies()`, `transform()`, `pipe()`, and the rest), `in()`, `items()`, and `filterEmpty()`
  now declare a `static` return type instead of `self`, matching every other fluent method. A
  subclass that overrides one of them with a `self` return type must change it to `static`.
  Every protected member is now marked `@internal`: the supported way to extend a validator is a
  subclass of a concrete validator whose helpers use public methods only, and defining a new
  type by extending `FieldValidator` directly is not supported
- **BREAKING:** `validate()` and `tryValidate()` take only the value. The `$key` and `$input`
  parameters, which set the context handed to rule callables, are removed; schemas and `items()`
  supply that context internally, as before. A call that still passes them throws
  `ArgumentCountError` (`Error` when they are named), instead of PHP silently dropping them and
  running the rules with a `null` `$input`. Validate the container with a schema instead, so its
  fields get their key and parent
- **BREAKING:** `validate()` and `tryValidate()` are `final`. Schemas and `items()` no longer call
  them, so an override would apply at the root but be skipped for the same validator nested as a
  field or item. A subclass that overrides either now fails to load; move the check into
  `satisfies()`
- **BREAKING:** removed the internal `PipelineContext` class and the protected
  `getValidatorType()` hook. A subclass that implements `getValidatorType()` keeps working, since
  the method is simply no longer called, unless it marks the method `#[\Override]`: that now fails
  when the class loads. Remove the obsolete method
- **BREAKING:** `INVALID_TYPE` reports `expected` from a closed set: `isArray()` now reports `list`
  (was `array` for a non-array and `indexed_array` for a non-list array), `isAssociative()` reports
  `map` (was `associative_array`), and `isObject()` reports `object` (was `stdClass`). `string`,
  `int`, `float`, `bool`, and the `isInstance()` class name are unchanged
- **BREAKING:** `positive()` and `negative()` are now aliases of `gt(0)` and `lt(0)` and report
  `GREATER_THAN` / `LESS_THAN` with `threshold: 0`, matching how `nonNegative()` and
  `nonPositive()` already reported `gte(0)` / `lte(0)`. `ValidationCode::POSITIVE` and
  `ValidationCode::NEGATIVE` are removed; match on `GREATER_THAN` / `LESS_THAN` instead
- **BREAKING:** `ValidationError::jsonSerialize()` now includes `segments`, the exact path list
  (integer indices as numbers, and an integer outside JavaScript's safe range, ±(2^53 − 1), as a string so JavaScript
  cannot round it): `{path, segments, code, message, params}`. A client that compares
  the whole error object, or rejects unknown fields, needs updating
- **BREAKING:** `StringValidator::coerce()` now converts integers only. Booleans and floats are left
  unchanged and fail with `INVALID_TYPE`: `false` used to become `''` and pass `required()`, and a
  float rendered through PHP's `precision` ini setting. If your input really carries them, convert
  them to strings before validation
- **BREAKING:** `FloatValidator` now rejects `NAN`, `INF`, and `-INF` with `INVALID_TYPE`
  (`expected: float`), with or without `coerce()`. This covers external input that overflows, such
  as the string `'1e309'` under `coerce()` (which now stays unconverted, so a failed
  `tryValidate()` returns the submitted string) and `json_decode('1e309')`. The check covers the
  input; a `pipe()` step that produces a non-finite float throws (see `pipe()` below), so a
  `satisfies(fn($v) => is_finite($v))` is needed only after a `transform()` step that can overflow
- **BREAKING:** `FloatValidator::coerce()` now rejects numeric strings with leading or trailing
  whitespace (`' 1.5 '`), matching `IntValidator::coerce()`. Trim the raw input first if it may
  carry whitespace
- **BREAKING:** `IntValidator::coerce()` no longer accepts an integer string with a trailing newline
  (`"5\n"`, as returned by `fgets()` or `file()`), which slipped past the whitespace rule that
  already rejected `' 5'`. Trim the raw input first if it may carry whitespace
- **BREAKING:** `BoolValidator::coerce()` no longer converts floats; only strings and the integers
  `1` and `0` are converted. Floats went through their string form, which depended on the
  `precision` ini setting (`0.999999999999999` became `true`), and no other validator coerces
  floats into another type. Send `1`/`0` or `true`/`false` instead of `1.0`/`0.0`
- **BREAKING:** `ArrayValidator::coerce()` now reindexes only arrays whose keys are all integers
  (sparse lists such as `[0 => 'a', 2 => 'c']`). An array with any non-numeric string key fails
  with `INVALID_TYPE` (`expected: list`) instead of silently losing its keys. Numeric-string
  keys are stored by PHP as integers, so a map keyed by numeric IDs is still reindexed; validate
  such maps with `isAssociative()`. If you relied on
  flattening a map, pass `array_values($input)` explicitly
- **BREAKING:** `Validator::isAssociative()` and `Validator::isObject()` now throw
  `InvalidArgumentException` when two fields resolve to the same output key (two `outputKey()`
  targets, or an `outputKey()` that names another field's input key). The later field used to
  overwrite the earlier one silently. Give each field a distinct output key
- **BREAKING:** `passthrough()` no longer copies an input key that names one of the schema's output
  keys. With `'service_id' => ...->outputKey('service')`, an input `service` was copied unvalidated
  into the `service` slot whenever `service_id` was absent; it is now dropped
- **BREAKING:** `pipe()` now enforces the same type. Each step must return the same kind of value
  it received (string, int, float, bool, array, or object), or `null`. A float step's int result
  (`max($v, 0)`) is widened back to float; an int step's float result (`$n / 2`, `round()`,
  overflow) is a type change. A step that changes the type throws `LogicException` out of `validate()` and `tryValidate()`: it is
  a bug in the schema, not in the input. `Validator::isInt()->pipe('strval')` used to return
  `'5'`; move such a step to `transform()`. A step whose result depends on the input
  (`base64_decode($s, true)` returning `false` on bad input) now throws on that input, so validate
  it first (`base64()`). `clampToRange()` on a float now returns a float bound (`100.0`, not
  `100`), and its value is typed like the other numeric rules. `clampToRange()` with a float bound
  now throws `LogicException` whenever it receives an int, in range or not, since a clamped int
  would come back as that float; use integer bounds on `isInt()`. Likewise a float step that turns
  a finite float into `NAN` or `INF` (`pipe('sqrt')` on `-1.0`, `pipe('log')` on `0.0`, or
  overflow) throws `LogicException`, so a float chain stays finite the way an int chain stays int;
  bound the value before the step, or produce a non-finite value in `transform()`
- **BREAKING:** `pipe()` no longer drops string keys. A step that receives a list is reindexed
  only when it returns an array whose keys are all integers. A non-empty list that comes back with
  a string key throws `LogicException`: the same step on numeric data would lose its keys, so
  build maps in `transform()`; on `isArray()` an empty list throws too, until a `transform()` step, since `[]` there is a list.
  `isAssociative()` and `isObject()` never reindex, so a map emptied by a
  `transform()` keeps the keys a later `pipe()` adds. Every other validator decides by what each
  step receives, not by its own type, so a list passing through a combinator's `pipe()`
  (`Validator::anyOf([...])->pipe('array_filter')`) is reindexed too
- **BREAKING:** a rule given a value of the wrong type (a built-in rule or a typed `satisfies()`
  callable after a `transform()` that changed the type) now throws `TypeError` instead of failing
  with `INVALID_TYPE` and the `actual` param. `INVALID_TYPE` now only reports the validator's own
  type check and always carries `expected`. Fix the schema so each rule receives the type it
  declares; a `transform()` that can fail on bad input (`createFromFormat()` returning `false`)
  must come after the rule that rejects that input (`date()`)
- **BREAKING:** numeric rules (`min()`, `max()`, `between()`, `gt()`, `gte()`, `lt()`, `lte()`,
  `multipleOf()`, `clampToRange()`) throw `InvalidArgumentException` for a `NAN` or `INF` bound or
  divisor. `NAN` compares false with everything, so `clampToRange(NAN, 10)` passed its min/max
  check and then left values below 10 unchanged
- **BREAKING:** `contains(validator)` no longer counts a `null` item, or an item the operand turns
  into `null` (`''` under `isInt()->coerce()`), as a match. The operand skipped `null`, so
  `contains(Validator::isString()->email())` accepted `[null]` unless the operand was `required()`
- `contains($value)` now matches an int and a float of the same value, as `in()` and `const()`
  do: `isArray()->items(Validator::isFloat())->contains(1)` widened `[1]` to `[1.0]` and then
  rejected it. Other types are still compared strictly
- Updated the Composer and npm development dependencies (Mago 1.64, PHPStan 2.4, Pest 4.7,
  Prettier 3.10, lint-staged 17.6) and raised their constraint floors to the tested minors;
  updated the CI workflow to `actions/checkout` v7, `actions/setup-node` v7, and `actions/cache` v6

### Fixed

- `ValidationError` built from a path list with gaps in its keys (`[2 => 'a', 5 => 'b']`) no
  longer serializes `segments` as a JSON object; the segments are reindexed into a list
- `uuid()`, `time()`, `hex()`, and `base64()` no longer accept a value with a trailing newline
  (`"ff\n"`); their patterns let `$` match before a final newline
- `Validator::isObject()->coerce()->passthrough()` no longer crashes with an uncaught `Error` when
  an undeclared input key starts with a NUL byte (possible in decoded JSON such as
  `{"\u0000x": 1}`); such a key cannot be a property name and is dropped
- `date()` and `datetime()` now parse in UTC, so whether a value is accepted no longer depends on
  the server's default time zone; a wall-clock time inside a DST gap (`2024-03-31T02:30:00` under
  `Europe/Bratislava`) was rejected. A zone in the format or the input still applies
- `date()` and `datetime()` no longer fill fields their format omits from the current date and
  time: `date('Y-m')` rejected `2026-02` on the 29th–31st of any month, as the day rolled February
  into March. Omitted fields are now reset to the Unix epoch, so the answer is the same every day;
  `date('m-d')` now always rejects `02-29`, since 1970 is not a leap year
- `date()` and `datetime()` now fail with `DATE` / `DATETIME` on a string containing a NUL byte
  instead of letting a `ValueError` from `DateTime::createFromFormat()` escape `validate()` and
  `tryValidate()`
- `Validator::isObject()` no longer crashes with an uncaught `Error` when a schema field names a
  private, protected, or uninitialized typed property of a `stdClass` subclass; like `strict()`,
  `passthrough()`, and `isAssociative()`, it reads initialized public properties only

### Documentation

- Corrected documentation that described behavior the library does not have. These corrections
  changed no code; the docs now state what the code did at the time:
  - `nullifyEmpty()` is a pipeline step that runs after the type check, so it cannot rescue `''` on
    numeric or boolean validators; `coerce()` alone is what makes those form-safe
  - rules are skipped for `null`, so "required when" rules belong on the enclosing schema; the
    examples that put them on the field (where they never ran) are rewritten
  - `$input` in rule callables is the immediate parent container (after its own coercion and
    `filterEmpty()`) with raw sibling values, not the validated root payload
  - a schema-less `isAssociative()` / `isObject()` returns an empty container unless
    `passthrough()` is used
  - validators used as operands (`satisfies()`, combinators, `contains()`) are pass/fail checks
    and never change the output; `required()` on an operand does not make the outer value required
  - `default()` values are returned as given and are not run through a nested schema
  - built-in function names cannot be used directly as `satisfies()` rules (`ArgumentCountError`)
- Added a coercion reference (accepted input and conversions per validator), the complete
  `INVALID_TYPE` `expected` vocabulary, and notes on `url()` accepting any scheme and on
  item error paths after `filterEmpty()`
- Replaced the subclassing guide with a factory-function pattern plus a narrowly scoped subclass
  example that uses the public API only; removed the non-functional async example
- Rewrote `ROADMAP.md` as a phased path to v1.0 with explicit exit criteria

## [0.19.0] - 2026-11-15

### Removed

- **BREAKING:** removed the deprecated aliases. Each was a thin wrapper, so migrating is a rename
  with identical behavior, apart from the one default message noted below:

  | Removed                                  | Use instead                               |
  | ---------------------------------------- | ----------------------------------------- |
  | `->addValidation($fn, $message)`         | `->satisfies($fn, $message)`              |
  | `->allOf([...], $message)` (instance)    | `->satisfiesAll([...], $message)`         |
  | `->anyOf([...], $message)` (instance)    | `->satisfiesAny([...], $message)`         |
  | `->not($validator, $message)` (instance) | `->satisfiesNone([$validator], $message)` |
  | `->oneOf([...], $message)`               | `->in([...], $message)`                   |

  The static combinators `Validator::allOf()`, `Validator::anyOf()`, and `Validator::not()` are
  unchanged. Instance `not()` without a message reported
  `Value must not satisfy the validation rule`; `satisfiesNone()` reports
  `Value must not satisfy any of the validation rules`. The error code (`NONE_OF`) is the same, so
  only code matching on the message text is affected; pass the old message explicitly to keep it

## [0.18.0] - 2026-10-06

### Added

- `strict(?string $message = null)` on `AssociativeValidator` and `ObjectValidator` rejects input
  keys that are not declared in the schema, completing the strip (default) / `passthrough()` /
  `strict()` trio. Each undeclared key fails with the new `ValidationCode::UNRECOGNIZED_KEY` at its
  exact path (params: `key`, usable as a `{key}` message placeholder), aggregated with the schema
  field errors. Fields remapped with `outputKey()` are known by their input name. `strict()` applies
  to its own level only, and it is mutually exclusive with `passthrough()` (the last call wins)
- `Validator::isInstance(string $className)` and the new `InstanceValidator` validate that a value
  is an instance of a class, interface, or enum (`instanceof`, so subclasses and implementations
  pass); the instance is returned unchanged. A wrong value fails with `INVALID_TYPE` (params:
  `expected`, the class name). An unknown class name throws `InvalidArgumentException` immediately.
  `coerce()` applies only the form-safe `''` -> `null` rule

### Fixed

- `AssociativeValidator::coerce()` now converts a `stdClass` (or subclass) using its public
  properties only. Previously an `(array)` cast exposed a subclass's private and protected
  properties under NUL-mangled keys, which `passthrough()` then copied into the output
- `uniqueField()` no longer reports distinct resource handles as duplicates. `serialize()` maps
  every resource to the same value, so resources (open or closed) are now compared by identity:
  the same handle repeated is still a duplicate

## [0.17.0] - 2026-07-25

### Added

- Exact structured-error path segments. `ValidationError::getSegments()` returns the source-of-truth
  `int|string` segment list, while `getPath()` keeps the convenient dotted view.
  `ValidationError::__construct()` and `ValidationException::getErrors()` now also accept segment
  lists, allowing literal dotted or empty keys and integer indices to be addressed without ambiguity

### Changed

- Declared the existing `ext-mbstring` runtime requirement in Composer metadata and documented it in
  the installation and contributor guides
- **BREAKING:** `FloatValidator` now rejects numeric strings unless `coerce()` is enabled.
  Integers remain accepted and widen to float — the one conversion PHP's own `strict_types` mode
  permits, and the only way JSON can represent a whole number — except beyond +/-2^53, where not
  every integer has an exact float representation; those are rejected instead of silently
  corrupted into a different, nearby integer's float. The same +/-2^53 bound applies on the
  `coerce()` path too, both to a raw int input and to an integer-form numeric string (e.g.
  `"9007199254740993"`); a decimal or scientific-notation string isn't affected
- **BREAKING:** `IntValidator::coerce()` now accepts only strings representing integers, including
  zero-padded ones (`"08"`). Decimal strings, scientific notation, and out-of-range integers are
  rejected instead of being truncated or clamped by an `(int)` cast
- **BREAKING:** `AssociativeValidator` now rejects non-empty lists, and its coercion accepts only
  `stdClass` objects. The empty array remains valid because PHP uses it for both empty lists and empty
  maps
- **BREAKING:** `ObjectValidator` now validates `stdClass` specifically and only coerces associative
  arrays (including the ambiguous empty array). Arbitrary objects and non-empty lists are rejected
- **BREAKING:** removed the unused `PipelineType` enum and type field from the internal pipeline step;
  validation and transformation steps already share identical execution behavior
- Invalid built-in constraint configuration now throws `InvalidArgumentException` immediately:
  negative string lengths or array item counts, reversed `between()` bounds, a zero
  `multipleOf()` divisor, and malformed regular expressions
- Updated the Composer and npm development dependency locks, raised PHPStan from level 8 to `max`,
  updated the GitHub-maintained workflow actions, and expanded CI from PHP 8.3 only to PHP 8.3, 8.4,
  and 8.5 with the complete Composer/Prettier check
- **BREAKING:** the errors element of the `tryValidate()` tuple is now an empty list `[]` on success (previously `null`), so consumers can iterate or count the errors without a null-guard. Code that detected success via `$errors === null` should check `$valid` (or `$errors === []`) instead; `$valid` remains the canonical success signal
- **BREAKING:** with `coerce()` enabled, an empty string `''` now coerces to `null` for `ArrayValidator`, `AssociativeValidator`, and `ObjectValidator` (previously `[]`, `[]`, and an empty `stdClass` respectively), aligning the container types with the scalar validators' form-safe rule that an empty input means "no value provided". This makes `required()` reject unfilled container fields and lets `default()` apply; previously an unfilled field silently produced an empty container, bypassing both. As a consequence, `''` no longer runs a schema against an empty container, so schema field defaults are no longer populated from an empty input. To keep the old output shape, opt in explicitly per type: `->default([])` for `isArray()` and `isAssociative()`, and `->defaultUsing(static fn() => new \stdClass())` for `isObject()` (a fresh instance per run; a shared `default(new \stdClass())` instance would leak state across validations). Note the default is returned as-is — the schema does not run on it — so code that relied on `''` producing a container populated with schema field defaults must put the fully populated structure in the default itself. `StringValidator` is unchanged: `''` remains a legitimate string value; use `nullifyEmpty()` to treat it as absent

### Fixed

- `multipleOf()` no longer leaks `DivisionByZeroError` for a zero divisor and now treats negative
  divisors as their positive mathematical equivalent
- Invalid `pattern()`/`regex()` configuration no longer emits a PHP warning before failing
- A rule's own argument-type mismatch is now caught at the exact point it's invoked, so a preceding
  `transform()` that hands a built-in constraint (or a typed `satisfies()` callable) a value of the
  wrong type fails validation with an `INVALID_TYPE` error (params: `actual`) instead of leaking a
  `TypeError` past `tryValidate()`/`validate()`. Only a genuine argument-type mismatch on the rule's
  first (value) parameter is treated this way; a `TypeError` raised from inside a rule's own body
  (a bug unrelated to the value it was given), a mismatch on the rule's own _return_ type (e.g. a
  `: bool` rule that returns something else), a type mismatch on a rule's other parameters (a badly
  typed `$key`/`$input` in a `satisfies()` callable), or an `ArgumentCountError` from a rule
  declaring more required parameters than it's called with, all still propagate normally
- `in()` and `const()` now treat an int and a float of the same numeric value as equal, matching the
  int -> float widening `isFloat()` already applies. Previously `isFloat()->in([1, 2, 3])` or
  `isFloat()->const(1)` rejected the widened `1.0` because it no longer strictly equalled the `int`
  literal in the allowed set. The comparison only equates values within +/-2^53, so it can't
  false-positive between two distinct large ints that happen to widen to the same float (e.g.
  `PHP_INT_MAX` and `PHP_INT_MAX - 1`)
- `port()` now declares a native `int` parameter type like every other built-in constraint, so a
  preceding `transform()` that changes the value's type reports `INVALID_TYPE` instead of the
  misleading `PORT` code

## [0.16.0] - 2026-07-06

### Added

- Structured error model. Validation errors are now a flat list of new `ValidationError` value objects, each with `getPath()` (dotted, `''` at root), `getCode()` (a stable code from the new `ValidationCode` catalog, e.g. `STRING_TOO_SHORT`, `INVALID_TYPE`, `REQUIRED`), `getMessage()`, and `getParams()` (e.g. `['min' => 5]`). `ValidationError` is `JsonSerializable` (`{path, code, message, params}`), so `json_encode($e->getErrors())` is API-ready — malformed UTF-8 param keys are normalized, and a param value that cannot be encoded (a resource, `NAN`/`INF`, or an object whose `jsonSerialize()` throws) renders as `(complex value)` rather than failing serialization. All built-in validators now emit codes and params; messages support `{name}` placeholder substitution from params
- `ValidationException::getErrors(?string $path = null)` filters to a single field: with no argument it returns every error; with a path it returns errors at that path and everything nested beneath it (`getErrors('')` returns only root-level errors; the segment-aware match means `getErrors('name')` won't catch `name_full`)
- `satisfies()` accepts two optional trailing arguments: `?string $code` (defaults to `CUSTOM`) and `array $params` for structured error codes and message placeholders on custom rules
- `enum()` on `FieldValidator` now accepts PHP `UnitEnum` (non-backed enums): the value must be an instance of the enum or a string equal to one of the case names; `BackedEnum` behavior is unchanged (int or string backed values via `tryFrom()`)

### Changed

- **BREAKING:** the third element of the `tryValidate()` tuple is now a flat list of `ValidationError` objects (previously a nested array of message strings)
- **BREAKING:** `ValidationException::getErrors()` now returns a flat list of `ValidationError` objects (previously a nested array of message strings) and accepts an optional `$path` filter. The legacy nested-array view has been removed
- **BREAKING:** removed `ValidationException::getFlattenedErrors()` and the static `ValidationException::flattenErrors()`. They are superseded by `getErrors()`, whose `ValidationError` entries are `JsonSerializable`; `json_encode($e->getErrors())` produces an equivalent (richer) API payload
- **BREAKING:** root-level errors use an empty-string path `''` (previously the flattened view used a `'_root'` sentinel); there is now a single error model with one root representation
- **BREAKING:** the `ValidationException` message is now a JSON dump of the structured errors (`[{path, code, message, params}]`) rather than the nested message tree
- **BREAKING:** `ValidationException::__construct()` now takes a list of `ValidationError` objects instead of a raw error array (affects only code that constructs the exception directly)

- Internal refactor (no public API or behavior change): `Validator::allOf()`, `anyOf()`, and `not()` now build on a new concrete `MixedValidator` base instead of repeating an inline anonymous class; validator pipeline steps are now a typed `PipelineStep` value object (internal) instead of an associative array, simplifying `FieldValidator::__clone()`
- Internal refactor (no public API or behavior change): the `transform()`/`pipe()` type context now lives in a per-run `PipelineContext` object created in `tryValidate()` instead of a mutable `currentType` property on the validator; pipeline operations are now stateless static closures, so cloning no longer rebinds them and validator instances hold no transient state during a run (safe for reuse and reentrancy)

## [0.15.0] - 2026-04-15

### Fixed

- `BoolValidator::coerce()` no longer string-casts non-scalar values (arrays triggered `E_WARNING`, objects without `__toString` threw `Error`); non-scalars are passed through to type validation, which raises `ValidationException` as for other invalid types
- `coerceAll()` no longer calls `coerce()` on schema field validators in place (which leaked coercion to every other schema reusing the same `FieldValidator` instance); `coerceAll()` now replaces each field with a clone that has coercion enabled
- `coerceAll()` is now recursive: nested `AssociativeValidator`, `ObjectValidator`, and `ArrayValidator` (with item validators) all propagate coercion to their children; previously only top-level schema fields were coerced
- `FieldValidator::__clone()` skips `Closure::bindTo()` for static closures (for example from `in()`), avoiding PHP warnings when cloning such validators; pipeline steps now carry a `bindable` flag set at insertion time so cloning no longer needs `ReflectionFunction`
- `satisfies()`, `satisfiesAll()`, `satisfiesAny()`, `satisfiesNone()`, and `ArrayValidator::contains()` now clone any `FieldValidator` operand at capture time and rebuild those operands when the outer validator is cloned, so later mutations or clone-local pipeline state do not leak across validator instances
- `FieldValidator::tryValidate()` now resets transient type-tracking before and after every validation run, so validators that use `transform()`/`pipe()` remain repeatable across multiple calls and clones do not inherit stale runtime state
- `default()` no longer deep-copies object values; object defaults are returned as-is (shared by handle). Use `defaultUsing()` when each validation run needs a fresh object instance
- `Base64Variant::UrlSafe` now strictly validates URL-safe characters (`-_`) only; previously it was identical to `Base64Variant::Any` (accepted both standard and URL-safe)

### Added

- `defaultUsing(callable $factory)` on `FieldValidator`: invokes the factory whenever validation resolves to null, providing a fresh default per validation run; intended for mutable domain objects or other defaults that should not be shared across validations or clones
- `passthrough()` on `AssociativeValidator` and `ObjectValidator`: copy undeclared keys or public properties from the input to the validated output without validating them; declared schema fields are still validated; values already written from the schema (including `outputKey` targets) are not overwritten by passthrough

## [0.14.0] - 2026-03-23

### Added

- `uniqueField(string $fieldName, ?string $message = null)` on `ArrayValidator` for cross-item uniqueness validation of a nested field; convenience wrapper around `satisfies()` that produces field-level error paths by structuring errors as `[index => [fieldName => [message]]]`; all members of a duplicate group receive errors (e.g., both `symlinks.0.destination` and `symlinks.2.destination`); skips items where the field is null or missing; works with both associative arrays and objects; uses strict comparison via `serialize()` to distinguish types

### Fixed

- **CRITICAL BUG**: Fixed `default()` and `required()` interaction — `required()` was rejecting null values before `default()` had a chance to provide a fallback
  - **Issue**: Chaining `->default($value)->required()` always threw "Value is required" for null inputs because `required` checked for null before `default` was applied
  - **Root Cause**: `tryValidate()` had a scattered, multi-branch architecture with `default` and `required` checks duplicated across 5+ locations (early returns, pre-pipeline, mid-loop, post-loop), making the interaction order unpredictable
  - **Fix**: Simplified `tryValidate()` to a clean linear 5-step flow: coerce, type check, pipeline, default, required
  - **Impact**: `default()` and `required()` now work cooperatively — `default()` is the last-resort fallback for null, `required()` only fails if the value is still null after default
  - **Real-World Benefit**: Enables patterns like `->pipe(fn($x) => null)->default($fallback)->required()` where a pipeline step intentionally nullifies a value and `default()` catches it before `required()` enforces presence

### Changed

- **Simplified `tryValidate()` pipeline architecture** — reduced from 67 lines with 5+ branch points to 33 lines with a linear flow
  - Removed 2 duplicated early returns for null + no-pipeline + not-required
  - Removed mid-loop `default()` and `required()` checks (were duplicating post-loop logic)
  - `default()` now applies in exactly one place: after the pipeline, as the last-resort fallback
  - `required()` now checks in exactly one place: at the very end, after default has had its chance
  - Pipeline always runs fully without mid-step bailouts
  - Validation flow is now: **coerce -> type check -> pipeline -> default -> required**

## [0.13.0] - 2026-03-06

### Added

- `enum(class-string<\BackedEnum> $enumClass, ?string $message = null)` on `FieldValidator` for PHP BackedEnum validation; restricts the value to one of the enum's backed cases (int or string); available on all validator types; use `enum(StatusEnum::class)` instead of `in(array_map(fn($e) => $e->value, StatusEnum::cases()))`
- `const(mixed $value, ?string $message = null)` on `FieldValidator` for single-value validation; restricts the value to exactly one allowed constant using strict comparison (`===`); available on all validator types; use `const('active')` instead of `in(['active'])` for clearer intent
- `outputKey(string $key)` on `FieldValidator` for schema fields: output validated values under a different key than the input field (e.g. input `service_id` -> output `service` after transform); works with `Validator::isAssociative()` and `Validator::isObject()`
- GitHub Actions CI: lint, platform-check, static analysis, tests on PHP 8.3

### Changed

- Applied Mago formatting and new linter rules across the codebase (readable-literal, no-isset); updated mago.toml (print-width 120, preserve-breaking-\* options)
- Renamed `composer fix` script to `composer format` for Mago formatting
- Mago now a dev dependency (carthage-software/mago) instead of global installation
- Added `config.platform.php: "8.3.0"` so dependency resolution targets PHP 8.3; `composer update`/`install` will not add packages requiring PHP above 8.3
- Added `composer platform-check` script to verify platform requirements

## [0.12.0] - 2026-01-24

### Changed

- **BREAKING**: `transform()` now skips `null` values by default (was executing on null)
  - **Rationale**: Most type conversions don't need null handling, making this safer and more efficient by default
  - **Migration**: Use `transform($fn, skipNull: false)` if you need to process null values (e.g., `transform(fn($v) => $v ?? 'fallback', skipNull: false)`)
  - **Impact**: Existing code that relied on `transform()` executing on null will need to explicitly set `skipNull: false`
  - **Real-World Benefit**: Prevents errors when null values reach type conversions like `DateTime::createFromFormat()`, `explode()`, `strlen()`, etc.

### Added

- `notEmpty()` convenience method for `StringValidator` and `ArrayValidator` to reject empty strings/arrays
- `between()` shorthand for string length and numeric range constraints with unified error messages
- `in()` alias for `oneOf()` on primitive validators for clearer allowed-value validation
- `transform()` method now accepts optional `$skipNull` parameter (default: `true`) to configure null handling

### Deprecated

- `oneOf()` in favor of `in()` (alias retained for backward compatibility)

### Documentation

- Clarified fail-fast behavior per field and schema-level error aggregation in guides and examples
- Updated transformation documentation to reflect new null handling behavior

## [0.11.2] - 2026-01-05

### Fixed

- **CRITICAL BUG**: Fixed array validator error handling to preserve array indices in flattened error messages
  - **Issue**: Array item validation errors lost array index information, showing paths like `symlinks.destination` instead of `symlinks.0.destination`
  - **Root Cause**: `ArrayValidator` used `validate()` which threw immediately on first error, losing index context and preventing error collection
  - **Fix**: Changed to use `tryValidate()` for all items, collecting errors with proper indexing (similar to `AssociativeValidator` behavior)
  - **Impact**: Flattened error messages now correctly identify which array item has validation errors (e.g., `symlinks.0.destination`, `symlinks.2.destination`)
  - **Behavior**: All array item errors are now collected (not just the first), and indices are preserved in error paths
  - **Real-World Benefit**: API error responses and form validation can now accurately pinpoint which array element failed validation

## [0.11.1] - 2025-12-28

### Fixed

- **CRITICAL BUG**: Fixed null handling for transformation methods to match documented behavior
  - **Issue**: `pipe()` transformations (like `trim()`) were executing on `null` values, causing `TypeError` exceptions
  - **Root Cause**: All transformations were executing on null, but `pipe()` transformations are type-preserving and expect specific types
  - **Fix**: Implemented `skipNull` flag in pipeline structure - `pipe()` now skips null (type-preserving, expects specific type), `transform()` executes on null (can handle null and change types)
  - **Impact**: `pipe()` transformations correctly skip null values, preventing errors with functions like `trim()` that don't accept null
  - **Behavior**: `transform()` continues to execute on null as designed (can transform null to other values/types)
  - **Clone Support**: Updated `__clone()` method to preserve `skipNull` flag when cloning validators
  - **Real-World Benefit**: Form validation with optional fields using `pipe(trim(...))` now works correctly without errors

### Documentation

- Clarified null handling differences between `pipe()` and `transform()` in transformation guidance.

## [0.11.0] - 2025-12-11

### Added

- `getFlattenedErrors()` method on `ValidationException` returning a flattened list of errors suitable for API consumption. Each error entry contains `path` (field path with `'_root'` for root-level errors) and `message` (error message). Supports nested structures, array items, and maintains consistent path notation.
- `ValidationException::flattenErrors()` static method for flattening errors from `tryValidate()` results without needing to catch exceptions. Returns empty array when passed `null`.

## [0.10.0] - 2025-12-10

### Added

- Numeric comparison helpers (`gt`, `gte`, `lt`, `lte`), non-negative/non-positive validators, and `clampToRange(min, max)` transformation for numeric validators.
- String format validators: `hostname()`, `time()`, `base64()`, `hex()`, `domain()`, and `regex()` alias method for `pattern()` on `StringValidator`.
- `port()` method for `IntValidator` to validate port numbers (1-65535) as numeric constraints.
- Enum-based variant flags: `IpVersion` enum for IP address validation, `Base64Variant` enum for Base64 validation, and `UuidVariant` enum for UUID validation.
- UUID version 7 support in `UuidVariant` enum (Unix timestamp-based, sortable).
- Array length constraints: `minItems()` and `maxItems()` methods for `ArrayValidator` to validate array size.
- Array contains validation: `contains()` method for `ArrayValidator` supporting both specific value matching and validator-based item matching.
- Comprehensive documentation clarifying library philosophy: focus on core validation principles over exhaustive validator coverage, with external libraries encouraged for advanced/specialized validators.

### Changed

- **BREAKING**: Refactored `ip()` method to use `IpVersion` enum flag instead of separate `ipv4()`/`ipv6()` methods. Use `ip(IpVersion::IPv4)` or `ip(IpVersion::IPv6)` for version-specific validation. Enum flag comes first, message parameter last.
- **BREAKING**: Refactored `base64()` method to use `Base64Variant` enum flag. Use `base64(Base64Variant::UrlSafe)` for URL-safe Base64 validation or `base64(Base64Variant::Any)` to accept both variants. Enum flag comes first, message parameter last.
- **BREAKING**: Refactored `uuid()` method to use `UuidVariant` enum flag. Use `uuid(UuidVariant::V1)` through `uuid(UuidVariant::V7)` for version-specific validation, or `uuid(UuidVariant::Any)` (default) to accept all versions (1-7). Enum flag comes first, message parameter last.
- Enhanced documentation to clarify library philosophy: primary focus on core validation principles rather than implementing every possible validator. External libraries are strongly encouraged for advanced, specialized, or frequently-evolving validators.
- Added `declare(strict_types=1);` across the codebase for stricter type enforcement and clearer errors.
- Replaced php-cs-fixer with Mago for linting/formatting; scripts now map `composer lint`/`composer fix` to Mago.

## [0.9.0] - 2025-11-18

### Added

- **Validator cloning**: Added `clone()` support to all validators for safe reuse of prebuilt pipelines without shared state. Pipelines are rebound to the cloned instance and nested schemas/item validators deep-clone to avoid cross-contamination between validators.

## [0.8.0] - 2025-11-06

### Changed

- Migrated all runtime classes to the `Lemmon\Validator` namespace and aligned documentation/examples with the new structure.

## [0.7.0] - 2025-10-19

### Added

- **Type-Safe Pipeline Architecture**: Enhanced internal architecture with `PipelineType` enum for improved developer experience
  - **IDE Autocomplete Support**: `PipelineType::VALIDATION` and `PipelineType::TRANSFORMATION` with full IDE integration
  - **Refactoring Safety**: No more magic strings - IDE handles all references automatically during refactoring
  - **Self-Documenting Code**: Clear intent with documented enum cases explaining validation vs transformation behavior
  - **Future Extensibility**: Easy to add new pipeline types (e.g., `CONDITIONAL`, `ASYNC`) with type safety
  - **Zero Runtime Cost**: Enums compile to same string values with no performance impact
  - **Perfect Static Analysis**: PHPStan level max compliance with proper type annotations
- **Smart Null Handling**: Revolutionary null handling system that makes validation intuitive and order-independent
  - **Intelligent Null Processing**: Validations automatically skip `null` values unless field is marked as `required()`
  - **Order Independence**: `->email()->required()` and `->required()->email()` both work identically with `null` inputs
  - **Transformation Consistency**: Transformations (`pipe()`, `transform()`, `nullifyEmpty()`) always execute, even on `null` values
  - **Global Required Flag**: `required()` works as a global flag (like `coerce()`), not a pipeline step
  - **Smart Default Application**: Default values applied after pipeline execution if final result is `null`
  - **Real-World Benefit**: Eliminates confusing execution order dependencies - write validation chains naturally
  - **Backward Compatible**: All existing code works unchanged with the full suite
- **Unified Pipeline Architecture**: Revolutionary single pipeline design that maintains conceptual clarity while optimizing execution
  - **Hybrid Execution Model**: Pure validations (like `email()`, `minLength()`) collect all errors for better UX, while transformations (like `required()`, `pipe()`) fail fast for correct behavior
  - **Execution Order Guarantee**: All methods execute in the exact order written in the fluent chain - `->email()->required()->pipe('trim')` works exactly as expected
  - **Conceptual Simplicity**: From developer perspective, there's one pipeline where callbacks do whatever they need (validate, transform, or both)
  - **Performance Optimized**: Error collection only where beneficial, fail-fast where appropriate
  - **Backward Compatible**: All existing code works unchanged across the full suite
  - **Internal Architecture**: Maintains separate `$validations` (error collection) and `$pipeline` (transformations) arrays for optimal execution
- **New `satisfies*` API**: Enhanced instance logical combinators for improved API consistency and flexibility
  - `satisfiesAny(array $validations, ?string $message = null)` - Validates that value passes ANY of the provided validators or callables
  - `satisfiesAll(array $validations, ?string $message = null)` - Validates that value passes ALL of the provided validators or callables
  - `satisfiesNone(array $validations, ?string $message = null)` - Validates that value satisfies NONE of the provided validators or callables
  - **Enhanced `satisfies()` Method**: Now accepts `callable|FieldValidator` instances for maximum flexibility
  - **Backward Compatibility**: Deprecated `anyOf()`, `allOf()`, `not()` instance methods maintained as aliases
  - **API Clarity**: Eliminates confusion between static `Validator::anyOf()` and instance `$validator->anyOf()` methods
  - Updated test metrics to reflect expanded coverage
- **Refactored `oneOf()` to `OneOfTrait`**: Improved type safety and execution order consistency
  - **Type Safety**: `oneOf()` now only available on primitive validators (`StringValidator`, `IntValidator`, `FloatValidator`, `BoolValidator`)
  - **Execution Order**: `oneOf()` now implemented as transformation, respecting fluent API chain position
  - **Logical Consistency**: Removed from complex types (`ArrayValidator`, `ObjectValidator`) where it doesn't make semantic sense
  - **Breaking Change**: `ArrayValidator` and `ObjectValidator` no longer have `oneOf()` method
  - Added comprehensive test coverage and removed invalid test cases
- **Form-Safe Empty String Coercion**: Enhanced ObjectValidator and AssociativeValidator coercion for better form handling
  - `ObjectValidator::coerce()`: Empty strings (`''`) now coerce to empty `stdClass` objects
  - `AssociativeValidator::coerce()`: Empty strings (`''`) now coerce to empty arrays `[]`
  - **Real-World Benefit**: Form parameters like `?settings=` now create empty structures instead of failing validation
  - **Type Safety Maintained**: Non-empty strings still fail validation as expected
  - Added comprehensive test coverage
- **Enhanced `required()` Method**: Added optional custom error message parameter for consistency with other validation methods
  - `required(?string $message = null)` - Custom error messages for required field validation
  - **API Consistency**: All validation methods now support optional custom error messages
  - **Better UX**: Context-specific error messages for different forms and use cases
  - Maintains backward compatibility with existing code
- **Internal API Modernization**: Complete migration from deprecated `addValidation()` to `satisfies()` throughout codebase
  - **StringValidator**: All 10 validation methods (`email()`, `url()`, `uuid()`, `ip()`, `minLength()`, `maxLength()`, `length()`, `pattern()`, `datetime()`, `date()`) now use `satisfies()` internally
  - **NumericConstraintsTrait**: All 5 constraint methods (`min()`, `max()`, `multipleOf()`, `positive()`, `negative()`) now use `satisfies()` internally
  - **Static Methods**: `Validator::anyOf()`, `Validator::allOf()`, `Validator::not()` now use new `satisfies*` API internally
  - **Future-Proofing**: All internal code ready for `addValidation()` removal in v1.0.0
  - **Consistency**: Single source of truth for custom validation logic across entire codebase
  - Maintains perfect backward compatibility for users still using deprecated methods

### Fixed

- **CRITICAL BUG**: Fixed execution order for `required()` and `nullifyEmpty()` methods to respect fluent API contract
  - **Issue**: `Validator::isString()->pipe('trim')->nullifyEmpty()->required()->validate('    ')` incorrectly passed validation
  - **Root Cause**: `required()` and `nullifyEmpty()` executed before transformations, violating principle of least surprise
  - **Fix**: Moved both methods to transformation pipeline to respect their position in the fluent chain
  - **Impact**: Fluent API now works exactly as written - transformations execute in the order they appear
  - **Breaking Change**: Execution order now matches developer expectations (trim → nullifyEmpty → required)
  - **Real-World Benefit**: Form validation with trimming and empty string handling now works correctly
- **CRITICAL BUG**: Fixed floating-point precision issue in `multipleOf()` validation
  - **Issue**: `Validator::isFloat()->multipleOf(0.01)->validate(500.01)` failed due to floating-point arithmetic precision
  - **Root Cause**: `fmod(500.01, 0.01)` returned `0.009999999999980497` instead of `0.0`
  - **Fix**: Implemented epsilon comparison (`1e-9` tolerance) for floating-point remainder validation
  - **Impact**: Decimal multiples (currency, measurements) now validate correctly
  - Added comprehensive test coverage for floating-point precision edge cases
- **CRITICAL BUG**: Fixed schema validation field inclusion behavior in ObjectValidator and AssociativeValidator
  - **Issue**: Validators were incorrectly including ALL schema fields in results, even when not provided in input
  - **Fix**: Now only includes fields that were actually provided in input OR have default values applied
  - **Impact**: Results now accurately reflect validated data without unexpected properties
  - **Behavior**: Required field validation still works correctly (missing required fields still fail)
  - Added comprehensive test coverage to prevent regression
  - **Documentation**: Added "Field Inclusion Behavior" section to Object Validation guide with clear examples

### Documentation

- **Complete type-aware transformation system documentation** - Added comprehensive coverage for `transform()` and `pipe()` methods
  - Added "Data Transformations" section to Core Concepts guide with detailed type context switching explanation
  - Added transformation examples to Basic Usage guide with clear usage guidelines
  - Documented `filterEmpty()` method for ArrayValidator with practical examples and real-world use cases
  - Added "Type-Specific Methods" section to API Reference with complete array method documentation
  - Fixed API reference to match actual implementation (removed unimplemented boolean parameter methods)
  - Updated ROADMAP to remove unimplemented enhanced methods and focus on existing features
- **Complete `nullifyEmpty()` documentation** - Added comprehensive coverage across all guides and API reference
  - Added "Universal Methods" section to API Reference with detailed `nullifyEmpty()` documentation
  - Added "Form-Safe String Handling" section to String Validation Guide with practical examples
  - Added "Explicit Empty String Nullification" section to Numeric Validation Guide
  - Added "Form-Safe Validation with nullifyEmpty()" section to Form Validation Examples
  - Added "Empty String Nullification" section to Basic Usage Guide with fundamental patterns
  - Updated README.md Quick Start example to showcase `nullifyEmpty()` usage
- **Fixed all dead links in documentation** - Replaced 15 dead links with existing comprehensive guides
  - Fixed missing API reference links across all documentation files
  - Ensured all internal navigation works properly for seamless user experience
- **Added development notice** - Clear indication that the library is in active development with potential API changes

## [0.6.0] - 2025-10-09

### Fixed

- **CRITICAL BUG**: Fixed ObjectValidator null property handling - `isset()` was excluding null properties from result objects
  - ObjectValidator now correctly includes all validated properties in the result, even when they are null
  - Maintains consistency with AssociativeValidator behavior
  - Added comprehensive test coverage to prevent regression

### Changed

- **BREAKING CHANGE**: Enhanced form safety for empty string coercion across all validators
- `IntValidator::coerce()`: Empty strings (`''`) now convert to `null` instead of `0`
- `FloatValidator::coerce()`: Empty strings (`''`) now convert to `null` instead of `0.0`
- `BoolValidator::coerce()`: Empty strings (`''`) now convert to `null` instead of validation failure
- **Rationale**: Prevents dangerous zero defaults in form fields (e.g., bank balances, quantities)
- **Migration**: Use explicit `->default(0)` if you need zero defaults for empty form fields
- Added comprehensive test coverage for new behavior

### Added

- **New `satisfies()` Method**: Intuitive custom validation with optional error messages
  - Replaces verbose `addValidation()` with natural language: `->satisfies(fn($v) => $v > 0)`
  - Optional error message parameter with sensible default: "Custom validation failed"
  - Maintains backward compatibility with deprecated `addValidation()` method
  - Added comprehensive test coverage
  - Updated all documentation (65+ references) to use new method
- **BoolValidator Test Suite**: Complete test coverage for boolean validation and coercion
  - Tests for string boolean coercion (`'true'`, `'false'`, `'on'`, `'off'`, `'1'`, `'0'`)
  - Case-insensitive coercion support
  - Empty string safety validation

### Improved

- **Developer Experience**: Natural language validation with `satisfies()` method reads like English
- **API Consistency**: Optional error messages eliminate forced message requirements
- **Documentation Quality**: Comprehensive updates across all guides with practical examples
- **Form Safety**: Real-world protection against dangerous zero defaults in financial and quantity fields

## [0.5.0] - 2025-10-08

### Added

- **Enhanced Numeric Coercion**: `IntValidator` and `FloatValidator` coercion improvements for form handling
  - ⚠️ **SUPERSEDED**: This behavior was changed in the next release for safety reasons
  - See "Unreleased" section for current empty string coercion behavior
- **Array Filtering with Auto-Reindexing**: New `filterEmpty()` method for `ArrayValidator`
  - Removes empty strings (`''`) and `null` values while preserving valid falsy values (`0`, `false`, `[]`)
  - Automatically reindexes arrays to maintain indexed array structure (0, 1, 2, 3...)
  - Works seamlessly with item validators for comprehensive array cleanup
- **Type-Aware Transformation System**: Revolutionary transformation infrastructure with intelligent type handling
  - `transform(callable $transformer)` - Type-flexible transformations that can change data types
  - `pipe(callable ...$transformers)` - Type-preserving transformations that maintain current type context
  - **Dynamic Type Context**: Automatically tracks and switches type context during transformation chains
  - **Smart Array Coercion**: `pipe()` operations on arrays automatically reindex to maintain structure
  - **Associative Key Preservation**: AssociativeValidator preserves keys during `pipe()` operations
  - Enables complex multi-type transformation chains (Array → String → Int) with intuitive syntax

### Improved

- **Form Data Handling**: Enhanced coercion makes form validation significantly more practical and intuitive
- **Array Data Integrity**: `filterEmpty()` maintains ArrayValidator's contract of returning properly indexed arrays
- **Extensibility**: Universal transformation methods enable unlimited flexibility with external library integration
- **Test Coverage**: Expanded coverage across numeric, array, and type-aware transformation validators

## [0.4.0] - 2025-10-06

### Added

- **Static Logical Combinators**: New static factory methods for advanced validation logic
  - `Validator::anyOf(array $validators)` - Creates validator that passes if ANY validator passes (perfect for mixed-type validation)
  - `Validator::allOf(array $validators)` - Creates validator that passes if ALL validators pass (ideal for combining constraints)
  - `Validator::not(FieldValidator $validator)` - Creates validator that passes if the provided validator does NOT pass (exclusion logic)
- **Enhanced Mixed-Type Support**: Clean syntax for validating arrays with mixed item types
- **Comprehensive Documentation**: Complete documentation restructure with focused guides, API reference, and practical examples
  - Getting Started guides (Installation, Basic Usage, Core Concepts)
  - Validation Guides (String, Numeric, Array, Object, Custom, Error Handling)
  - API Reference with complete method documentation including new static combinators
  - Real-world Examples (Form validation, API validation, E-commerce)
  - **Enhanced README**: Concise overview with quick start examples and organized navigation
  - **Comprehensive Test Suite**: Expanded coverage for static logical combinators

### Improved

- **API Consistency**: Static logical combinators provide cleaner syntax than instance-only methods
- **Mixed-Type Validation**: Simplified array validation with `Validator::anyOf()` for mixed types
- **Documentation Coverage**: All new methods fully documented with practical examples
- **Type Safety**: Static combinators work with any data type while maintaining type safety

## [0.3.0] - 2025-09-25

### Added

- **Complete String Validation Suite**: Added comprehensive string format validators:
  - `url()` - Validates URLs with support for various protocols
  - `uuid()` - Validates UUID strings (all versions)
  - `ip()` - Validates IPv4 and IPv6 addresses
  - `minLength()`, `maxLength()`, `length()` - String length constraints
  - `pattern()` - Regular expression pattern matching
  - `datetime()`, `date()` - Date and datetime format validation
- **FloatValidator**: New dedicated validator for floating-point numbers with full constraint support
- **NumericConstraintsTrait**: Shared trait for numeric validations eliminating code duplication between `IntValidator` and `FloatValidator`
- **Enhanced IntValidator**: Added numeric constraints (`min()`, `max()`, `multipleOf()`, `positive()`, `negative()`)
- **Logical Combinators**: Advanced validation logic with `allOf()`, `anyOf()`, and `not()` methods
- **Comprehensive Error Collection**: Validators now collect all validation errors instead of stopping at the first failure
- **Enhanced Validation Context**: Custom validators receive `(value, key, input)` parameters for context-aware validation

### Changed

- **BREAKING**: Renamed `NumberValidator` to `FloatValidator` for clearer semantics
- **BREAKING**: Renamed `Validator::isNumber()` to `Validator::isFloat()` for consistency with PHP types
- Enhanced `addValidation()` method to support context-aware custom validation functions
- Improved error messages and validation feedback throughout the library
- Refactored numeric constraint methods to use shared `NumericConstraintsTrait`

### Improved

- **Test Organization**: Split monolithic test suite into focused test files:
  - `AssociativeValidatorTest.php` - Associative array validation
  - `ObjectValidatorTest.php` - stdClass object validation
  - `ArrayValidatorTest.php` - Plain array validation
  - `StringValidatorTest.php` - String validation and formats
  - `IntValidatorTest.php` - Integer validation
  - `FloatValidatorTest.php` - Float validation
  - `FieldValidatorTest.php` - Base validator functionality
  - `NumericConstraintsTraitTest.php` - Trait-specific tests
- **Code Quality**: Achieved 100% PHPStan compliance and PHP-CS-Fixer standards
- **Performance**: Optimized validation logic and eliminated code duplication

## [0.2.0] - 2025-09-07

### Added

- `ObjectValidator` for validating `stdClass` objects, created with `Validator::isObject()`.
- Coercion support for `ObjectValidator` to convert associative arrays into `stdClass` objects.
- Coercion support for `AssociativeValidator` to convert `stdClass` objects into associative arrays.

### Changed

- **BREAKING**: Renamed `SchemaValidator` to `AssociativeValidator` for better API consistency.
- The factory method `Validator::isAssociative()` now returns an `AssociativeValidator` instance.
- Improved error message for associative array type validation to be more specific.

### Fixed

- Changed the type hint on `FieldValidator::tryValidate()` to `mixed` to correctly accept both array and object payloads as context.

## [0.1.0] - 2025-09-05

### Added

- Initial release of the `lemmon/validator` package.
