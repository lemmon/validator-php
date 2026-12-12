<?php

declare(strict_types=1);

namespace Lemmon\Validator;

/**
 * Shared options and helpers for {@see AssociativeValidator} and {@see ObjectValidator}.
 *
 * Expects the using class to define a private `array<string, FieldValidator> $schema` and to call
 * {@see indexOutputKeys()} from its constructor once the schema is set; without that call,
 * duplicate output keys go undetected and {@see passthrough()} can fill a field's output slot.
 */
trait SchemaValidatorOptionsTrait
{
    private bool $coerceAll = false;

    private bool $passthrough = false;

    private bool $strict = false;

    private ?string $strictMessage = null;

    /**
     * Every output key the schema's fields resolve to, as keys; set once by
     * {@see indexOutputKeys()}.
     *
     * @var array<array-key, true>
     */
    private array $outputKeys = [];

    /**
     * Recursively enable coercion on every schema field. Nested schema and array validators
     * propagate coercion to their own children.
     *
     * Safe to call on shared definitions: the constructor already clones every field
     * validator, so mutations here stay local to this schema instance.
     *
     * Scope: schema fields, nested schemas, and array item validators. Does not propagate
     * into assertion operands ({@see FieldValidator::satisfies()}, {@see FieldValidator::satisfiesAll()},
     * etc.); call {@see FieldValidator::coerce()} on those validators individually when needed.
     */
    public function coerceAll(): static
    {
        if ($this->coerceAll) {
            return $this;
        }
        $this->coerce = true;
        foreach ($this->schema as $fieldKey => $validator) {
            $this->schema[$fieldKey] = $validator->coerceAll();
        }
        $this->coerceAll = true;

        return $this;
    }

    /**
     * Preserve input members that are not declared in the schema, without validating them.
     *
     * Schema fields are still validated. An input member whose name is one of the schema's output
     * keys (a field's input key, or its {@see FieldValidator::outputKey()} target) is never copied,
     * even when that field is absent: that output slot belongs to the schema, and a passthrough
     * value there would arrive unvalidated where a validated one is expected.
     *
     * Mutually exclusive with {@see strict()}; the last call wins.
     */
    public function passthrough(): static
    {
        $this->passthrough = true;
        $this->strict = false;
        return $this;
    }

    /**
     * Reject input members that are not declared in the schema.
     *
     * Each undeclared key fails with {@see ValidationCode::UNRECOGNIZED_KEY} at that key's path
     * (params: `key`), aggregated with the schema field errors. "Declared" means an input key of
     * the schema, so a field remapped with {@see FieldValidator::outputKey()} is known by its
     * input name only. Applies to this level only; nested schemas opt in on their own.
     *
     * Mutually exclusive with {@see passthrough()}; the last call wins.
     *
     * @param string|null $message Custom error message; may contain the `{key}` placeholder
     */
    public function strict(?string $message = null): static
    {
        $this->strict = true;
        $this->strictMessage = $message;
        $this->passthrough = false;
        return $this;
    }

    /**
     * Builds an {@see ValidationCode::UNRECOGNIZED_KEY} error for every input key not declared
     * in the schema; returns an empty list unless {@see strict()} is enabled.
     *
     * Takes the input container (or a stdClass's members, already read with get_object_vars())
     * rather than its keys, so a caller that has not enumerated the input pays nothing for it
     * unless strict mode asks for them.
     *
     * @param array<int|string, mixed>|\stdClass $input
     * @return list<ValidationError>
     *
     * @internal
     */
    protected function unrecognizedKeyErrors(array|\stdClass $input): array
    {
        if (!$this->strict) {
            return [];
        }

        // get_object_vars() (not foreach over the object) so numeric property names come back as
        // int keys, matching how numeric schema keys are normalized and reported.
        $members = $input instanceof \stdClass ? \get_object_vars($input) : $input;

        $errors = [];
        foreach ($members as $inputKey => $_) {
            if (\array_key_exists($inputKey, $this->schema)) {
                continue;
            }
            $params = ['key' => $inputKey];
            $errors[] = new ValidationError(
                [$inputKey],
                ValidationCode::UNRECOGNIZED_KEY,
                ValidationError::interpolate($this->strictMessage ?? 'Unrecognized key', $params),
                $params,
            );
        }

        return $errors;
    }

    /**
     * Records the schema's output keys for {@see passthrough()} and rejects a schema in which
     * two fields resolve to the same output key (a field's
     * {@see FieldValidator::outputKey()}, or its input key when none is set); the later field
     * would otherwise silently overwrite the earlier one.
     *
     * Runs once, from the constructor: the schema holds its own clones of the field validators,
     * so an outputKey() call on the original validator afterwards cannot reach it.
     *
     * Keys are compared as strings: PHP stores a numeric-string array key as an integer, and
     * stdClass property names are always strings, so `2` and `'2'` name the same output member.
     *
     * @throws \InvalidArgumentException
     */
    private function indexOutputKeys(): void
    {
        $seen = [];
        foreach ($this->schema as $fieldKey => $validator) {
            $outputKey = $validator->outputKey ?? (string) $fieldKey;
            if (\array_key_exists($outputKey, $seen)) {
                throw new \InvalidArgumentException(sprintf(
                    "Fields '%s' and '%s' both resolve to the output key '%s'",
                    $seen[$outputKey],
                    $fieldKey,
                    $outputKey,
                ));
            }
            $seen[$outputKey] = (string) $fieldKey;
        }
        $this->outputKeys = array_fill_keys(array_keys($seen), true);
    }

    /**
     * Deep-clone validators in the schema; call from {@see __clone()} after `parent::__clone()`.
     *
     * @internal
     */
    protected function cloneSchemaFieldValidators(): void
    {
        foreach ($this->schema as $fieldKey => $validator) {
            $this->schema[$fieldKey] = $validator->clone();
        }
    }
}
