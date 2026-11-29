<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxpayer_account_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();

            // Claimed owner / entity identity
            $table->string('owner_type', 60)->default('Individual');
            $table->string('corporate_name')->nullable();
            $table->string('last_name')->default('');
            $table->string('first_name')->default('');
            $table->string('middle_name')->nullable();
            $table->string('suffix', 20)->nullable();
            $table->string('tin', 30)->nullable()->index();
            $table->string('contact', 50);
            $table->text('address');
            $table->string('claimed_reference', 120)->nullable();

            // Uploaded valid Government ID metadata (stored on private local disk)
            $table->string('id_document_type', 80);
            $table->string('id_file_name');
            $table->unsignedBigInteger('id_file_size');
            $table->string('id_mime_type', 100);
            $table->string('id_storage_path');
            $table->string('id_sha256_hash', 64)->nullable();
            $table->unsignedInteger('id_version')->default(1);
            $table->timestamp('privacy_consent_at');

            // Clerk review & linking workflow
            $table->string('status', 30)->default('Pending')->index();
            $table->uuid('linked_taxpayer_id')->nullable()->index();
            $table->uuid('reviewed_by')->nullable()->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_remarks')->nullable();

            // Municipal Assessor oversight suspension
            $table->uuid('suspended_by')->nullable()->index();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();

            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taxpayer_account_requests');
    }
};
