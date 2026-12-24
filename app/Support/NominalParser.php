<?php

namespace App\Support;

use App\Rules\NominalRupiah;

class NominalParser
{
    /**
     * Normalize valid Indonesian currency integer strings (e.g. "Rp 50.000", "50.000", "100")
     * without stripping negative signs, decimal separators, or truncating >12 digits.
     *
     * Invalid formats (e.g. "-50000", "12,50", "12.50", >12 digits) are returned unmodified
     * so Laravel validation rules reject them cleanly before casting.
     */
    public static function parse(mixed $value): mixed
    {
        if (is_int($value)) {
            return $value;
        }

        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return $trimmed;
        }

        $digits = NominalRupiah::extractDigits($trimmed);
        if ($digits === null) {
            return $trimmed;
        }

        return (int) $digits;
    }
}
