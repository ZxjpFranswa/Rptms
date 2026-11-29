<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('application_technical_data') && ! Schema::hasColumn('application_technical_data', 'plants_trees')) {
            Schema::table('application_technical_data', function (Blueprint $table) {
                $table->json('plants_trees')->nullable()->after('year_built');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('application_technical_data') && Schema::hasColumn('application_technical_data', 'plants_trees')) {
            Schema::table('application_technical_data', function (Blueprint $table) {
                $table->dropColumn('plants_trees');
            });
        }
    }
};
