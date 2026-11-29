<?php

use App\Services\AppraisalCalculationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smv_building_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('structural_type')->unique();
            $table->decimal('unit_value', 12, 2);
            $table->decimal('annual_depreciation_pct', 6, 2);
            $table->decimal('maximum_depreciation_pct', 6, 2);
            $table->timestamps();
        });

        Schema::create('smv_plant_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('species');
            $table->string('description');
            $table->string('unit');
            $table->unsignedSmallInteger('min_age');
            $table->unsignedSmallInteger('max_age');
            $table->string('bearing_status');
            $table->decimal('unit_value', 12, 2);
            $table->timestamps();

            $table->unique(['species', 'min_age', 'max_age', 'bearing_status'], 'smv_plant_bracket_unique');
        });

        Schema::create('smv_assessment_levels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('item_type');
            $table->string('actual_use');
            $table->decimal('minimum_market_value', 15, 2)->nullable();
            $table->decimal('maximum_market_value', 15, 2)->nullable();
            $table->decimal('assessment_level_pct', 5, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['item_type', 'actual_use', 'sort_order'], 'smv_assessment_level_lookup');
        });

        Schema::create('smv_modifier_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('group_name');
            $table->decimal('min_pct', 6, 2);
            $table->decimal('max_pct', 6, 2);
            $table->decimal('default_pct', 6, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        $buildingRates = [];
        foreach (AppraisalCalculationService::getDefaultBuildingSchedule() as $rate) {
            $buildingRates[] = [
                'id' => (string) Str::uuid(),
                ...$rate,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('smv_building_rates')->insert($buildingRates);

        $plantRates = [];
        foreach (AppraisalCalculationService::getDefaultPlantSchedule() as $species) {
            foreach ($species['brackets'] as $bracket) {
                $plantRates[] = [
                    'id' => (string) Str::uuid(),
                    'species' => $species['species'],
                    'description' => $species['description'],
                    'unit' => $species['unit'],
                    'min_age' => $bracket['min_age'],
                    'max_age' => $bracket['max_age'],
                    'bearing_status' => $bracket['bearing_status'],
                    'unit_value' => $bracket['unit_value'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        DB::table('smv_plant_rates')->insert($plantRates);

        $assessmentLevels = [];
        $addLevel = static function (
            string $itemType,
            string $actualUse,
            float $pct,
            ?float $minimum = null,
            ?float $maximum = null,
            int $order = 0,
        ) use (&$assessmentLevels, $now): void {
            $assessmentLevels[] = [
                'id' => (string) Str::uuid(),
                'item_type' => $itemType,
                'actual_use' => $actualUse,
                'minimum_market_value' => $minimum,
                'maximum_market_value' => $maximum,
                'assessment_level_pct' => $pct,
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        };

        $standardUses = [
            'Residential' => 20,
            'Commercial' => 50,
            'Agricultural' => 40,
            'Industrial' => 50,
        ];
        $specialUses = [
            'Special - Educational (Schools)' => 15,
            'Special - Cultural / Scientific' => 15,
            'Special - Hospital' => 15,
            'Special - Local Water Districts' => 15,
            'Special - Government / Religious (Exempt)' => 0,
        ];
        foreach (['Land', 'Building'] as $itemType) {
            foreach ($standardUses as $use => $pct) {
                if ($itemType === 'Building' && $use === 'Residential') {
                    $addLevel($itemType, $use, 0, null, 175000, 1);
                    $addLevel($itemType, $use, 10, 175000.01, 300000, 2);
                    $addLevel($itemType, $use, 20, 300000.01, 500000, 3);
                    $addLevel($itemType, $use, 25, 500000.01, null, 4);
                } else {
                    $addLevel($itemType, $use, $itemType === 'Building' && $use === 'Agricultural' ? 30 : $pct);
                }
            }
            foreach ($specialUses as $use => $pct) {
                $addLevel($itemType, $use, $pct);
            }
        }
        $addLevel('Plants/Trees', '*', 40);
        $addLevel('Plants/Trees', 'Special - Government / Religious (Exempt)', 0);
        foreach ([
            'Residential' => 50,
            'Commercial' => 80,
            'Agricultural' => 40,
            'Industrial' => 80,
        ] as $use => $pct) {
            $addLevel('Machinery', $use, $pct);
        }
        foreach ($specialUses as $use => $pct) {
            $addLevel('Machinery', $use, $pct);
        }
        DB::table('smv_assessment_levels')->insert($assessmentLevels);

        $modifierRules = [];
        foreach (AppraisalCalculationService::getDefaultModifierSchedule() as $index => $modifier) {
            $modifierRules[] = [
                'id' => (string) Str::uuid(),
                ...$modifier,
                'sort_order' => $index,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('smv_modifier_rules')->insert($modifierRules);
    }

    public function down(): void
    {
        Schema::dropIfExists('smv_modifier_rules');
        Schema::dropIfExists('smv_assessment_levels');
        Schema::dropIfExists('smv_plant_rates');
        Schema::dropIfExists('smv_building_rates');
    }
};
