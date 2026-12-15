<?php

declare(strict_types=1);

namespace Lemmon\Validator;

/**
 * Base class of every validator.
 *
 * Extension contract: the one supported pattern is to subclass a concrete validator
 * (StringValidator, IntValidator, ArrayValidator, ...) and build fluent helpers from its public
 * methods (satisfies(), pipe(), transform(), and the built-in rules), returning static. Protected
 * members are @internal and may change in any release. Extending FieldValidator directly to define
 * a new type (your own validateType()/coerceValue()) is not supported: use isInstance() for a class
 * type, or satisfies() on an existing validator.
 */
abstract class FieldValidator
{
    /** @internal */
    protected mixed $default = null;
    /** @internal */
    protected ?\Closure $defaultFactory = null;
    /** @internal */
    protected bool $hasDefault = false;
    /** @internal */
    protected bool $coerce = false;
    /** @internal */
    protected bool $required = false;
    /** @internal */
    protected ?string $requiredMessage = null;
    /** @internal */
    protected ?string $outputKey = null;
    /** @internal */
    protected ?string $typeMessage = null;
    /** Whether a transform() step has been added, after which pipe() no longer knows the type. */
    private bool $hasTransform = false;

    /**
     * @param ?string $message Custom message for the validator's own type check
     *                         ({@see ValidationCode::INVALID_TYPE}). It replaces the message of
     *                         every INVALID_TYPE this validator reports; the code and the
     *                         `expected` param are unchanged, and nested fields and items keep
     *                         their own messages.
     */
    public function __construct(?string $message = null)
    {
        $this->typeMessage = $message;
    }

    /**
     * Creates a deep copy of the validator: nested schemas, item validators, and validator operands
     * are cloned too. Closures are shared, not rebound, so a closure that captures $this still
     * refers to the original instance.
     *
     * @return static
     */
    public function clone(): static
    {
        return clone $this;
    }

    /**
     * @var array<PipelineStep>
     *
     * @internal
     */
    protected array $pipeline = [];

    /**
     * Marks the field as required.
     *
     * @param string|null $message Custom error message for required validation
     * @return $this
     */
    public function required(?string $message = null): static
    {
        $this->required = true;
        $this->requiredMessage = $message ?? 'Value is required';
        return $this;
    }

    /**
     * Sets a default value for the field if it's missing or null.
     *
     * @param mixed $value The default value.
     * @return $this
     */
    public function default(mixed $value): static
    {
        $this->default = $value;
        $this->defaultFactory = null;
        $this->hasDefault = true;
        return $this;
    }

    /**
     * Sets a default factory that is invoked whenever validation resolves to null.
     *
     * Use this whenever the default is an object that should not be shared across validation
     * runs. {@see default()} stores the value as-is, so object defaults are returned by handle;
     * this method invokes the factory on each run, guaranteeing a fresh instance.
     * Prefer static closures so the factory does not implicitly capture the caller's `$this`.
     *
     * @param callable(): mixed $factory
     * @return $this
     */
    public function defaultUsing(callable $factory): static
    {
        $this->default = null;
        $this->defaultFactory = \Closure::fromCallable($factory);
        $this->hasDefault = true;
        return $this;
    }

    /**
     * Enables smart coercion of string inputs to the target type.
     *
     * @return $this
     */
    public function coerce(): static
    {
        $this->coerce = true;
        return $this;
    }

    /**
     * Enables coercion on this validator and recursively on any nested validators.
     *
     * On leaf validators this is identical to {@see coerce()}. Schema validators and
     * {@see ArrayValidator} override this to propagate coercion to their children
     * (schema fields, array items, nested schemas).
     *
     * Does not propagate into assertion operands -- validators passed to
     * {@see satisfies()}, {@see satisfiesAll()}, {@see satisfiesAny()},
     * {@see satisfiesNone()}, or {@see ArrayValidator::contains()}. Call
     * {@see coerce()} on those validators individually when needed.
     *
     * @return $this
     */
    public function coerceAll(): static
    {
        $this->coerce = true;
        return $this;
    }

    /**
     * Sets the output key for schema fields. When used in AssociativeValidator or ObjectValidator,
     * the validated value is stored under this key instead of the input field key.
     *
     * @param string $key The key to use in the output structure
     * @return $this
     */
    public function outputKey(string $key): static
    {
        $this->outputKey = $key;
        return $this;
    }

    /**
     * Enables nullification of empty values (empty string, empty array) to null.
     *
     * @return $this
     */
    public function nullifyEmpty(): static
    {
        $this->pipeline[] = new PipelineStep(
            operation: static fn($value) => $value === '' || is_array($value) && $value === [] ? null : $value,
            skipNull: true,
        );
        return $this;
    }

    /**
     * Adds a custom validation rule with an optional error message.
     *
     * @param callable|FieldValidator $validation The validation function or validator instance.
     * @param ?string $message Optional custom error message. If not provided, a generic message is used.
     *                         May contain `{name}` placeholders substituted from $params.
     * @param ?string $code Optional structured error code (defaults to {@see ValidationCode::CUSTOM}).
     * @param array<string, mixed> $params Optional params recorded on the error and used for placeholder
     *                                     substitution in the message.
     * @return $this
     */
    public function satisfies(
        callable|FieldValidator $validation,
        ?string $message = null,
        ?string $code = null,
        array $params = [],
    ): static {
        $code ??= ValidationCode::CUSTOM;

        if ($validation instanceof FieldValidator) {
            $validation = $validation->clone();

            $this->addValidationStep(
                self::buildFieldValidatorRule($validation),
                $message,
                static fn(): \Closure => self::buildValidationOperation(
                    self::buildFieldValidatorRule($validation->clone()),
                    $message,
                    $code,
                    $params,
                ),
                $code,
                $params,
            );

            return $this;
        }

        $this->addValidationStep($validation, $message, null, $code, $params);

        return $this;
    }

    /**
     * @param array<FieldValidator|callable> $validations
     * @return array<FieldValidator|callable>
     */
    private static function cloneValidatorOperands(array $validations): array
    {
        return array_map(
            static fn($v) => $v instanceof FieldValidator ? $v->clone() : $v,
            $validations,
        );
    }

    /**
     * Validates that the value satisfies ALL of the provided validators or callables.
     *
     * @param array<FieldValidator|callable> $validations Array of validators/callables that must all pass.
     * @param ?string $message Custom error message.
     * @return $this
     */
    public function satisfiesAll(array $validations, ?string $message = null): static
    {
        $message ??= 'Value must satisfy all validation rules';
        $validations = self::cloneValidatorOperands($validations);

        $this->addValidationStep(
            self::buildAllRule($validations),
            $message,
            self::hasFieldValidatorOperands($validations)
                ? static fn(): \Closure => self::buildValidationOperation(
                    self::buildAllRule(self::cloneValidatorOperands($validations)),
                    $message,
                    ValidationCode::ALL_OF,
                )
                : null,
            ValidationCode::ALL_OF,
        );

        return $this;
    }

    /**
     * Validates that the value satisfies ANY of the provided validators or callables.
     *
     * @param array<FieldValidator|callable> $validations Array of validators/callables, at least one must pass.
     * @param ?string $message Custom error message.
     * @return $this
     */
    public function satisfiesAny(array $validations, ?string $message = null): static
    {
        $message ??= 'Value must satisfy at least one validation rule';
        $validations = self::cloneValidatorOperands($validations);

        $this->addValidationStep(
            self::buildAnyRule($validations),
            $message,
            self::hasFieldValidatorOperands($validations)
                ? static fn(): \Closure => self::buildValidationOperation(
                    self::buildAnyRule(self::cloneValidatorOperands($validations)),
                    $message,
                    ValidationCode::ANY_OF,
                )
                : null,
            ValidationCode::ANY_OF,
        );

        return $this;
    }

    /**
     * Validates that the value satisfies NONE of the provided validators or callables.
     *
     * @param array<FieldValidator|callable> $validations Array of validators/callables that must all fail.
     * @param ?string $message Custom error message.
     * @return $this
     */
    public function satisfiesNone(array $validations, ?string $message = null): static
    {
        $message ??= 'Value must not satisfy any of the validation rules';
        $validations = self::cloneValidatorOperands($validations);

        $this->addValidationStep(
            self::buildNoneRule($validations),
            $message,
            self::hasFieldValidatorOperands($validations)
                ? static fn(): \Closure => self::buildValidationOperation(
                    self::buildNoneRule(self::cloneValidatorOperands($validations)),
                    $message,
                    ValidationCode::NONE_OF,
                )
                : null,
            ValidationCode::NONE_OF,
        );

        return $this;
    }

    /**
     * @param array<FieldValidator|callable> $validations
     */
    private static function hasFieldValidatorOperands(array $validations): bool
    {
        foreach ($validations as $validation) {
            if ($validation instanceof FieldValidator) {
                return true;
            }
        }

        return false;
    }

    private static function buildFieldValidatorRule(FieldValidator $validation): \Closure
    {
        return static function (mixed $value, string $key = '', mixed $input = null) use ($validation): bool {
            [$valid] = $validation->validateInContext($value, $key, $input);
            return $valid;
        };
    }

    /**
     * @param array<FieldValidator|callable> $validations
     */
    private static function buildAllRule(array $validations): \Closure
    {
        return static function (mixed $value, string $key = '', mixed $input = null) use ($validations): bool {
            foreach ($validations as $validation) {
                if ($validation instanceof FieldValidator) {
                    [$valid] = $validation->validateInContext($value, $key, $input);
                    if (!$valid) {
                        return false;
                    }
                    continue;
                }

                if (!self::callRule($validation, $value, $key, $input)) {
                    return false;
                }
            }

            return true;
        };
    }

    /**
     * @param array<FieldValidator|callable> $validations
     */
    private static function buildAnyRule(array $validations): \Closure
    {
        return static function (mixed $value, string $key = '', mixed $input = null) use ($validations): bool {
            foreach ($validations as $validation) {
                if ($validation instanceof FieldValidator) {
                    [$valid] = $validation->validateInContext($value, $key, $input);
                    if ($valid) {
                        return true;
                    }
                    continue;
                }

                if (self::callRule($validation, $value, $key, $input)) {
                    return true;
                }
            }

            return false;
        };
    }

    /**
     * @param array<FieldValidator|callable> $validations
     */
    private static function buildNoneRule(array $validations): \Closure
    {
        return static function (mixed $value, string $key = '', mixed $input = null) use ($validations): bool {
            foreach ($validations as $validation) {
                if ($validation instanceof FieldValidator) {
                    [$valid] = $validation->validateInContext($value, $key, $input);
                    if ($valid) {
                        return false;
                    }
                    continue;
                }

                if (self::callRule($validation, $value, $key, $input)) {
                    return false;
                }
            }

            return true;
        };
    }

    /**
     * Calls a rule callable with copies of its arguments: parameters here are by value, so a rule
     * declared by reference (fn(float &$n)) cannot change the value the step returns or the value
     * the next callable of satisfiesAll()/Any()/None() sees, not even through PHP's int-to-float
     * widening.
     */
    private static function callRule(callable $rule, mixed $value, string $key, mixed $input): bool
    {
        return (bool) $rule($value, $key, $input);
    }

    /**
     * Wraps a boolean rule callable in a pipeline-compatible operation that throws on failure.
     */
    /**
     * @param array<string, mixed> $params
     *
     * @internal
     */
    protected static function buildValidationOperation(
        callable $rule,
        ?string $message = null,
        string $code = ValidationCode::CUSTOM,
        array $params = [],
    ): \Closure {
        return static function (mixed $value, string $key = '', mixed $input = null) use (
            $rule,
            $message,
            $code,
            $params,
        ) {
            // A TypeError from the rule (including a built-in rule given the wrong type by a
            // preceding transform()) is a bug in the schema, not in the input: it propagates.
            $satisfied = self::callRule($rule, $value, $key, $input);

            if (!$satisfied) {
                throw new ValidationException([
                    new ValidationError(
                        '',
                        $code,
                        ValidationError::interpolate($message ?? 'Custom validation failed', $params),
                        $params,
                    ),
                ]);
            }

            return $value;
        };
    }

    /**
     * Appends a validation step to the pipeline.
     *
     * When $rule captures a FieldValidator operand, the caller must clone that operand
     * before building $rule *and* supply a $rebuildOperation that produces a fresh
     * operation from a new clone, so that {@see __clone()} can isolate pipeline state.
     *
     * @param array<string, mixed> $params
     *
     * @internal
     */
    protected function addValidationStep(
        callable $rule,
        ?string $message = null,
        ?\Closure $rebuildOperation = null,
        string $code = ValidationCode::CUSTOM,
        array $params = [],
    ): void {
        $this->pipeline[] = new PipelineStep(
            operation: self::buildValidationOperation($rule, $message, $code, $params),
            skipNull: true,
            rebuildOperation: $rebuildOperation,
        );
    }

    /**
     * Builds a root-level type-mismatch error ({@see ValidationCode::INVALID_TYPE}), using the
     * custom message given to the constructor when there is one. Like the rules' custom messages,
     * it may use the {expected} placeholder.
     *
     * @param string $message The default message.
     * @param string $expected The expected type: one of the closed set string, int, float, bool,
     *                         list, map, object, or (isInstance() only) the class name.
     *
     * @internal
     */
    protected function typeError(string $message, string $expected): ValidationException
    {
        $params = ['expected' => $expected];

        return new ValidationException([
            new ValidationError(
                '',
                ValidationCode::INVALID_TYPE,
                ValidationError::interpolate($this->typeMessage ?? $message, $params),
                $params,
            ),
        ]);
    }

    /**
     * Restricts the value to exactly one allowed constant.
     * Uses strict comparison (===), except that an int and a float of the same numeric value are
     * treated as equal -- mirroring the int -> float widening {@see FloatValidator::validateType()}
     * already applies, so allowed values written as int literals still match a widened input.
     *
     * @param mixed $value The single allowed value.
     * @param ?string $message Optional custom error message.
     * @return $this
     */
    public function const(mixed $value, ?string $message = null): static
    {
        return $this->satisfies(
            static fn($v) => self::valuesAreEqual($v, $value),
            $message ?? 'Value must be ' . (is_scalar($value) ? var_export($value, true) : json_encode($value)),
            ValidationCode::CONST,
            ['expected' => $value],
        );
    }

    /**
     * True if $value is within +/-2^53, where every integer widens to a distinct IEEE-754 double
     * (inclusive, unlike JavaScript's Number.isSafeInteger(): the int is exact, so 2^53 widens
     * safely). Beyond it, int -> float widening can silently collide two distinct integers onto the
     * same float (e.g. PHP_INT_MAX and PHP_INT_MAX - 1 both round to 9.223372036854776E+18), so
     * this is used to refuse widening those instead of corrupting them.
     *
     * @internal
     */
    protected static function isSafeIntegerForFloat(int $value): bool
    {
        return $value >= -2 ** 53 && $value <= (2 ** 53);
    }

    /**
     * Trims surrounding ASCII whitespace (space, tab, newline, carriage return, vertical tab, form
     * feed) from a string about to be coerced into a number or boolean, so form input such as
     * ' 42' or "true\n" converts. Unlike PHP's default trim(), NUL bytes are kept, so "5\0" still
     * fails the type check.
     *
     * @internal
     */
    protected static function trimForCoercion(string $value): string
    {
        return trim($value, " \t\n\r\v\f");
    }

    /**
     * Strict equality (===), except an int and a float of the same numeric value are treated as
     * equal. Shared by {@see const()} and {@see AllowedValuesTrait::in()} so allowed values written
     * as int literals still match after {@see FloatValidator::validateType()} widens the input.
     *
     * Only claims equality when the int is a {@see isSafeIntegerForFloat()} value: beyond +/-2^53
     * not every integer has an exact float representation, so an unsafe int operand (e.g.
     * PHP_INT_MAX) could otherwise false-positive against a nearby float it isn't actually equal to.
     *
     * @internal
     */
    protected static function valuesAreEqual(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }

        if (is_int($a) && is_float($b)) {
            return self::isSafeIntegerForFloat($a) && (float) $a === $b;
        }

        if (is_float($a) && is_int($b)) {
            return self::isSafeIntegerForFloat($b) && $a === (float) $b;
        }

        return false;
    }

    /**
     * Restricts the value to a PHP enum case.
     *
     * For BackedEnum, the value must be int or string matching one of the backed values.
     * For UnitEnum (non-backed), the value must be an instance of the enum or a string
     * equal to one of the case names.
     *
     * @param string $enumClass Fully qualified enum class name (e.g. StatusEnum::class).
     * @param ?string $message Optional custom error message.
     * @return $this
     * @throws \InvalidArgumentException If $enumClass is not an actual enum (e.g. an interface or plain class).
     */
    public function enum(string $enumClass, ?string $message = null): static
    {
        if (!enum_exists($enumClass)) {
            throw new \InvalidArgumentException(
                sprintf('Class must be a BackedEnum or UnitEnum, got: %s', $enumClass),
            );
        }

        if (is_subclass_of($enumClass, \BackedEnum::class, true)) {
            $allowedValues = array_map(static fn(\BackedEnum $c) => $c->value, $enumClass::cases());
            $allowed = implode(', ', array_map(static fn($v) => var_export($v, true), $allowedValues));

            return $this->satisfies(
                static function ($v) use ($enumClass): bool {
                    if (!is_int($v) && !is_string($v)) {
                        return false;
                    }

                    return $enumClass::tryFrom($v) !== null;
                },
                $message ?? 'Value must be one of: ' . $allowed,
                ValidationCode::ENUM,
                ['allowed' => $allowedValues],
            );
        }

        if (is_subclass_of($enumClass, \UnitEnum::class, true)) {
            $allowedNames = array_map(static fn(\UnitEnum $c) => $c->name, $enumClass::cases());
            $allowed = implode(', ', array_map(static fn($n) => var_export($n, true), $allowedNames));

            return $this->satisfies(
                static function ($v) use ($enumClass): bool {
                    if ($v instanceof $enumClass) {
                        return true;
                    }

                    if (!is_string($v)) {
                        return false;
                    }

                    foreach ($enumClass::cases() as $case) {
                        if ($case->name === $v) {
                            return true;
                        }
                    }

                    return false;
                },
                $message ?? 'Value must be one of: ' . $allowed,
                ValidationCode::ENUM,
                ['allowed' => $allowedNames],
            );
        }

        throw new \InvalidArgumentException(
            sprintf('Class must be a BackedEnum or UnitEnum, got: %s', $enumClass),
        );
    }

    /**
     * Adds a transformation function to be applied after successful validation.
     * Can change the type - subsequent operations work with the new type.
     *
     * @param callable $transformer The transformation function that receives the validated value.
     * @param bool $skipNull Whether to skip null values (default: true). Set to false to process null values.
     * @return $this
     */
    public function transform(callable $transformer, bool $skipNull = true): static
    {
        $this->hasTransform = true;
        $this->pipeline[] = new PipelineStep(
            operation: static fn(mixed $value): mixed => $transformer($value),
            skipNull: $skipNull,
        );
        return $this;
    }

    /**
     * Adds same-type transformation functions (sanitizers) to be applied after successful
     * validation, one pipeline step each. Null is skipped.
     *
     * Each step must return a value of the same kind as it received (string, int, float, bool,
     * array, or object), or null to signal "nothing left". A float step's int result is widened
     * back to float; an int step's float result is a type change. A step that changes the type is
     * a bug in the schema and throws {@see \LogicException} -- use {@see transform()} to change
     * the type. A list stays a list: when a step receives a list and returns an array whose keys
     * are all integers (array_filter() leaves gaps), the result is reindexed, and a non-empty list
     * that comes back with a string key throws (build maps in transform()). A schema validator
     * (isAssociative(), isObject()) never reindexes: its integer keys are field names.
     *
     * @param callable ...$transformers The transformation functions (variadic arguments).
     * @return $this
     */
    public function pipe(callable ...$transformers): static
    {
        $reindexLists = !$this instanceof AssociativeValidator && !$this instanceof ObjectValidator;
        // Before any transform(), an isArray() value is known to be a list; after one, a pipe()
        // works with whatever the transform returned, which may be an (empty) map
        $listOnly = $this instanceof ArrayValidator && !$this->hasTransform;
        foreach ($transformers as $transformer) {
            $this->pipeline[] = new PipelineStep(
                operation: static fn(mixed $value): mixed => self::checkPipeResult(
                    $value,
                    $transformer($value),
                    $reindexLists,
                    $listOnly,
                ),
                skipNull: true,
            );
        }
        return $this;
    }

    /**
     * Enforces the {@see pipe()} contract on one step's result; returns it, reindexed if needed.
     *
     * @throws \LogicException When the step changed the type, or turned a finite float into NAN/INF
     */
    private static function checkPipeResult(mixed $before, mixed $after, bool $reindexLists, bool $listOnly): mixed
    {
        if ($after === null) {
            return null;
        }

        $from = self::pipeKind($before);
        $to = self::pipeKind($after);

        // PHP arithmetic can return an int from a float (max($v, 0) gives the int 0), so a float
        // step's int result is widened back, as strict_types widens int to float. The reverse is a
        // type change: an int chain stays int (int / 2 and overflow give floats; use transform()).
        if (is_float($before) && is_int($after)) {
            return (float) $after;
        }

        if ($from !== $to) {
            throw new \LogicException(sprintf(
                'pipe() changed the type from %s to %s; use transform() to change the type',
                get_debug_type($before),
                get_debug_type($after),
            ));
        }

        // The float counterpart of int overflow: a float chain stays finite, as isFloat() only
        // accepts finite input. A NAN/INF that came in through a combinator is left alone, since
        // the step did not produce it.
        if (is_float($before) && is_float($after) && is_finite($before) && !is_finite($after)) {
            throw new \LogicException(sprintf(
                'pipe() turned the float %s into %s; bound the value before the step, or use transform()',
                var_export($before, true),
                var_export($after, true),
            ));
        }

        if (
            !$reindexLists
            || !is_array($before)
            || !array_is_list($before)
            || !is_array($after)
            || array_is_list($after)
        ) {
            return $after;
        }

        foreach ($after as $k => $_) {
            if (is_int($k)) {
                continue;
            }
            // A list turned into a map: its keys would survive only while they are not numeric
            // ('USD' stays, '100' becomes an int key and is reindexed away), so the conversion is
            // rejected outright. [] is exempt, since an empty list is also an empty map, except on
            // isArray() before any transform(): there [] is a list, and exempting it would hide
            // the bug until the first non-empty input.
            if ($before === [] && !$listOnly) {
                return $after;
            }
            throw new \LogicException(
                'pipe() turned a list into an array with string keys; use transform() to build a map',
            );
        }

        return array_values($after);
    }

    private static function pipeKind(mixed $value): string
    {
        return match (true) {
            is_array($value) => 'array',
            is_object($value) => 'object',
            default => get_debug_type($value),
        };
    }

    /**
     * Validates the given value against the defined rules.
     *
     * @param mixed $value The value to validate.
     * @return mixed The validated and potentially coerced value.
     * @throws ValidationException If validation fails.
     * @throws \ArgumentCountError If called with more than the value (see tryValidate()).
     */
    final public function validate(mixed $value): mixed
    {
        if (\func_num_args() > 1) {
            throw self::tooManyArguments('validate');
        }
        [$valid, $data, $errors] = $this->tryValidate($value);
        if (!$valid) {
            throw new ValidationException(
                $errors !== [] ? $errors : [new ValidationError('', ValidationCode::CUSTOM, 'Validation failed')],
            );
        }
        return $data;
    }

    /**
     * Tries to validate the given value and returns a result tuple.
     *
     * Final, like validate(): schemas and items() do not call it, so an override would apply at
     * the root but be skipped for the same validator nested as a field or item. Add checks with
     * satisfies() instead.
     *
     * @param mixed $value The value to validate.
     * @return array{bool, mixed, array<ValidationError>} A tuple containing:
     *                                                 - bool: true if validation is successful, false otherwise.
     *                                                 - mixed: The validated and potentially coerced value on success, or the (possibly coerced) input value on failure.
     *                                                 - array: A list of structured {@see ValidationError} objects on failure, or an empty list on success, so consumers can iterate it unconditionally.
     * @throws \ArgumentCountError If called with more than the value. Before 0.20 the second and
     *                             third arguments set the rule context ($key, $input); PHP would
     *                             silently drop them, so a rule reading $input would pass.
     */
    final public function tryValidate(mixed $value): array
    {
        if (\func_num_args() > 1) {
            throw self::tooManyArguments('tryValidate');
        }
        return $this->validateInContext($value, '', null);
    }

    private static function tooManyArguments(string $method): \ArgumentCountError
    {
        return new \ArgumentCountError(sprintf(
            '%s() takes only the value; the $key and $input rule context is supplied by schemas and items()',
            $method,
        ));
    }

    /**
     * Runs the validator as a member of a container: the entry point schemas, items(), and
     * validator operands use to hand rule callables their ($key, $input) context.
     *
     * @internal Not part of the public API; call validate() or tryValidate().
     *
     * @param mixed $value The value to validate.
     * @param string $key The field name, or the list index as a string; '' at the root.
     * @param mixed $input The immediate parent container, as prepared by the parent's own
     *                     coercion and filterEmpty(), before any member is validated; null at the root.
     * @return array{bool, mixed, array<ValidationError>} Same tuple as tryValidate().
     */
    final protected function validateInContext(mixed $value, string $key, mixed $input): array
    {
        // Coerce input
        if ($this->coerce) {
            $value = $this->coerceValue($value);
        }

        try {
            // Type validation (skip null -- default/required will handle it)
            $processedValue = is_null($value) ? $value : $this->validateType($value, $key);

            // Execute pipeline
            foreach ($this->pipeline as $step) {
                if (is_null($processedValue) && $step->skipNull) {
                    continue;
                }
                $processedValue = ($step->operation)($processedValue, $key, $input);
            }

            // Default -- last resort fallback for null
            if (is_null($processedValue) && $this->hasDefault) {
                $processedValue = $this->resolveDefaultValue();
            }

            // Required -- single check, always last
            if ($this->required && is_null($processedValue)) {
                throw new ValidationException([
                    new ValidationError('', ValidationCode::REQUIRED, $this->requiredMessage ?? 'Value is required'),
                ]);
            }

            return [true, $processedValue, []];
        } catch (ValidationException $e) {
            return [false, $value, $e->getErrors()];
        }
    }

    /**
     * Coerces the value to the appropriate type.
     *
     * @param mixed $value The value to coerce.
     * @return mixed The coerced value.
     *
     * @internal
     */
    abstract protected function coerceValue(mixed $value): mixed;

    /**
     * Validates the type of the value.
     *
     * @param mixed $value The value to validate.
     * @param string $key The key of the field being validated.
     * @return mixed The validated value.
     * @throws ValidationException If the type validation fails.
     *
     * @internal
     */
    abstract protected function validateType(mixed $value, string $key): mixed;

    private function resolveDefaultValue(): mixed
    {
        if ($this->defaultFactory instanceof \Closure) {
            return ($this->defaultFactory)();
        }

        return $this->default;
    }

    public function __clone()
    {
        // Operations are static closures with no bound state, so steps can be shared as-is --
        // except those capturing a FieldValidator operand, whose operation is rebuilt from a
        // fresh clone so the operand's pipeline state stays isolated from the original.
        $rebuiltPipeline = [];
        foreach ($this->pipeline as $step) {
            $rebuiltPipeline[] = $step->rebuildOperation instanceof \Closure
                ? $step->withOperation(($step->rebuildOperation)())
                : $step;
        }

        $this->pipeline = $rebuiltPipeline;
    }
}
