<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('application_technical_data', 'buildings')) {
            return;
        }

        $hasYearBuilt = Schema::hasColumn('application_technical_data', 'year_built');

        Schema::table('application_technical_data', function (Blueprint $table) use ($hasYearBuilt) {
            $column = $table->json('buildings')->nullable();
            if ($hasYearBuilt) {
                $column->after('year_built');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('application_technical_data', 'buildings')) {
            Schema::table('application_technical_data', function (Blueprint $table) {
                $table->dropColumn('buildings');
            });
        }
    }
};
