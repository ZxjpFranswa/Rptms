<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('application_documents') && ! Schema::hasColumn('application_documents', 'original_file_name')) {
            Schema::table('application_documents', function (Blueprint $table) {
                $table->string('original_file_name', 255)->nullable()->after('file_name');
            });
        }

        if (Schema::hasTable('application_land_photos') && ! Schema::hasColumn('application_land_photos', 'original_file_name')) {
            Schema::table('application_land_photos', function (Blueprint $table) {
                $table->string('original_file_name', 255)->nullable()->after('file_name');
            });
        }

        if (Schema::hasTable('taxpayer_account_requests')) {
            Schema::table('taxpayer_account_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('taxpayer_account_requests', 'id_original_file_name')) {
                    $table->string('id_original_file_name', 255)->nullable()->after('id_file_name');
                }
                if (! Schema::hasColumn('taxpayer_account_requests', 'id_archived_versions')) {
                    $table->json('id_archived_versions')->nullable()->after('id_version');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('application_documents') && Schema::hasColumn('application_documents', 'original_file_name')) {
            Schema::table('application_documents', function (Blueprint $table) {
                $table->dropColumn('original_file_name');
            });
        }

        if (Schema::hasTable('application_land_photos') && Schema::hasColumn('application_land_photos', 'original_file_name')) {
            Schema::table('application_land_photos', function (Blueprint $table) {
                $table->dropColumn('original_file_name');
            });
        }

        if (Schema::hasTable('taxpayer_account_requests')) {
            $columns = array_values(array_filter([
                Schema::hasColumn('taxpayer_account_requests', 'id_original_file_name') ? 'id_original_file_name' : null,
                Schema::hasColumn('taxpayer_account_requests', 'id_archived_versions') ? 'id_archived_versions' : null,
            ]));

            if (count($columns) > 0) {
                Schema::table('taxpayer_account_requests', function (Blueprint $table) use ($columns) {
                    $table->dropColumn($columns);
                });
            }
        }
    }
};
