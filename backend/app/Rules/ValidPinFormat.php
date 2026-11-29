<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates BLGF-style numeric hyphenated Property Identification Numbers (PIN).
 * Supports standard 5-segment formats with 2- or 3-digit section codes
 * (e.g. 026-20-0001-001-01 or 026-20-0001-01-01 for Camarines Sur = 026, Magarao = 20),
 * optional building/machinery suffixes (e.g. 026-20-0001-001-01-1001),
 * and 4-segment legacy municipal formats (e.g. 026-20-0001-001).
 */
class ValidPinFormat implements ValidationRule
{
    public const REGEX = '/^\d{3}-\d{2}-\d{3,4}-\d{2,3}(?:-\d{2,3})?(?:-\d{3,4})?$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pin = trim((string) $value);
        if ($pin === '') {
            return;
        }

        if (! preg_match(self::REGEX, $pin)) {
            $fail('PIN must follow the numeric BLGF format (e.g., 026-20-0001-001-01 or 026-20-0001-01-01).');
        }
    }
}
