<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NominalRupiah implements ValidationRule
{
    public const MAX_DIGITS = 12;
    public const MAX_VALUE = 999999999999;

    public const PATTERN = '/^(\d{1,12}|\d{1,3}(\.\d{3}){1,3})$/';

    public function __construct(
        private readonly int $min = 1,
        private readonly ?int $max = self::MAX_VALUE,
    ) {}

    /**
     * Validate raw nominal string BEFORE stripping or casting.
     */
    public static function isValidRawFormat(mixed $value): bool
    {
        if (is_int($value)) {
            return $value >= 0 && strlen((string) $value) <= self::MAX_DIGITS;
        }

        if (!is_string($value)) {
            return false;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }

        $withoutPrefix = trim((string) preg_replace('/^rp\.?\s*/i', '', $trimmed));

        return preg_match(self::PATTERN, $withoutPrefix) === 1;
    }

    /**
     * Extract digits as a string from a validated raw value, or null if invalid.
     */
    public static function extractDigits(mixed $value): ?string
    {
        if (!self::isValidRawFormat($value)) {
            return null;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        $withoutPrefix = trim((string) preg_replace('/^rp\.?\s*/i', '', trim((string) $value)));

        return str_replace('.', '', $withoutPrefix);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!self::isValidRawFormat($value)) {
            $fail('Format nominal tidak valid. Gunakan angka bulat tanpa tanda minus, desimal, atau huruf (maksimal 12 digit).');
            return;
        }

        $digits = self::extractDigits($value);
        if ($digits === null || strlen($digits) > self::MAX_DIGITS) {
            $fail('Nominal maksimal 12 digit.');
            return;
        }

        $intValue = (int) $digits;
        if ($intValue < $this->min) {
            $minRp = number_format($this->min, 0, ',', '.');
            $fail($this->min === 1
                ? 'Nominal harus minimal 1.'
                : "Nominal minimal Rp {$minRp}.");
            return;
        }

        if ($this->max !== null && $intValue > $this->max) {
            $maxRp = number_format($this->max, 0, ',', '.');
            $fail("Nominal tidak boleh melebihi Rp {$maxRp}.");
        }
    }
}
