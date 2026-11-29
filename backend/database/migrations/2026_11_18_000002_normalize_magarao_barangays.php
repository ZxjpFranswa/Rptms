<?php

use App\Constants\MagaraoBarangays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'applications',
            'application_locations',
            'tax_declarations',
            'tax_bills',
            'statements_of_account',
            'payments',
        ];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'barangay')) {
                continue;
            }
            foreach (MagaraoBarangays::LEGACY_MAP as $old => $new) {
                DB::table($table)->where('barangay', $old)->update(['barangay' => $new]);
            }
        }

        if (Schema::hasTable('smv_unit_values') && Schema::hasColumn('smv_unit_values', 'barangay')) {
            foreach (MagaraoBarangays::LEGACY_MAP as $old => $new) {
                $rows = DB::table('smv_unit_values')->where('barangay', $old)->get();
                foreach ($rows as $row) {
                    $conflict = DB::table('smv_unit_values')
                        ->where('barangay', $new)
                        ->where('classification', $row->classification)
                        ->where('sub_classification', $row->sub_classification)
                        ->where('revision_year', $row->revision_year)
                        ->exists();

                    if ($conflict) {
                        DB::table('smv_unit_values')->where('id', $row->id)->delete();
                    } else {
                        DB::table('smv_unit_values')->where('id', $row->id)->update(['barangay' => $new]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Normalization is one-way; legacy barangay names are intentionally deprecated.
    }
};
