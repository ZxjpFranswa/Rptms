<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure applications.status accepts On_Hold (convert legacy enum or narrow string safely)
        Schema::disableForeignKeyConstraints();
        try {
            Schema::table('applications', function (Blueprint $table) {
                $table->string('status', 30)->default('Draft')->change();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // Phase 2: Taxpayer additional BLGF identity fields
        Schema::table('taxpayers', function (Blueprint $table) {
            if (! Schema::hasColumn('taxpayers', 'citizenship')) {
                $table->string('citizenship', 80)->nullable()->after('suffix');
            }
            if (! Schema::hasColumn('taxpayers', 'civil_status')) {
                $table->string('civil_status', 40)->nullable()->after('citizenship');
            }
        });

        // Phase 2, 3, 4: Declarant separation, pre-registration search attestation, checklist versioning, On-Hold tracking
        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'is_owner_declarant')) {
                $table->boolean('is_owner_declarant')->default(true)->after('exemption_notes');
            }
            if (! Schema::hasColumn('applications', 'declarant_capacity')) {
                $table->string('declarant_capacity', 60)->default('Owner')->after('is_owner_declarant');
            }
            if (! Schema::hasColumn('applications', 'declarant_name')) {
                $table->string('declarant_name', 255)->nullable()->after('declarant_capacity');
            }
            if (! Schema::hasColumn('applications', 'declarant_address')) {
                $table->string('declarant_address', 500)->nullable()->after('declarant_name');
            }
            if (! Schema::hasColumn('applications', 'declarant_contact')) {
                $table->string('declarant_contact', 50)->nullable()->after('declarant_address');
            }
            if (! Schema::hasColumn('applications', 'prior_record_search_confirmed')) {
                $table->boolean('prior_record_search_confirmed')->default(false)->after('sworn_statement_date');
            }
            if (! Schema::hasColumn('applications', 'checklist_version')) {
                $table->unsignedTinyInteger('checklist_version')->default(1)->after('prior_record_search_confirmed');
            }
            if (! Schema::hasColumn('applications', 'held_at')) {
                $table->timestamp('held_at')->nullable()->after('rejected_at');
            }
            if (! Schema::hasColumn('applications', 'hold_reason')) {
                $table->text('hold_reason')->nullable()->after('held_at');
            }
        });

        // Phase 2: BLGF statutory property fields & source discrepancy flag
        Schema::table('application_property_details', function (Blueprint $table) {
            if (! Schema::hasColumn('application_property_details', 'property_kind')) {
                $table->string('property_kind', 60)->default('Land')->after('title_date');
            }
            if (! Schema::hasColumn('application_property_details', 'declared_market_value')) {
                $table->decimal('declared_market_value', 15, 2)->nullable()->after('actual_use');
            }
            if (! Schema::hasColumn('application_property_details', 'property_description')) {
                $table->text('property_description')->nullable()->after('declared_market_value');
            }
            if (! Schema::hasColumn('application_property_details', 'has_source_conflict')) {
                $table->boolean('has_source_conflict')->default(false)->after('block_no');
            }
            if (! Schema::hasColumn('application_property_details', 'source_conflict_notes')) {
                $table->text('source_conflict_notes')->nullable()->after('has_source_conflict');
            }
        });

        // Phase 4: Technical / tax mapping verification fields
        Schema::table('application_technical_data', function (Blueprint $table) {
            if (! Schema::hasColumn('application_technical_data', 'pin_status')) {
                $table->string('pin_status', 30)->default('Pending')->after('building_area');
            }
            if (! Schema::hasColumn('application_technical_data', 'mapping_reference')) {
                $table->string('mapping_reference', 120)->nullable()->after('pin_status');
            }
            if (! Schema::hasColumn('application_technical_data', 'ocular_inspection_date')) {
                $table->date('ocular_inspection_date')->nullable()->after('mapping_reference');
            }
            if (! Schema::hasColumn('application_technical_data', 'technical_verification_notes')) {
                $table->text('technical_verification_notes')->nullable()->after('ocular_inspection_date');
            }
            if (! Schema::hasColumn('application_technical_data', 'boundaries_verified')) {
                $table->boolean('boundaries_verified')->default(false)->after('technical_verification_notes');
            }
        });

        // Phase 3: Optional review remarks on Verified documents
        Schema::table('application_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('application_documents', 'review_remarks')) {
                $table->string('review_remarks', 1000)->nullable()->after('rejection_remarks');
            }
        });

        // Phase 5: Audit query performance indexes
        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index(['entity_type', 'entity_id', 'created_at'], 'audit_logs_entity_created_idx');
                $table->index(['entity_ref', 'created_at'], 'audit_logs_ref_created_idx');
            });
        }

        // Backfill declarant fields from legacy representative_name / representative_contact
        $legacyRepApps = DB::table('applications')
            ->whereNotNull('representative_name')
            ->where('representative_name', '!=', '')
            ->get(['id', 'representative_name', 'representative_contact']);

        foreach ($legacyRepApps as $app) {
            DB::table('applications')->where('id', $app->id)->update([
                'is_owner_declarant' => false,
                'declarant_capacity' => 'Authorized Representative',
                'declarant_name' => $app->representative_name,
                'declarant_contact' => $app->representative_contact,
            ]);
        }

        // Mark PIN status as Confirmed for already-Active technical data rows
        $activeIds = DB::table('applications')->where('status', 'Active')->pluck('id');
        if ($activeIds->isNotEmpty()) {
            DB::table('application_technical_data')
                ->whereIn('application_id', $activeIds)
                ->update(['pin_status' => 'Confirmed']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropIndex('audit_logs_entity_created_idx');
                $table->dropIndex('audit_logs_ref_created_idx');
            });
        }

        Schema::table('application_documents', function (Blueprint $table) {
            if (Schema::hasColumn('application_documents', 'review_remarks')) {
                $table->dropColumn('review_remarks');
            }
        });

        Schema::table('application_technical_data', function (Blueprint $table) {
            foreach (['pin_status', 'mapping_reference', 'ocular_inspection_date', 'technical_verification_notes', 'boundaries_verified'] as $col) {
                if (Schema::hasColumn('application_technical_data', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('application_property_details', function (Blueprint $table) {
            foreach (['property_kind', 'declared_market_value', 'property_description', 'has_source_conflict', 'source_conflict_notes'] as $col) {
                if (Schema::hasColumn('application_property_details', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('applications', function (Blueprint $table) {
            foreach ([
                'is_owner_declarant',
                'declarant_capacity',
                'declarant_name',
                'declarant_address',
                'declarant_contact',
                'prior_record_search_confirmed',
                'checklist_version',
                'held_at',
                'hold_reason',
            ] as $col) {
                if (Schema::hasColumn('applications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('taxpayers', function (Blueprint $table) {
            foreach (['citizenship', 'civil_status'] as $col) {
                if (Schema::hasColumn('taxpayers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
