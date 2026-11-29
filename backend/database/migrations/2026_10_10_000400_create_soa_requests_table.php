<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('soa_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tax_declaration_id')->constrained('tax_declarations')->cascadeOnDelete();
            $table->foreignUuid('taxpayer_id')->nullable()->constrained('taxpayers')->nullOnDelete();
            $table->foreignUuid('requested_by')->constrained('users');
            $table->unsignedTinyInteger('target_quarter')->default(4); // e.g. 1, 2, 3, 4
            $table->text('reason')->nullable();
            $table->string('status')->default('Pending'); // Pending, Fulfilled, Rejected
            $table->foreignUuid('statement_of_account_id')->nullable()->constrained('statements_of_account')->nullOnDelete();
            $table->foreignUuid('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->text('clerk_remarks')->nullable();
            $table->timestamps();

            $table->index(['tax_declaration_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('soa_requests');
    }
};
