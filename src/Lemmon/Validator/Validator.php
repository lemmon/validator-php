<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class Validator
{
    /**
     * Creates a new AssociativeValidator for associative array validation.
     *
     * @param array<string, FieldValidator> $schema The schema definition.
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return AssociativeValidator
     * @throws \InvalidArgumentException When two fields resolve to the same output key
     */
    public static function isAssociative(array $schema = [], ?string $message = null): AssociativeValidator
    {
        return new AssociativeValidator($schema, $message);
    }

    /**
     * Creates a new ObjectValidator for stdClass object validation.
     *
     * @param array<string, FieldValidator> $schema The schema definition.
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return ObjectValidator
     * @throws \InvalidArgumentException When two fields resolve to the same output key
     */
    public static function isObject(array $schema = [], ?string $message = null): ObjectValidator
    {
        return new ObjectValidator($schema, $message);
    }

    /**
     * Creates a new ArrayValidator for plain array validation.
     *
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return ArrayValidator
     */
    public static function isArray(?string $message = null): ArrayValidator
    {
        return new ArrayValidator($message);
    }

    /**
     * Creates a new StringValidator.
     *
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return StringValidator
     */
    public static function isString(?string $message = null): StringValidator
    {
        return new StringValidator($message);
    }

    /**
     * Creates a new IntValidator.
     *
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return IntValidator
     */
    public static function isInt(?string $message = null): IntValidator
    {
        return new IntValidator($message);
    }

    /**
     * Creates a new BoolValidator.
     *
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return BoolValidator
     */
    public static function isBool(?string $message = null): BoolValidator
    {
        return new BoolValidator($message);
    }

    /**
     * Creates a new FloatValidator for floating-point numbers.
     *
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return FloatValidator
     */
    public static function isFloat(?string $message = null): FloatValidator
    {
        return new FloatValidator($message);
    }

    /**
     * Creates a new InstanceValidator for values that must be an instance of a class,
     * interface, or enum.
     *
     * @param string $className Class, interface, or enum name (e.g. `DateTimeInterface::class`).
     * @param ?string $message Custom message for the type check (INVALID_TYPE).
     * @return InstanceValidator
     * @throws \InvalidArgumentException When no such class, interface, or enum exists.
     */
    public static function isInstance(string $className, ?string $message = null): InstanceValidator
    {
        return new InstanceValidator($className, $message);
    }

    /**
     * Creates a validator that passes if ANY of the provided validators pass.
     *
     * @param array<FieldValidator> $validators Array of validators, at least one must pass.
     * @param ?string $message Custom error message.
     * @return FieldValidator
     */
    public static function anyOf(array $validators, ?string $message = null): FieldValidator
    {
        return (new MixedValidator())->satisfiesAny($validators, $message);
    }

    /**
     * Creates a validator that passes if ALL of the provided validators pass.
     *
     * @param array<FieldValidator> $validators Array of validators that must all pass.
     * @param ?string $message Custom error message.
     * @return FieldValidator
     */
    public static function allOf(array $validators, ?string $message = null): FieldValidator
    {
        return (new MixedValidator())->satisfiesAll($validators, $message);
    }

    /**
     * Creates a validator that passes if the provided validator does NOT pass.
     *
     * @param FieldValidator $validator The validator that must fail.
     * @param ?string $message Custom error message.
     * @return FieldValidator
     */
    public static function not(FieldValidator $validator, ?string $message = null): FieldValidator
    {
        return (new MixedValidator())
            ->satisfiesNone([$validator], $message ?? 'Value must not satisfy the validation rule');
    }
}
