<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('smv_plant_rates') || Schema::hasColumn('smv_plant_rates', 'bearing_status')) {
            return;
        }

        Schema::table('smv_plant_rates', function (Blueprint $table): void {
            $table->string('bearing_status')->default('N/A');
        });

        DB::table('smv_plant_rates')->update([
            'bearing_status' => DB::raw(
                "CASE WHEN species LIKE '%Timber%' OR species LIKE '%Bamboo%' THEN 'N/A' " .
                "WHEN is_bearing = 1 THEN 'Bearing' ELSE 'Non-bearing' END"
            ),
        ]);

        Schema::table('smv_plant_rates', function (Blueprint $table): void {
            $table->dropUnique('smv_plant_bracket_unique');
            $table->dropColumn(['stage', 'is_bearing']);
            $table->unique(['species', 'min_age', 'max_age', 'bearing_status'], 'smv_plant_bracket_unique');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('smv_plant_rates') || !Schema::hasColumn('smv_plant_rates', 'bearing_status')) {
            return;
        }

        Schema::table('smv_plant_rates', function (Blueprint $table): void {
            $table->dropUnique('smv_plant_bracket_unique');
            $table->string('stage')->default('');
            $table->boolean('is_bearing')->default(false);
        });

        DB::table('smv_plant_rates')->update([
            'is_bearing' => DB::raw("CASE WHEN bearing_status = 'Bearing' THEN 1 ELSE 0 END"),
        ]);

        Schema::table('smv_plant_rates', function (Blueprint $table): void {
            $table->dropColumn('bearing_status');
            $table->unique(['species', 'min_age', 'max_age', 'is_bearing'], 'smv_plant_bracket_unique');
        });
    }
};
