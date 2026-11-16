<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statements_of_account', function (Blueprint $table) {
            $table->unsignedSmallInteger('batch_tax_year')->nullable();
            $table->unsignedTinyInteger('batch_quarter')->nullable();
            $table->unique(
                ['tax_declaration_id', 'batch_tax_year', 'batch_quarter'],
                'soa_quarterly_batch_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('statements_of_account', function (Blueprint $table) {
            $table->dropUnique('soa_quarterly_batch_unique');
            $table->dropColumn(['batch_tax_year', 'batch_quarter']);
        });
    }
};
