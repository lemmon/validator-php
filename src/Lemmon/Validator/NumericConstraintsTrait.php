<?php

declare(strict_types=1);

namespace Lemmon\Validator;

/**
 * Trait providing common numeric validation constraints.
 *
 * This trait contains validation methods that are shared between
 * IntValidator and FloatValidator to eliminate code duplication.
 */
trait NumericConstraintsTrait
{
    /**
     * Validates that the value is greater than or equal to the minimum.
     *
     * @param int|float $min The minimum value.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function min(int|float $min, ?string $message = null): static
    {
        self::assertFiniteBounds('min', $min);

        return $this->satisfies(
            static fn(int|float $value): bool => $value >= $min,
            $message ?? "Value must be at least {$min}",
            ValidationCode::NUMBER_TOO_SMALL,
            ['min' => $min],
        );
    }

    /**
     * Validates that the value is less than or equal to the maximum.
     *
     * @param int|float $max The maximum value.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function max(int|float $max, ?string $message = null): static
    {
        self::assertFiniteBounds('max', $max);

        return $this->satisfies(
            static fn(int|float $value): bool => $value <= $max,
            $message ?? "Value must be at most {$max}",
            ValidationCode::NUMBER_TOO_LARGE,
            ['max' => $max],
        );
    }

    /**
     * Validates that the value falls within the provided inclusive range.
     *
     * @param int|float $min The minimum value.
     * @param int|float $max The maximum value.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function between(int|float $min, int|float $max, ?string $message = null): static
    {
        self::assertFiniteBounds('between', $min, $max);
        if ($min > $max) {
            throw new \InvalidArgumentException('Minimum cannot be greater than maximum for between');
        }

        return $this->satisfies(
            static fn(int|float $value): bool => $value >= $min && $value <= $max,
            $message ?? "Value must be between {$min} and {$max}",
            ValidationCode::NUMBER_BETWEEN,
            ['min' => $min, 'max' => $max],
        );
    }

    /**
     * Validates that the value is greater than the given threshold.
     *
     * @param int|float $threshold The minimum exclusive value.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function gt(int|float $threshold, ?string $message = null): static
    {
        self::assertFiniteBounds('gt', $threshold);

        return $this->satisfies(
            static fn(int|float $value): bool => $value > $threshold,
            $message ?? "Value must be greater than {$threshold}",
            ValidationCode::GREATER_THAN,
            ['threshold' => $threshold],
        );
    }

    /**
     * Validates that the value is greater than or equal to the given threshold.
     *
     * @param int|float $threshold The minimum inclusive value.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function gte(int|float $threshold, ?string $message = null): static
    {
        self::assertFiniteBounds('gte', $threshold);

        return $this->satisfies(
            static fn(int|float $value): bool => $value >= $threshold,
            $message ?? "Value must be at least {$threshold}",
            ValidationCode::NUMBER_TOO_SMALL,
            ['min' => $threshold],
        );
    }

    /**
     * Validates that the value is less than the given threshold.
     *
     * @param int|float $threshold The maximum exclusive value.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function lt(int|float $threshold, ?string $message = null): static
    {
        self::assertFiniteBounds('lt', $threshold);

        return $this->satisfies(
            static fn(int|float $value): bool => $value < $threshold,
            $message ?? "Value must be less than {$threshold}",
            ValidationCode::LESS_THAN,
            ['threshold' => $threshold],
        );
    }

    /**
     * Validates that the value is less than or equal to the given threshold.
     *
     * @param int|float $threshold The maximum inclusive value.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function lte(int|float $threshold, ?string $message = null): static
    {
        self::assertFiniteBounds('lte', $threshold);

        return $this->satisfies(
            static fn(int|float $value): bool => $value <= $threshold,
            $message ?? "Value must be at most {$threshold}",
            ValidationCode::NUMBER_TOO_LARGE,
            ['max' => $threshold],
        );
    }

    /**
     * Validates that the value is a multiple of the given divisor.
     *
     * @param int|float $divisor The divisor.
     * @param ?string $message Custom error message.
     * @return static
     */
    public function multipleOf(int|float $divisor, ?string $message = null): static
    {
        self::assertFiniteBounds('multipleOf', $divisor);
        if ($divisor === 0 || $divisor === 0.0) {
            throw new \InvalidArgumentException('Divisor cannot be zero for multipleOf');
        }

        return $this->satisfies(
            static function (int|float $value) use ($divisor): bool {
                if (is_int($divisor) && is_int($value)) {
                    return ($value % $divisor) === 0;
                }

                // Use epsilon comparison for floating-point precision
                $absoluteDivisor = abs((float) $divisor);
                $remainder = fmod(abs((float) $value), $absoluteDivisor);
                $epsilon = 1e-9; // Tolerance for floating-point comparison
                return abs($remainder) < $epsilon || abs($remainder - $absoluteDivisor) < $epsilon;
            },
            $message ?? "Value must be a multiple of {$divisor}",
            ValidationCode::MULTIPLE_OF,
            ['divisor' => $divisor],
        );
    }

    /**
     * Validates that the value is positive (greater than zero). An alias of gt(0): it reports
     * {@see ValidationCode::GREATER_THAN} with `threshold: 0`.
     *
     * @param ?string $message Custom error message.
     * @return static
     */
    public function positive(?string $message = null): static
    {
        return $this->gt(0, $message ?? 'Value must be positive');
    }

    /**
     * Validates that the value is negative (less than zero). An alias of lt(0): it reports
     * {@see ValidationCode::LESS_THAN} with `threshold: 0`.
     *
     * @param ?string $message Custom error message.
     * @return static
     */
    public function negative(?string $message = null): static
    {
        return $this->lt(0, $message ?? 'Value must be negative');
    }

    /**
     * Validates that the value is non-negative (zero or greater). An alias of gte(0): it reports
     * {@see ValidationCode::NUMBER_TOO_SMALL} with `min: 0`.
     *
     * @param ?string $message Custom error message.
     * @return static
     */
    public function nonNegative(?string $message = null): static
    {
        return $this->gte(0, $message ?? 'Value must be non-negative');
    }

    /**
     * Validates that the value is non-positive (zero or less). An alias of lte(0): it reports
     * {@see ValidationCode::NUMBER_TOO_LARGE} with `max: 0`.
     *
     * @param ?string $message Custom error message.
     * @return static
     */
    public function nonPositive(?string $message = null): static
    {
        return $this->lte(0, $message ?? 'Value must be non-positive');
    }

    /**
     * Clamps the value within the provided range.
     *
     * @param int|float $min Minimum allowed value.
     * @param int|float $max Maximum allowed value.
     * @return static
     * @throws \InvalidArgumentException When min exceeds max
     */
    public function clampToRange(int|float $min, int|float $max): static
    {
        self::assertFiniteBounds('clampToRange', $min, $max);
        if ($min > $max) {
            throw new \InvalidArgumentException('Minimum cannot be greater than maximum for clamp');
        }

        // Typed like the other numeric rules: after a transform() that changed the type, a
        // non-number is a schema bug (TypeError), not something to compare loosely. A float
        // clamped to an int bound comes back as a float through pipe().
        $floatBound = is_float($min) || is_float($max);

        return $this->pipe(static function (int|float $value) use ($min, $max, $floatBound): int|float {
            // A clamped value is the bound itself, so a float bound would turn an int into a float.
            // Checked on every int, not only out of range, so the schema bug shows on the first run;
            // checked here rather than when built, because a transform() may hand this step a float.
            if ($floatBound && is_int($value)) {
                throw new \LogicException('clampToRange() received an int but has a float bound; use integer bounds');
            }
            if ($value < $min) {
                return $min;
            }
            if ($value > $max) {
                return $max;
            }
            return $value;
        });
    }

    /**
     * Rejects NAN and INF bounds when the rule is built: every comparison with NAN is false, so
     * `between(NAN, 10)` would slip past its min <= max check and `clampToRange(NAN, 10)` would
     * ignore its lower bound; neither can be a meaningful limit.
     *
     * @throws \InvalidArgumentException
     */
    private static function assertFiniteBounds(string $method, int|float ...$bounds): void
    {
        foreach ($bounds as $bound) {
            if (is_float($bound) && !is_finite($bound)) {
                throw new \InvalidArgumentException(sprintf(
                    '%s() requires a finite number, got %s',
                    $method,
                    var_export($bound, true),
                ));
            }
        }
    }
}
