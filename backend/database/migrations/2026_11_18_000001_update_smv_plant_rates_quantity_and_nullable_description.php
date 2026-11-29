<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smv_plant_rates', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->after('unit');
            $table->string('description', 255)->nullable()->change();
            $table->string('unit', 50)->nullable()->default('Quantity')->change();
        });
    }

    public function down(): void
    {
        Schema::table('smv_plant_rates', function (Blueprint $table) {
            $table->dropColumn('quantity');
            $table->string('description', 255)->nullable(false)->change();
            $table->string('unit', 50)->nullable(false)->change();
        });
    }
};
