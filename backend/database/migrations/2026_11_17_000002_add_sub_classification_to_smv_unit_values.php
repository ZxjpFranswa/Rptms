<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smv_unit_values', function (Blueprint $table) {
            $table->dropUnique('smv_unique_key');
            $table->string('sub_classification', 150)->nullable()->after('classification');
            $table->unique(
                ['barangay', 'classification', 'sub_classification', 'revision_year'],
                'smv_class_subclass_year_unique',
            );
        });
    }

    public function down(): void
    {
        $rates = DB::table('smv_unit_values')->get(['id', 'actual_use', 'sub_classification']);
        foreach ($rates as $rate) {
            $actualUse = $rate->sub_classification === null
                ? 'Legacy: ' . $rate->actual_use
                : 'Sub-classification: ' . $rate->sub_classification;
            DB::table('smv_unit_values')->where('id', $rate->id)->update(['actual_use' => $actualUse]);
        }

        Schema::table('smv_unit_values', function (Blueprint $table) {
            $table->dropUnique('smv_class_subclass_year_unique');
            $table->dropColumn('sub_classification');
            $table->unique(
                ['barangay', 'classification', 'actual_use', 'revision_year'],
                'smv_unique_key',
            );
        });
    }
};
