<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $lastValue = 0;

        foreach (DB::table('application_property_details')->whereNotNull('pin')->pluck('pin') as $existingPin) {
            $digits = preg_replace('/\D+/', '', (string) $existingPin);
            if ($digits !== '' && strlen($digits) <= 14) {
                $lastValue = max($lastValue, (int) $digits);
            }
        }

        Schema::create('property_pin_counters', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_value');
        });

        DB::table('property_pin_counters')->insert([
            'id' => 1,
            'last_value' => $lastValue,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('property_pin_counters');
    }
};
