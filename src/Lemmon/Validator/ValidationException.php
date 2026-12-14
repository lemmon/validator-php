<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class ValidationException extends \Exception
{
    /**
     * @var array<int, ValidationError>
     */
    private array $errors;

    /**
     * @param array<ValidationError> $errors
     * @throws \InvalidArgumentException If an entry is not a {@see ValidationError} (such as the
     *                                   list of message strings taken before 0.16), so the mistake
     *                                   fails where the exception is built rather than later in
     *                                   whatever reads getErrors().
     */
    public function __construct(array $errors)
    {
        foreach ($errors as $key => $error) {
            // The docblock types $errors for callers; at runtime any array can arrive.
            // @phpstan-ignore instanceof.alwaysTrue
            if (!$error instanceof ValidationError) {
                throw new \InvalidArgumentException(sprintf(
                    'ValidationException expects a list of %s, got %s at index %s',
                    ValidationError::class,
                    get_debug_type($error),
                    var_export($key, true),
                ));
            }
        }

        $this->errors = array_values($errors);

        // Each ValidationError serializes to a JSON-clean shape (see ValidationError::jsonSerialize),
        // so encoding the list cannot throw; the false branch only honours json_encode()'s
        // string|false signature.
        $message = json_encode($this->errors, JSON_PRETTY_PRINT);
        parent::__construct($message === false ? 'Validation failed' : $message);
    }

    /**
     * Returns the structured validation errors, optionally filtered to a single field.
     *
     * Each error is a {@see ValidationError} carrying a path, segments, code, message, and params, and is
     * {@see \JsonSerializable} as `{path, segments, code, message, params}`.
     *
     * The optional $path filters to a field and everything nested beneath it:
     * - `null` (default) returns every error, unfiltered.
     * - `''` returns only root-level errors (those whose path is the empty string).
     * - `'address'` returns errors at `address` and its subtree (`address.street`, `address.zip`, ...).
     * - `['address', 'street']` performs an exact segment-aware match, preserving literal dots,
     *   empty keys, and the distinction between integer indices and numeric string keys.
     *
     * The trailing-dot match means `getErrors('name')` will not pick up a sibling like `name_full`.
     * Returns an empty list (never null) when nothing matches.
     *
     * @param string|array<int|string>|null $path Optional field path to filter by. A segment
     *                                            array's keys are ignored, as in ValidationError.
     * @return array<int, ValidationError>
     */
    public function getErrors(string|array|null $path = null): array
    {
        if ($path === null) {
            return $this->errors;
        }

        if (is_array($path)) {
            $path = array_values($path);
            return array_values(array_filter(
                $this->errors,
                static fn(ValidationError $error): bool => self::isSegmentPrefix($path, $error->getSegments()),
            ));
        }

        return array_values(array_filter(
            $this->errors,
            // The subtree (trailing-dot) match is skipped at the root: '' means "exactly the root",
            // not "every path" (that is the null default). An empty-key path can have a leading dot
            // in its dotted view, but its exact segment form remains available through getSegments().
            static fn(ValidationError $error): bool => (
                $error->getPath() === $path
                || $path !== ''
                && str_starts_with($error->getPath(), $path . '.')
            ),
        ));
    }

    /**
     * @param list<int|string> $prefix
     * @param list<int|string> $segments
     */
    private static function isSegmentPrefix(array $prefix, array $segments): bool
    {
        if ($prefix === []) {
            return $segments === [];
        }

        if (count($prefix) > count($segments)) {
            return false;
        }

        foreach ($prefix as $index => $segment) {
            if (!array_key_exists($index, $segments) || $segments[$index] !== $segment) {
                return false;
            }
        }

        return true;
    }
}
