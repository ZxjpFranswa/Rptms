<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Widen total_area to decimal(14,4) so hectares retain exact 1 sq.m precision (0.0001 ha = 1 sq.m)
        Schema::disableForeignKeyConstraints();
        try {
            if (Schema::hasTable('application_property_details')) {
                Schema::table('application_property_details', function (Blueprint $table) {
                    $table->decimal('total_area', 14, 4)->default(0)->change();
                });
            }

            if (Schema::hasTable('properties')) {
                Schema::table('properties', function (Blueprint $table) {
                    $table->decimal('total_area', 14, 4)->default(0)->change();
                });
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            if (Schema::hasTable('application_property_details')) {
                Schema::table('application_property_details', function (Blueprint $table) {
                    $table->decimal('total_area', 12, 2)->default(0)->change();
                });
            }

            if (Schema::hasTable('properties')) {
                Schema::table('properties', function (Blueprint $table) {
                    $table->decimal('total_area', 12, 2)->default(0)->change();
                });
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};
