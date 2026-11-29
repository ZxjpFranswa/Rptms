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
        if (! Schema::hasTable('properties')) {
            Schema::create('properties', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('pin', 60)->unique();
                $table->string('arp_number', 60)->nullable()->index();
                $table->foreignUuid('taxpayer_id')->nullable()->constrained('taxpayers')->nullOnDelete();
                $table->string('declared_owner_name', 255);
                $table->string('property_kind', 60)->default('Land');
                $table->string('barangay', 120)->index();
                $table->string('street', 255)->nullable();
                $table->string('sitio_purok', 255)->nullable();
                $table->string('municipality', 120)->default('Magarao');
                $table->string('province', 120)->default('Camarines Sur');
                $table->string('zip', 20)->default('4403');
                $table->string('title_type', 60)->nullable();
                $table->string('title_number', 120)->nullable()->index();
                $table->date('title_date')->nullable();
                $table->string('survey_number', 120)->nullable()->index();
                $table->string('cadastral_lot_no', 100)->nullable();
                $table->string('block_no', 100)->nullable();
                $table->string('declared_classification', 100)->default('Residential');
                $table->string('declared_actual_use', 150)->nullable();
                $table->decimal('declared_market_value', 15, 2)->nullable();
                $table->text('property_description')->nullable();
                $table->decimal('total_area', 12, 2)->default(0);
                $table->string('area_unit', 20)->default('sq.m');
                $table->string('north_boundary', 255)->nullable();
                $table->string('south_boundary', 255)->nullable();
                $table->string('east_boundary', 255)->nullable();
                $table->string('west_boundary', 255)->nullable();
                $table->string('record_status', 30)->default('Active')->index();
                $table->string('taxability_status', 30)->default('Taxable');
                $table->string('exemption_claim_status', 30)->default('None');
                $table->foreignUuid('origin_application_id')->nullable()->constrained('applications')->nullOnDelete();
                $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('activated_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'transaction_type')) {
                $table->string('transaction_type', 60)->default('New Property Registration')->after('intake_ref');
            }
            if (! Schema::hasColumn('applications', 'property_id')) {
                $table->foreignUuid('property_id')->nullable()->after('taxpayer_id')->constrained('properties')->nullOnDelete();
            }
            if (! Schema::hasColumn('applications', 'exemption_claim_status')) {
                $table->string('exemption_claim_status', 30)->default('None')->after('tax_exempt');
            }
            if (! Schema::hasColumn('applications', 'exemption_claimed_at')) {
                $table->timestamp('exemption_claimed_at')->nullable()->after('exemption_claim_status');
            }
        });

        if (Schema::hasTable('assessments') && ! Schema::hasColumn('assessments', 'property_id')) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->foreignUuid('property_id')->nullable()->after('application_id')->constrained('properties')->nullOnDelete();
            });
        }

        // Backfill exemption_claim_status and Property Master Records for pre-existing Active applications
        $applications = DB::table('applications')->whereNull('deleted_at')->get();
        foreach ($applications as $app) {
            $isActive = $app->status === 'Active';
            $isExemptClaim = (bool) $app->tax_exempt;

            $claimStatus = 'None';
            if ($isExemptClaim) {
                $claimStatus = $isActive ? 'Verified_Claim' : 'Pending_Review';
            }

            $updates = [
                'exemption_claim_status' => $claimStatus,
                'exemption_claimed_at' => $isExemptClaim ? ($app->created_at ?? now()) : null,
            ];

            if ($isActive && empty($app->property_id)) {
                $detail = DB::table('application_property_details')->where('application_id', $app->id)->first();
                $loc = DB::table('application_locations')->where('application_id', $app->id)->first();
                $tech = DB::table('application_technical_data')->where('application_id', $app->id)->first();

                $rawPin = trim((string) ($detail->pin ?? ''));
                $pin = $rawPin !== '' ? $rawPin : ('LEGACY-' . ($app->intake_ref ?: substr($app->id, 0, 8)));

                if (DB::table('properties')->where('pin', $pin)->exists()) {
                    $pin = $pin . '-' . substr($app->id, 0, 8);
                }

                // Preserve already-authorized assessment taxability if present; otherwise default to Taxable
                $authorizedTaxability = 'Taxable';
                if (Schema::hasTable('assessments')) {
                    $authAssessment = DB::table('assessments')
                        ->where('application_id', $app->id)
                        ->where('status', 'Authorized')
                        ->first();
                    if ($authAssessment && ! empty($authAssessment->taxability_status)) {
                        $authorizedTaxability = $authAssessment->taxability_status;
                    }
                }

                $propertyId = (string) Str::uuid();
                DB::table('properties')->insert([
                    'id' => $propertyId,
                    'pin' => $pin,
                    'arp_number' => $detail->arp_number ?? null,
                    'taxpayer_id' => $app->taxpayer_id,
                    'declared_owner_name' => $app->taxpayer_name ?: 'Registered Owner',
                    'property_kind' => 'Land',
                    'barangay' => ($loc->barangay ?? '') !== '' ? $loc->barangay : ($app->barangay ?: 'Bell (Poblacion)'),
                    'street' => $loc->street ?? null,
                    'sitio_purok' => $loc->sitio_purok ?? null,
                    'municipality' => ($loc->municipality ?? '') !== '' ? $loc->municipality : 'Magarao',
                    'province' => ($loc->province ?? '') !== '' ? $loc->province : 'Camarines Sur',
                    'zip' => ($loc->zip ?? '') !== '' ? $loc->zip : '4403',
                    'title_type' => $detail->title_type ?? null,
                    'title_number' => $detail->title_number ?? null,
                    'title_date' => $detail->title_date ?? null,
                    'survey_number' => $detail->survey_number ?? null,
                    'cadastral_lot_no' => $detail->cadastral_lot_no ?? null,
                    'block_no' => $detail->block_no ?? null,
                    'declared_classification' => ($detail->land_classification ?? '') !== '' ? $detail->land_classification : ($app->property_type ?: 'Residential'),
                    'declared_actual_use' => ($detail->actual_use ?? '') !== '' ? $detail->actual_use : null,
                    'declared_market_value' => null,
                    'property_description' => null,
                    'total_area' => (float) ($detail->total_area ?? 0),
                    'area_unit' => ($detail->area_unit ?? '') !== '' ? $detail->area_unit : 'sq.m',
                    'north_boundary' => $tech->north_boundary ?? null,
                    'south_boundary' => $tech->south_boundary ?? null,
                    'east_boundary' => $tech->east_boundary ?? null,
                    'west_boundary' => $tech->west_boundary ?? null,
                    'record_status' => 'Active',
                    'taxability_status' => $authorizedTaxability,
                    'exemption_claim_status' => $claimStatus,
                    'origin_application_id' => $app->id,
                    'approved_by' => $app->reviewed_by,
                    'activated_at' => $app->approved_at ?? $app->updated_at ?? now(),
                    'created_at' => $app->created_at ?? now(),
                    'updated_at' => now(),
                ]);

                $updates['property_id'] = $propertyId;

                if (Schema::hasTable('assessments')) {
                    DB::table('assessments')
                        ->where('application_id', $app->id)
                        ->update(['property_id' => $propertyId]);
                }
            }

            DB::table('applications')->where('id', $app->id)->update($updates);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assessments') && Schema::hasColumn('assessments', 'property_id')) {
            Schema::table('assessments', function (Blueprint $table) {
                $table->dropConstrainedForeignId('property_id');
            });
        }

        Schema::table('applications', function (Blueprint $table) {
            if (Schema::hasColumn('applications', 'property_id')) {
                $table->dropConstrainedForeignId('property_id');
            }
            foreach (['transaction_type', 'exemption_claim_status', 'exemption_claimed_at'] as $col) {
                if (Schema::hasColumn('applications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('properties');
    }
};
