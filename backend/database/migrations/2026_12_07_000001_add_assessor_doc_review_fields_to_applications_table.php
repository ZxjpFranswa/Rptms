<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure status column supports Pending_Assessor_Review on MySQL
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE applications MODIFY COLUMN status VARCHAR(40) NOT NULL DEFAULT 'Draft'");
        }

        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'return_target')) {
                $table->string('return_target', 20)->nullable()->index()->after('return_count');
            }
            if (! Schema::hasColumn('applications', 'docs_approved_at')) {
                $table->timestamp('docs_approved_at')->nullable()->after('reviewed_at');
            }
            if (! Schema::hasColumn('applications', 'docs_approved_by')) {
                $table->foreignUuid('docs_approved_by')->nullable()->after('reviewed_by')->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (Schema::hasColumn('applications', 'docs_approved_by')) {
                $table->dropConstrainedForeignId('docs_approved_by');
            }
            $cols = array_filter(
                ['return_target', 'docs_approved_at'],
                fn (string $col) => Schema::hasColumn('applications', $col),
            );
            if (count($cols) > 0) {
                $table->dropColumn($cols);
            }
        });
    }
};
