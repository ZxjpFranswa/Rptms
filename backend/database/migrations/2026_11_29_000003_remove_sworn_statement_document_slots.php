<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('application_documents')) {
            DB::table('application_documents')
                ->where('type', 'Sworn Statement')
                ->where('upload_status', 'Pending')
                ->whereNull('storage_path')
                ->delete();
        }
    }

    public function down(): void
    {
        // No-op: removed placeholder rows are recreated only if Sworn Statement is re-enabled.
    }
};
