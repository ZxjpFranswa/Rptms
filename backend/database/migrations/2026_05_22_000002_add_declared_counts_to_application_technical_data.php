<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $t = 'application_technical_data';
        if (! Schema::hasTable($t)) {
            return;
        }

        $addBuildingCount = ! Schema::hasColumn($t, 'declared_building_count');
        $addPlantsCount = ! Schema::hasColumn($t, 'declared_plants_trees_count');
        if (! $addBuildingCount && ! $addPlantsCount) {
            return;
        }

        $hasBuildings = Schema::hasColumn($t, 'buildings');
        $hasPlantsTrees = Schema::hasColumn($t, 'plants_trees');

        Schema::table($t, function (Blueprint $table) use ($addBuildingCount, $addPlantsCount, $hasBuildings, $hasPlantsTrees) {
            if ($addBuildingCount) {
                $col = $table->unsignedSmallInteger('declared_building_count')->nullable();
                if ($hasBuildings) {
                    $col->after('buildings');
                }
            }
            if ($addPlantsCount) {
                $col = $table->unsignedSmallInteger('declared_plants_trees_count')->nullable();
                if ($hasPlantsTrees) {
                    $col->after('plants_trees');
                }
            }
        });
    }

    public function down(): void
    {
        $t = 'application_technical_data';
        $columns = array_values(array_filter([
            Schema::hasColumn($t, 'declared_building_count') ? 'declared_building_count' : null,
            Schema::hasColumn($t, 'declared_plants_trees_count') ? 'declared_plants_trees_count' : null,
        ]));

        if (count($columns) > 0) {
            Schema::table($t, function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
