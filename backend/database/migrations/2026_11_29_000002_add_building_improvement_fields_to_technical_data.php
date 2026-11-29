<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('application_technical_data')) {
            Schema::table('application_technical_data', function (Blueprint $table) {
                if (! Schema::hasColumn('application_technical_data', 'building_classification')) {
                    $table->string('building_classification', 80)->nullable()->after('building_type');
                }
                if (! Schema::hasColumn('application_technical_data', 'building_actual_use')) {
                    $table->string('building_actual_use', 150)->nullable()->after('building_classification');
                }
                if (! Schema::hasColumn('application_technical_data', 'year_built')) {
                    $table->unsignedSmallInteger('year_built')->nullable()->after('building_area');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('application_technical_data')) {
            $columns = array_values(array_filter([
                Schema::hasColumn('application_technical_data', 'building_classification') ? 'building_classification' : null,
                Schema::hasColumn('application_technical_data', 'building_actual_use') ? 'building_actual_use' : null,
                Schema::hasColumn('application_technical_data', 'year_built') ? 'year_built' : null,
            ]));

            if (count($columns) > 0) {
                Schema::table('application_technical_data', function (Blueprint $table) use ($columns) {
                    $table->dropColumn($columns);
                });
            }
        }
    }
};
