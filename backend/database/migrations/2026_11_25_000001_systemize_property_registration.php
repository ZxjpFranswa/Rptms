<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxpayers', function (Blueprint $table) {
            $table->string('owner_type', 60)->default('Individual')->after('id');
            $table->string('corporate_name')->nullable()->after('owner_type');
            $table->string('suffix', 20)->nullable()->after('middle_name');
            $table->string('email')->nullable()->change();
            $table->softDeletes();

            $table->index(['last_name', 'first_name'], 'taxpayers_name_idx');
            $table->index('email', 'taxpayers_email_idx');
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->string('intake_completeness', 30)->default('Incomplete')->after('verification_status');
            $table->string('last_action', 100)->nullable()->after('last_assessor_action');
            $table->string('last_actor_role', 60)->nullable()->after('last_action');
            $table->text('correction_notes')->nullable()->after('remarks');
            $table->string('representative_name')->nullable()->after('exemption_notes');
            $table->string('representative_contact', 50)->nullable()->after('representative_name');
            $table->string('sworn_statement_no', 100)->nullable()->after('representative_contact');
            $table->date('sworn_statement_date')->nullable()->after('sworn_statement_no');
            $table->uuid('reviewed_by')->nullable()->after('created_by')->index();
            $table->timestamp('reviewed_at')->nullable()->after('submitted_at');
            $table->timestamp('approved_at')->nullable()->after('reviewed_at');
            $table->timestamp('rejected_at')->nullable()->after('approved_at');
            $table->unsignedInteger('return_count')->default(0)->after('rejected_at');
            $table->softDeletes();

            $table->index('barangay', 'applications_barangay_idx');
            $table->index('property_type', 'applications_property_type_idx');
            $table->index('submission_date', 'applications_submission_date_idx');
            $table->index('updated_at', 'applications_updated_at_idx');
        });

        Schema::table('application_property_details', function (Blueprint $table) {
            $table->string('pin')->nullable()->change();
            $table->string('arp_number')->nullable()->change();
            $table->string('title_type', 60)->nullable()->after('arp_number');
            $table->string('title_number', 120)->nullable()->after('title_type');
            $table->date('title_date')->nullable()->after('title_number');
            $table->string('area_unit', 20)->default('sq.m')->after('total_area');
            $table->string('cadastral_lot_no', 100)->nullable()->after('survey_number');
            $table->string('block_no', 100)->nullable()->after('cadastral_lot_no');

            $table->index('pin', 'app_prop_pin_idx');
            $table->index('arp_number', 'app_prop_arp_idx');
            $table->index('title_number', 'app_prop_title_num_idx');
        });

        Schema::table('application_locations', function (Blueprint $table) {
            $table->string('street')->nullable()->change();
            $table->string('sitio_purok')->nullable()->after('street');
            $table->index('barangay', 'app_loc_barangay_idx');
        });

        // Add new columns and composite index starting with application_id FIRST so InnoDB
        // has a backing index for the application_id FK before dropping the unique index.
        Schema::table('application_documents', function (Blueprint $table) {
            $table->uuid('uploaded_by')->nullable()->after('uploaded_at')->index();
            $table->text('rejection_remarks')->nullable()->after('verified_at');
            $table->string('document_ref_no', 120)->nullable()->after('rejection_remarks');
            $table->date('issued_date')->nullable()->after('document_ref_no');
            $table->boolean('is_certified_true_copy')->default(false)->after('issued_date');
            $table->string('sha256_hash', 64)->nullable()->after('is_certified_true_copy');
            $table->unsignedInteger('version')->default(1)->after('sha256_hash');
            $table->boolean('is_current')->default(true)->after('version');
            $table->softDeletes();

            $table->index(['application_id', 'type', 'is_current'], 'app_docs_app_type_current_idx');
        });

        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropUnique(['application_id', 'type']);
        });

        Schema::table('application_status_history', function (Blueprint $table) {
            $table->index(['application_id', 'created_at'], 'app_status_history_app_created_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('user_role', 60)->nullable()->after('user_name');
            $table->string('entity_type', 60)->nullable()->after('action');
            $table->uuid('entity_id')->nullable()->after('entity_type');
            $table->string('entity_ref', 120)->nullable()->after('entity_id');
            $table->text('previous_value')->nullable()->change();
            $table->text('new_value')->nullable()->change();
            $table->json('old_values')->nullable()->after('new_value');
            $table->json('new_values')->nullable()->after('old_values');

            $table->index('created_at', 'audit_logs_created_at_idx');
            $table->index('action', 'audit_logs_action_idx');
            $table->index(['entity_type', 'entity_id'], 'audit_logs_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_created_at_idx');
            $table->dropIndex('audit_logs_action_idx');
            $table->dropIndex('audit_logs_entity_idx');
            $table->dropColumn([
                'user_role',
                'entity_type',
                'entity_id',
                'entity_ref',
                'old_values',
                'new_values',
            ]);
        });

        Schema::table('application_status_history', function (Blueprint $table) {
            $table->dropIndex('app_status_history_app_created_idx');
        });

        Schema::table('application_documents', function (Blueprint $table) {
            $table->unique(['application_id', 'type']);
        });

        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropIndex('app_docs_app_type_current_idx');
            $table->dropIndex(['uploaded_by']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'uploaded_by',
                'rejection_remarks',
                'document_ref_no',
                'issued_date',
                'is_certified_true_copy',
                'sha256_hash',
                'version',
                'is_current',
            ]);
        });

        Schema::table('application_locations', function (Blueprint $table) {
            $table->dropIndex('app_loc_barangay_idx');
            $table->dropColumn('sitio_purok');
        });

        Schema::table('application_property_details', function (Blueprint $table) {
            $table->dropIndex('app_prop_pin_idx');
            $table->dropIndex('app_prop_arp_idx');
            $table->dropIndex('app_prop_title_num_idx');
            $table->dropColumn([
                'title_type',
                'title_number',
                'title_date',
                'area_unit',
                'cadastral_lot_no',
                'block_no',
            ]);
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex('applications_barangay_idx');
            $table->dropIndex('applications_property_type_idx');
            $table->dropIndex('applications_submission_date_idx');
            $table->dropIndex('applications_updated_at_idx');
            $table->dropIndex(['reviewed_by']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'intake_completeness',
                'last_action',
                'last_actor_role',
                'correction_notes',
                'representative_name',
                'representative_contact',
                'sworn_statement_no',
                'sworn_statement_date',
                'reviewed_by',
                'reviewed_at',
                'approved_at',
                'rejected_at',
                'return_count',
            ]);
        });

        Schema::table('taxpayers', function (Blueprint $table) {
            $table->dropIndex('taxpayers_name_idx');
            $table->dropIndex('taxpayers_email_idx');
            $table->dropSoftDeletes();
            $table->dropColumn([
                'owner_type',
                'corporate_name',
                'suffix',
            ]);
        });
    }
};
