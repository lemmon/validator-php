<?php

declare(strict_types=1);

namespace Lemmon\Validator;

class StringValidator extends FieldValidator
{
    use AllowedValuesTrait;

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function coerceValue(mixed $value): mixed
    {
        // Integers only. A boolean reaching a string field is a mistake, not text (false would
        // become '' and pass required()), and a float has already lost its original spelling
        // ('1.10' arrived as 1.1), with a rendering that depends on the precision ini setting.
        return is_int($value) ? (string) $value : $value;
    }

    /**
     * @inheritDoc
     *
     * @internal
     */
    protected function validateType(mixed $value, string $key): mixed
    {
        if (!is_string($value)) {
            throw $this->typeError('Value must be a string', 'string');
        }
        return $value;
    }

    public function email(?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            $message ?? 'Value must be a valid email address',
            ValidationCode::EMAIL,
        );
    }

    public function url(?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => filter_var($value, FILTER_VALIDATE_URL) !== false,
            $message ?? 'Value must be a valid URL',
            ValidationCode::URL,
        );
    }

    public function uuid(UuidVariant $variant = UuidVariant::Any, ?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => match ($variant) {
                UuidVariant::Any => preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-7][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $value,
                ) === 1,
                UuidVariant::V1 => preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-1[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $value,
                ) === 1,
                UuidVariant::V2 => preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-2[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $value,
                ) === 1,
                UuidVariant::V3 => preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-3[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $value,
                ) === 1,
                UuidVariant::V4 => preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $value,
                ) === 1,
                UuidVariant::V5 => preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $value,
                ) === 1,
                UuidVariant::V7 => preg_match(
                    '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD',
                    $value,
                ) === 1,
            },
            $message ?? match ($variant) {
                UuidVariant::V1 => 'Value must be a valid UUID version 1',
                UuidVariant::V2 => 'Value must be a valid UUID version 2',
                UuidVariant::V3 => 'Value must be a valid UUID version 3',
                UuidVariant::V4 => 'Value must be a valid UUID version 4',
                UuidVariant::V5 => 'Value must be a valid UUID version 5',
                UuidVariant::V7 => 'Value must be a valid UUID version 7',
                UuidVariant::Any => 'Value must be a valid UUID',
            },
            ValidationCode::UUID,
            ['variant' => $variant->name],
        );
    }

    public function ip(IpVersion $version = IpVersion::Any, ?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => match ($version) {
                IpVersion::Any => filter_var($value, FILTER_VALIDATE_IP) !== false,
                IpVersion::IPv4 => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
                IpVersion::IPv6 => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
            },
            $message ?? match ($version) {
                IpVersion::IPv4 => 'Value must be a valid IPv4 address',
                IpVersion::IPv6 => 'Value must be a valid IPv6 address',
                IpVersion::Any => 'Value must be a valid IP address',
            },
            ValidationCode::IP,
            ['version' => $version->name],
        );
    }

    public function minLength(int $min, ?string $message = null): static
    {
        self::assertNonNegativeLength($min, 'Minimum length');

        return $this->satisfies(
            static fn(string $value): bool => mb_strlen($value) >= $min,
            $message ?? "Value must be at least {$min} characters long",
            ValidationCode::STRING_TOO_SHORT,
            ['min' => $min],
        );
    }

    public function maxLength(int $max, ?string $message = null): static
    {
        self::assertNonNegativeLength($max, 'Maximum length');

        return $this->satisfies(
            static fn(string $value): bool => mb_strlen($value) <= $max,
            $message ?? "Value must be at most {$max} characters long",
            ValidationCode::STRING_TOO_LONG,
            ['max' => $max],
        );
    }

    public function length(int $exact, ?string $message = null): static
    {
        self::assertNonNegativeLength($exact, 'Exact length');

        return $this->satisfies(
            static fn(string $value): bool => mb_strlen($value) === $exact,
            $message ?? "Value must be exactly {$exact} characters long",
            ValidationCode::STRING_LENGTH,
            ['length' => $exact],
        );
    }

    public function between(int $min, int $max, ?string $message = null): static
    {
        self::assertNonNegativeLength($min, 'Minimum length');
        self::assertNonNegativeLength($max, 'Maximum length');
        if ($min > $max) {
            throw new \InvalidArgumentException('Minimum length cannot be greater than maximum length');
        }

        return $this->satisfies(
            static fn(string $value): bool => mb_strlen($value) >= $min && mb_strlen($value) <= $max,
            $message ?? "Value must be between {$min} and {$max} characters long",
            ValidationCode::STRING_BETWEEN,
            ['min' => $min, 'max' => $max],
        );
    }

    public function notEmpty(?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => mb_strlen($value) >= 1,
            $message ?? 'Value must not be empty',
            ValidationCode::NOT_EMPTY,
        );
    }

    public function pattern(string $regex, ?string $message = null): static
    {
        set_error_handler(static fn(): bool => true);
        try {
            $validPattern = preg_match($regex, '') !== false;
        } finally {
            restore_error_handler();
        }

        if (!$validPattern) {
            throw new \InvalidArgumentException('Pattern must be a valid regular expression');
        }

        return $this->satisfies(
            static fn(string $value): bool => preg_match($regex, $value) === 1,
            $message ?? 'Value does not match the required pattern',
            ValidationCode::PATTERN,
            ['pattern' => $regex],
        );
    }

    public function datetime(string $format = 'Y-m-d\TH:i:s', ?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => self::matchesDateFormat($format, $value),
            $message ?? "Value must be a valid datetime in format '{$format}'",
            ValidationCode::DATETIME,
            ['format' => $format],
        );
    }

    public function date(string $format = 'Y-m-d', ?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => self::matchesDateFormat($format, $value),
            $message ?? "Value must be a valid date in format '{$format}'",
            ValidationCode::DATE,
            ['format' => $format],
        );
    }

    private static function matchesDateFormat(string $format, string $value): bool
    {
        // createFromFormat() throws ValueError on a NUL byte; client input must fail, not crash
        if (str_contains($value, "\0")) {
            return false;
        }

        // Parse in UTC so the answer does not depend on the server's zone: in a zone with DST, a
        // wall-clock time inside the spring-forward gap shifts and fails the round trip. A zone in
        // the format or the input still overrides it. The leading '!' resets every field the
        // format omits to the Unix epoch instead of filling it from the clock: otherwise 'Y-m'
        // rejects '2026-02' on the 29th-31st (day 31 rolls it into March) and 'm-d' accepts
        // '02-29' only in leap years. The round trip uses the format as given.
        $date = \DateTime::createFromFormat('!' . $format, $value, new \DateTimeZone('UTC'));
        return $date !== false && $date->format($format) === $value;
    }

    public function hostname(?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => (
                filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            ),
            $message ?? 'Value must be a valid hostname',
            ValidationCode::HOSTNAME,
        );
    }

    public function domain(?string $message = null): static
    {
        return $this->satisfies(
            static function (string $value): bool {
                // Domain must have at least one dot (rejects single labels like 'localhost')
                if (!str_contains($value, '.')) {
                    return false;
                }
                return filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
            },
            $message ?? 'Value must be a valid domain name',
            ValidationCode::DOMAIN,
        );
    }

    public function time(?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/D', $value) === 1,
            $message ?? 'Value must be a valid time in format HH:MM or HH:MM:SS',
            ValidationCode::TIME,
        );
    }

    public function base64(
        Base64Variant $variant = Base64Variant::Standard,
        ?string $message = null,
    ): static {
        return $this->satisfies(
            static fn(string $value): bool => match ($variant) {
                Base64Variant::Standard => preg_match('/^[A-Za-z0-9+\/]*={0,2}$/D', $value) === 1
                    && ($decoded = base64_decode($value, true)) !== false
                    && base64_encode($decoded) === $value,
                Base64Variant::UrlSafe => preg_match('/^[A-Za-z0-9\-_]*={0,2}$/D', $value) === 1
                    && base64_decode(strtr($value, '-_', '+/'), true) !== false,
                Base64Variant::Any => preg_match('/^[A-Za-z0-9+\/]*={0,2}$/D', $value) === 1 // Try standard Base64 first
                && ($decoded = base64_decode($value, true)) !== false
                && base64_encode($decoded) === $value
                    // Or try URL-safe Base64
                    || preg_match('/^[A-Za-z0-9\-_]*={0,2}$/D', $value) === 1
                    && base64_decode(strtr($value, '-_', '+/'), true) !== false,
            },
            $message ?? match ($variant) {
                Base64Variant::Standard, Base64Variant::Any => 'Value must be a valid Base64 encoded string',
                Base64Variant::UrlSafe => 'Value must be a valid URL-safe Base64 encoded string',
            },
            ValidationCode::BASE64,
            ['variant' => $variant->name],
        );
    }

    public function hex(?string $message = null): static
    {
        return $this->satisfies(
            static fn(string $value): bool => preg_match('/^[0-9a-fA-F]+$/D', $value) === 1,
            $message ?? 'Value must be a valid hexadecimal string',
            ValidationCode::HEX,
        );
    }

    public function regex(string $pattern, ?string $message = null): static
    {
        return $this->pattern($pattern, $message);
    }

    private static function assertNonNegativeLength(int $length, string $name): void
    {
        if ($length < 0) {
            throw new \InvalidArgumentException("{$name} cannot be negative");
        }
    }
}
