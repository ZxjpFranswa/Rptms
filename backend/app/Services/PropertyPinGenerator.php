<?php

namespace App\Services;

use App\Models\ApplicationPropertyDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PropertyPinGenerator
{
    public function next(): string
    {
        $counter = DB::table('property_pin_counters')
            ->where('id', 1)
            ->lockForUpdate()
            ->first();

        if (! $counter) {
            throw new RuntimeException('The property PIN counter is missing. Run the database migrations.');
        }

        $lastValue = (int) $counter->last_value;

        do {
            if ($lastValue >= 99999999999999) {
                throw ValidationException::withMessages([
                    'property.pin' => 'The 14-digit property PIN sequence is exhausted.',
                ]);
            }

            $lastValue++;
            $pin = str_pad((string) $lastValue, 14, '0', STR_PAD_LEFT);
        } while (ApplicationPropertyDetail::query()->where('pin', $pin)->exists());

        DB::table('property_pin_counters')
            ->where('id', 1)
            ->update(['last_value' => $lastValue]);

        return $pin;
    }
}
