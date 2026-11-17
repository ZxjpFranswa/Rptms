<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smv_assessment_levels', function (Blueprint $table) {
            $table->dropIndex('smv_assessment_level_lookup');
            $table->dropColumn('sort_order');
            $table->index(['item_type', 'actual_use'], 'smv_assessment_level_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('smv_assessment_levels', function (Blueprint $table) {
            $table->dropIndex('smv_assessment_level_lookup');
            $table->unsignedInteger('sort_order')->default(0);
            $table->index(['item_type', 'actual_use', 'sort_order'], 'smv_assessment_level_lookup');
        });
    }
};
