<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_technical_data', function (Blueprint $table) {
            $table->unsignedSmallInteger('declared_building_count')->nullable()->after('buildings');
            $table->unsignedSmallInteger('declared_plants_trees_count')->nullable()->after('plants_trees');
        });
    }

    public function down(): void
    {
        Schema::table('application_technical_data', function (Blueprint $table) {
            $table->dropColumn(['declared_building_count', 'declared_plants_trees_count']);
        });
    }
};
