<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('billing_rate_versions')) {
            Schema::create('billing_rate_versions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedSmallInteger('effective_year')->index();
                $table->decimal('basic_rate_pct', 6, 3);
                $table->decimal('sef_rate_pct', 6, 3);
                $table->decimal('monthly_penalty_pct', 6, 3);
                $table->unsignedSmallInteger('max_penalty_months')->default(36);
                $table->decimal('advance_discount_pct', 6, 3)->default(20);
                $table->decimal('prompt_discount_pct', 6, 3)->default(10);
                $table->string('ordinance_name')->nullable();
                $table->text('change_note')->nullable();
                $table->string('status', 30)->default('Active');
                $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('applied_at')->nullable();
                $table->timestamps();
                $table->index(['effective_year', 'created_at']);
            });
        }

        if (! Schema::hasTable('declaration_changes')) {
            Schema::create('declaration_changes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tax_declaration_id')->constrained('tax_declarations')->cascadeOnDelete();
                $table->foreignUuid('reassessment_id')->nullable()->unique()->constrained('reassessments')->nullOnDelete();
                $table->unsignedSmallInteger('effective_year');
                $table->unsignedTinyInteger('effective_quarter')->default(1);
                $table->string('change_type', 80);
                $table->string('status', 30)->default('Pending');
                $table->string('reason');
                $table->decimal('previous_market_value', 15, 2)->default(0);
                $table->decimal('new_market_value', 15, 2)->default(0);
                $table->decimal('previous_assessed_value', 15, 2)->default(0);
                $table->decimal('new_assessed_value', 15, 2)->default(0);
                $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('applied_at')->nullable();
                $table->text('review_remarks')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('declaration_changes', 'declaration_changes_td_effective_status_idx')) {
            Schema::table('declaration_changes', function (Blueprint $table) {
                $table->index(
                    ['tax_declaration_id', 'effective_year', 'status'],
                    'declaration_changes_td_effective_status_idx'
                );
            });
        }

        if (! Schema::hasColumn('tax_bills', 'billing_rate_version_id')) {
            Schema::table('tax_bills', function (Blueprint $table) {
                $table->foreignUuid('billing_rate_version_id')
                    ->nullable()
                    ->after('taxable_year')
                    ->constrained('billing_rate_versions')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('soa_items', 'billing_rate_version_id')) {
            Schema::table('soa_items', function (Blueprint $table) {
                $table->foreignUuid('billing_rate_version_id')
                    ->nullable()
                    ->after('taxable_year')
                    ->constrained('billing_rate_versions')
                    ->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('soa_items', 'monthly_penalty_rate_pct')) {
            Schema::table('soa_items', function (Blueprint $table) {
                $table->decimal('monthly_penalty_rate_pct', 6, 3)->default(0)->after('penalty_rate_pct');
            });
        }

        $setting = DB::table('settings')->where('key', 'billing')->value('value');
        $config = is_string($setting) ? json_decode($setting, true) : [];
        $config = is_array($config) ? $config : [];
        $effectiveYear = (int) ($config['effectiveTaxYear'] ?? substr((string) ($config['changedAt'] ?? now()->toDateString()), 0, 4));
        $effectiveYear = max(2000, min(2099, $effectiveYear));
        $now = now();

        $versions = [];
        foreach (($config['changeHistory'] ?? []) as $revision) {
            if (! is_array($revision)) {
                continue;
            }

            $year = (int) substr((string) ($revision['effectiveTaxYear'] ?? $revision['changedAt'] ?? ''), 0, 4);
            if ($year < 2000 || $year > 2099) {
                continue;
            }

            $versions[] = [
                'id' => (string) Str::uuid(),
                'effective_year' => $year,
                'basic_rate_pct' => (float) ($revision['basicRatePct'] ?? $config['basicRatePct'] ?? 1),
                'sef_rate_pct' => (float) ($revision['sefRatePct'] ?? $config['sefRatePct'] ?? 1),
                'monthly_penalty_pct' => (float) ($revision['monthlyPenaltyPct'] ?? $config['monthlyPenaltyPct'] ?? 2),
                'max_penalty_months' => (int) ($revision['maxPenaltyMonths'] ?? $config['maxPenaltyMonths'] ?? 36),
                'advance_discount_pct' => (float) ($revision['advanceDiscountPct'] ?? $config['advanceDiscountPct'] ?? 20),
                'prompt_discount_pct' => (float) ($revision['promptDiscountPct'] ?? $config['promptDiscountPct'] ?? 10),
                'ordinance_name' => $revision['billOrOrdinanceName'] ?? null,
                'change_note' => $revision['changeNote'] ?? null,
                'status' => $year < (int) date('Y') ? 'Historical' : ($year > (int) date('Y') ? 'Scheduled' : 'Active'),
                'changed_by' => null,
                'applied_at' => $year <= (int) date('Y') ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $versions[] = [
            'id' => (string) Str::uuid(),
            'effective_year' => $effectiveYear,
            'basic_rate_pct' => (float) ($config['basicRatePct'] ?? 1),
            'sef_rate_pct' => (float) ($config['sefRatePct'] ?? 1),
            'monthly_penalty_pct' => (float) ($config['monthlyPenaltyPct'] ?? 2),
            'max_penalty_months' => (int) ($config['maxPenaltyMonths'] ?? 36),
            'advance_discount_pct' => (float) ($config['advanceDiscountPct'] ?? 20),
            'prompt_discount_pct' => (float) ($config['promptDiscountPct'] ?? 10),
            'ordinance_name' => $config['billOrOrdinanceName'] ?? null,
            'change_note' => $config['changeNote'] ?? null,
            'status' => $effectiveYear > (int) date('Y') ? 'Scheduled' : 'Active',
            'changed_by' => null,
            'applied_at' => $effectiveYear <= (int) date('Y') ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (DB::table('billing_rate_versions')->count() === 0) {
            DB::table('billing_rate_versions')->insert($versions);
        }
    }

    public function down(): void
    {
        Schema::table('soa_items', function (Blueprint $table) {
            $table->dropForeign(['billing_rate_version_id']);
            $table->dropColumn(['billing_rate_version_id', 'monthly_penalty_rate_pct']);
        });

        Schema::table('tax_bills', function (Blueprint $table) {
            $table->dropForeign(['billing_rate_version_id']);
            $table->dropColumn('billing_rate_version_id');
        });

        Schema::dropIfExists('declaration_changes');
        Schema::dropIfExists('billing_rate_versions');
    }
};
