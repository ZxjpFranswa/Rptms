<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates optional Philippine BIR Tax Identification Numbers (TIN):
 * 9 digits (XXX-XXX-XXX) or 12 digits (XXX-XXX-XXX-XXX), with optional hyphens.
 */
class ValidTinFormat implements ValidationRule
{
    public static function normalizeDigits(?string $value): string
    {
        return preg_replace('/\D/', '', trim((string) $value)) ?? '';
    }

    public static function isValid(?string $value): bool
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return true;
        }

        if (! preg_match('/^[\d-]+$/', $trimmed)) {
            return false;
        }

        $digits = self::normalizeDigits($trimmed);

        return strlen($digits) === 9 || strlen($digits) === 12;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid(is_scalar($value) ? (string) $value : null)) {
            $fail('TIN must contain 9 or 12 digits (e.g., 123-456-789 or 123-456-789-000).');
        }
    }
}
