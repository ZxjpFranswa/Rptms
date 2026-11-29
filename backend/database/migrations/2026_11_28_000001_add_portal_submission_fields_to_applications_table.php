<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure status column supports Pending_Intake on MySQL even if originally created as an ENUM
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE applications MODIFY COLUMN status VARCHAR(40) NOT NULL DEFAULT 'Draft'");
        }

        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'submission_channel')) {
                $table->string('submission_channel', 32)->default('counter')->index()->after('transaction_type');
            }
            if (! Schema::hasColumn('applications', 'taxpayer_submitted_at')) {
                $table->timestamp('taxpayer_submitted_at')->nullable()->after('submitted_at');
            }
            if (! Schema::hasColumn('applications', 'taxpayer_attested_at')) {
                $table->timestamp('taxpayer_attested_at')->nullable()->after('taxpayer_submitted_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $cols = array_filter(
                ['submission_channel', 'taxpayer_submitted_at', 'taxpayer_attested_at'],
                fn (string $col) => Schema::hasColumn('applications', $col),
            );
            if (count($cols) > 0) {
                $table->dropColumn($cols);
            }
        });
    }
};
