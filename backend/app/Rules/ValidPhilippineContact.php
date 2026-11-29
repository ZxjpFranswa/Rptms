<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates Philippine mobile (09XX / +639XX) or landline numbers.
 * Allows digits, spaces, hyphens, parentheses, and optional leading '+', requiring 7–15 digits.
 */
class ValidPhilippineContact implements ValidationRule
{
    public static function isValid(?string $value): bool
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return true;
        }

        if (! preg_match('/^[+\d][\d\s\-()]{5,48}$/', $trimmed)) {
            return false;
        }

        $digits = preg_replace('/\D/', '', $trimmed);

        return strlen($digits) >= 7 && strlen($digits) <= 15;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid(is_scalar($value) ? (string) $value : null)) {
            $fail('Please enter a valid Philippine mobile or landline number (7–15 digits).');
        }
    }
}
