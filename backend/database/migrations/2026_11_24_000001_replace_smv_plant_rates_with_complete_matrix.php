<?php

use App\Services\AppraisalCalculationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('smv_plant_rates')) {
            return;
        }

        $now = now();
        $plantRates = [];
        foreach (AppraisalCalculationService::getDefaultPlantSchedule() as $species) {
            foreach ($species['brackets'] as $bracket) {
                $plantRates[] = [
                    'id' => (string) Str::uuid(),
                    'species' => $species['species'],
                    'description' => $species['description'],
                    'unit' => $species['unit'],
                    'quantity' => 1,
                    'min_age' => $bracket['min_age'],
                    'max_age' => $bracket['max_age'],
                    'bearing_status' => $bracket['bearing_status'],
                    'unit_value' => $bracket['unit_value'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::transaction(function () use ($plantRates, $now): void {
            // Replace only the sample records in smv_plant_rates; preserve all other tables.
            DB::table('smv_plant_rates')->delete();
            DB::table('smv_plant_rates')->insert($plantRates);

            if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
                $exists = DB::table('settings')
                    ->where('key', AppraisalCalculationService::PLANT_BEARING_ADDON_SETTING_KEY)
                    ->exists();
                if (! $exists) {
                    DB::table('settings')->insert([
                        'key' => AppraisalCalculationService::PLANT_BEARING_ADDON_SETTING_KEY,
                        'value' => json_encode(['bearing_addon' => 0.0]),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Intentionally non-destructive: do not restore deleted legacy sample records.
    }
};
