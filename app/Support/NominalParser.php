<?php

namespace App\Support;

class NominalParser
{
    /**
     * Normalize Indonesian currency integer strings (e.g. "Rp 50.000", "50.000", "100")
     * without stripping negative signs or decimal separators.
     *
     * Invalid formats (e.g. "-50000", "12,50", "12.50") are returned unmodified so
     * Laravel validation rules (integer|min:1) reject them cleanly.
     */
    public static function parse(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return $trimmed;
        }

        // Remove optional leading currency prefix ("Rp", "Rp.", "rp ")
        $withoutPrefix = preg_replace('/^rp\.?\s*/i', '', $trimmed);
        $withoutPrefix = trim((string) $withoutPrefix);

        // Plain non-negative integer digits (e.g. "0", "100", "50000")
        if (preg_match('/^\d+$/', $withoutPrefix)) {
            return (int) $withoutPrefix;
        }

        // Valid Indonesian thousand-grouped integer (e.g. "50.000", "1.250.000")
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $withoutPrefix)) {
            return (int) str_replace('.', '', $withoutPrefix);
        }

        // Reject anything else (negative values, decimals like 12,50 or 12.50, letters)
        // by returning the raw trimmed value for FormRequest validation to fail.
        return $trimmed;
    }
}