<?php

namespace Database\Seeders;

use App\Constants\DocumentTypes;
use App\Enums\ApplicationStatus;
use App\Enums\DocumentUploadStatus;
use App\Enums\ExemptionClaimStatus;
use App\Enums\PropertyRecordStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationLocation;
use App\Models\ApplicationPropertyDetail;
use App\Models\ApplicationTechnicalData;
use App\Models\Property;
use App\Models\Taxpayer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SampleApplicationsSeeder extends Seeder
{
    public function run(): void
    {
        $clerk = User::query()->where('username', 'clerk')->first();
        $assessor = User::query()->where('username', 'assessor')->first();

        $samples = [
            [
                'intake_ref' => 'INT-2024-001',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 1',
                'taxpayer_name' => 'Sample Taxpayer 1',
                'tin' => '100-000-001-000',
                'contact' => '09171000001',
                'email' => 'sample.taxpayer1@example.test',
                'property_type' => 'Residential',
                'property_kind' => 'Land',
                'barangay' => 'Bell (Poblacion)',
                'street' => 'Rizal Street',
                'title_type' => 'TCT',
                'title_number' => 'TCT-080-2024001',
                'total_area' => 300.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'PSD-05-2024001',
                'submission_date' => '2024-01-15',
                'status' => ApplicationStatus::UnderReview,
                'last_assessor_action' => 'Pending Review',
                'verification_status' => 'In Progress',
                'intake_completeness' => 'Complete',
            ],
            [
                'intake_ref' => 'INT-2024-002',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 2',
                'taxpayer_name' => 'Sample Taxpayer 2',
                'tin' => '100-000-002-000',
                'contact' => '09171000002',
                'email' => 'sample.taxpayer2@example.test',
                'property_type' => 'Commercial',
                'property_kind' => 'Land with Improvements',
                'barangay' => 'San Isidro (Poblacion)',
                'street' => 'Commercial Center',
                'pin' => '026-20-0009-001-01',
                'arp_number' => '026-20-0009-0001',
                'title_type' => 'TCT',
                'title_number' => 'TCT-080-2024002',
                'total_area' => 450.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'SUR-2023-012',
                'building_classification' => 'Commercial',
                'building_actual_use' => 'Commercial',
                'building_type' => 'Type I - Reinforced Concrete',
                'floors' => '2',
                'building_area' => '200',
                'year_built' => 2020,
                'submission_date' => '2024-01-10',
                'status' => ApplicationStatus::Active,
                'last_assessor_action' => 'Activated',
                'remarks' => 'All documents complete',
                'verification_status' => 'Verified',
                'intake_completeness' => 'Complete',
            ],
            [
                'intake_ref' => 'INT-2024-003',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 3',
                'taxpayer_name' => 'Sample Taxpayer 3',
                'tin' => '100-000-003-000',
                'contact' => '09171000003',
                'email' => 'sample.taxpayer3@example.test',
                'property_type' => 'Agricultural',
                'property_kind' => 'Land with Improvements',
                'barangay' => 'Barobaybay',
                'street' => 'Sitio Riverside',
                'pin' => '026-20-0001-001-01',
                'arp_number' => '026-20-0001-0001',
                'title_type' => 'OCT',
                'title_number' => 'OCT-080-2023003',
                'total_area' => 1500.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'SUR-2023-088',
                'building_classification' => 'Residential',
                'building_actual_use' => 'Residential',
                'building_type' => 'Type III - Strong Wood',
                'floors' => '1',
                'building_area' => '45',
                'year_built' => 2016,
                'submission_date' => '2024-01-20',
                'status' => ApplicationStatus::Returned,
                'last_assessor_action' => 'Returned',
                'remarks' => 'Missing updated survey plan and clearer copy of Title',
                'verification_status' => 'Deficient',
                'intake_completeness' => 'Incomplete',
            ],
            [
                'intake_ref' => 'INT-2024-004',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 4',
                'taxpayer_name' => 'Sample Taxpayer 4',
                'tin' => '100-000-004-000',
                'contact' => '09171000004',
                'email' => 'sample.taxpayer4@example.test',
                'property_type' => 'Residential',
                'property_kind' => 'Land',
                'barangay' => 'Carangcang',
                'street' => 'Zone 2 Road',
                'title_type' => 'TCT',
                'title_number' => 'TCT-080-2024004',
                'total_area' => 240.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'PSD-05-2024004',
                'submission_date' => '2024-01-18',
                'status' => ApplicationStatus::Draft,
                'verification_status' => 'Unverified',
                'intake_completeness' => 'Incomplete',
            ],
            [
                'intake_ref' => 'INT-2024-005',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 5',
                'taxpayer_name' => 'Sample Taxpayer 5',
                'tin' => '100-000-005-000',
                'contact' => '09171000005',
                'email' => 'sample.taxpayer5@example.test',
                'property_type' => 'Commercial',
                'property_kind' => 'Land',
                'barangay' => 'Casuray',
                'street' => 'National Highway',
                'pin' => '026-20-0005-001-01',
                'arp_number' => '026-20-0005-0001',
                'title_type' => 'TCT',
                'title_number' => 'TCT-080-2024005',
                'total_area' => 600.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'PSD-05-2024005',
                'submission_date' => '2024-01-12',
                'status' => ApplicationStatus::Active,
                'last_assessor_action' => 'Activated',
                'remarks' => 'Property activated for taxation',
                'verification_status' => 'Verified',
                'intake_completeness' => 'Complete',
            ],
            [
                'intake_ref' => 'INT-2024-006',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 6',
                'taxpayer_name' => 'Sample Taxpayer 6',
                'tin' => '100-000-006-000',
                'contact' => '09171000006',
                'email' => 'sample.taxpayer6@example.test',
                'property_type' => 'Residential',
                'property_kind' => 'Land',
                'barangay' => 'Santa Rosa',
                'street' => 'Barangay Road',
                'title_type' => 'Untitled',
                'total_area' => 350.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'SUR-2024-006',
                'submission_date' => '2024-01-22',
                'status' => ApplicationStatus::Rejected,
                'last_assessor_action' => 'Rejected',
                'remarks' => 'Inconsistent property details and ownership claims',
                'verification_status' => 'Deficient',
                'intake_completeness' => 'Complete',
            ],
            [
                'intake_ref' => 'INT-2024-007',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 7',
                'taxpayer_name' => 'Sample Taxpayer 7',
                'tin' => '100-000-007-000',
                'contact' => '09171000007',
                'email' => 'sample.taxpayer7@example.test',
                'property_type' => 'Residential',
                'property_kind' => 'Land',
                'barangay' => 'Bell (Poblacion)',
                'street' => 'Mabini Street',
                'title_type' => 'TCT',
                'title_number' => 'TCT-080-2024007',
                'total_area' => 420.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'PSD-05-2024007',
                'submission_date' => '2024-01-24',
                'status' => ApplicationStatus::UnderReview,
                'last_assessor_action' => 'Pending Review',
                'tax_exempt' => true,
                'exemption_notes' => 'Charitable community hall under RA 7160 Sec. 234(b)',
                'verification_status' => 'Unverified',
                'intake_completeness' => 'Complete',
            ],
            [
                'intake_ref' => 'INT-2024-008',
                'first_name' => 'Sample',
                'last_name' => 'Taxpayer 8',
                'taxpayer_name' => 'Sample Taxpayer 8',
                'tin' => '100-000-008-000',
                'contact' => '09171000008',
                'email' => 'sample.taxpayer8@example.test',
                'property_type' => 'Commercial',
                'property_kind' => 'Land',
                'barangay' => 'San Isidro (Poblacion)',
                'street' => 'Market Avenue',
                'title_type' => 'TCT',
                'title_number' => 'TCT-080-2024008',
                'total_area' => 520.00,
                'area_unit' => 'sq.m',
                'survey_number' => 'PSD-05-2024008',
                'submission_date' => '2024-01-24',
                'status' => ApplicationStatus::UnderReview,
                'last_assessor_action' => 'Pending Review',
                'verification_status' => 'Unverified',
                'intake_completeness' => 'Complete',
            ],
        ];

        DB::table('applications_intake_seq')->updateOrInsert(['year' => 2024], ['last_seq' => 8]);

        foreach ($samples as $row) {
            $taxpayer = Taxpayer::updateOrCreate(
                ['email' => $row['email']],
                [
                    'owner_type' => 'Individual',
                    'last_name' => $row['last_name'],
                    'first_name' => $row['first_name'],
                    'middle_name' => null,
                    'citizenship' => 'Filipino',
                    'tin' => $row['tin'],
                    'address' => "{$row['street']}, {$row['barangay']}, Magarao, Camarines Sur",
                    'contact' => $row['contact'],
                ],
            );

            $isExempt = (bool) ($row['tax_exempt'] ?? false);
            $isActive = $row['status'] === ApplicationStatus::Active;
            $claimStatus = ! $isExempt
                ? ExemptionClaimStatus::None
                : ($isActive ? ExemptionClaimStatus::VerifiedClaim : ExemptionClaimStatus::PendingReview);

            $application = Application::updateOrCreate(
                ['intake_ref' => $row['intake_ref']],
                [
                    'transaction_type' => 'New Property Registration',
                    'taxpayer_id' => $taxpayer->id,
                    'taxpayer_name' => $row['taxpayer_name'],
                    'property_type' => $row['property_type'],
                    'barangay' => $row['barangay'],
                    'submission_date' => $row['submission_date'],
                    'status' => $row['status'],
                    'verification_status' => $row['verification_status'],
                    'intake_completeness' => $row['intake_completeness'],
                    'last_assessor_action' => $row['last_assessor_action'] ?? null,
                    'remarks' => $row['remarks'] ?? '',
                    'tax_exempt' => $isExempt,
                    'exemption_claim_status' => $claimStatus,
                    'exemption_claimed_at' => $isExempt ? now() : null,
                    'exemption_notes' => $row['exemption_notes'] ?? null,
                    'is_owner_declarant' => true,
                    'declarant_capacity' => 'Owner',
                    'prior_record_search_confirmed' => $row['status'] !== ApplicationStatus::Draft,
                    'checklist_version' => 1,
                    'created_by' => $clerk?->id,
                    'reviewed_by' => in_array($row['status'], [ApplicationStatus::Active, ApplicationStatus::Returned, ApplicationStatus::Rejected], true) ? $assessor?->id : null,
                    'approved_at' => $isActive ? now() : null,
                ],
            );

            ApplicationPropertyDetail::updateOrCreate(
                ['application_id' => $application->id],
                [
                    'pin' => $row['pin'] ?? null,
                    'arp_number' => $row['arp_number'] ?? null,
                    'title_type' => $row['title_type'] ?? 'TCT',
                    'title_number' => $row['title_number'] ?? null,
                    'property_kind' => $row['property_kind'] ?? 'Land',
                    'land_classification' => $row['property_type'],
                    'actual_use' => $row['property_type'],
                    'total_area' => $row['total_area'],
                    'area_unit' => $row['area_unit'] ?? 'sq.m',
                    'survey_number' => $row['survey_number'] ?? null,
                ],
            );

            ApplicationLocation::updateOrCreate(
                ['application_id' => $application->id],
                [
                    'street' => $row['street'],
                    'barangay' => $row['barangay'],
                    'municipality' => 'Magarao',
                    'province' => 'Camarines Sur',
                    'zip' => '4403',
                ],
            );

            ApplicationTechnicalData::updateOrCreate(
                ['application_id' => $application->id],
                [
                    'north_boundary' => 'Municipal Road',
                    'south_boundary' => 'Adjacent Parcel',
                    'east_boundary' => 'Barangay Street',
                    'west_boundary' => 'Creek / Adjoining Lot',
                    'area_measurement' => (string) $row['total_area'],
                    'survey_reference' => $row['survey_number'] ?? null,
                    'building_type' => $row['building_type'] ?? null,
                    'building_classification' => $row['building_classification'] ?? null,
                    'building_actual_use' => $row['building_actual_use'] ?? null,
                    'floors' => $row['floors'] ?? null,
                    'building_area' => $row['building_area'] ?? null,
                    'year_built' => $row['year_built'] ?? null,
                    'pin_status' => $isActive ? 'Confirmed' : (! empty($row['pin']) ? 'Proposed' : 'Pending'),
                    'boundaries_verified' => $isActive,
                ],
            );

            if ($row['intake_ref'] === 'INT-2024-002') {
                $tpUser = User::where('username', 'taxpayer')->first();
                if ($tpUser) {
                    $tpUser->taxpayer_id = $taxpayer->id;
                    $tpUser->save();
                }
            }

            foreach (DocumentTypes::REGISTRATION_SLOTS as $type) {
                ApplicationDocument::updateOrCreate(
                    ['application_id' => $application->id, 'type' => $type, 'is_current' => true],
                    ['upload_status' => DocumentUploadStatus::Pending, 'version' => 1],
                );
            }

            if ($isActive) {
                $pin = $row['pin'] ?? ('026-20-0001-001-0' . substr($row['intake_ref'], -1));

                $property = Property::updateOrCreate(
                    ['pin' => $pin],
                    [
                        'arp_number' => $row['arp_number'] ?? null,
                        'taxpayer_id' => $taxpayer->id,
                        'declared_owner_name' => $application->taxpayer_name,
                        'property_kind' => $row['property_kind'] ?? 'Land',
                        'barangay' => $row['barangay'],
                        'street' => $row['street'],
                        'municipality' => 'Magarao',
                        'province' => 'Camarines Sur',
                        'zip' => '4403',
                        'title_type' => $row['title_type'] ?? 'TCT',
                        'title_number' => $row['title_number'] ?? null,
                        'survey_number' => $row['survey_number'] ?? null,
                        'declared_classification' => $row['property_type'],
                        'declared_actual_use' => $row['property_type'],
                        'total_area' => $row['total_area'],
                        'area_unit' => $row['area_unit'] ?? 'sq.m',
                        'north_boundary' => 'Municipal Road',
                        'south_boundary' => 'Adjacent Parcel',
                        'east_boundary' => 'Barangay Street',
                        'west_boundary' => 'Creek / Adjoining Lot',
                        'record_status' => PropertyRecordStatus::Active,
                        'taxability_status' => 'Taxable',
                        'exemption_claim_status' => $claimStatus,
                        'origin_application_id' => $application->id,
                        'approved_by' => $assessor?->id,
                        'activated_at' => now(),
                    ],
                );
                $application->property_id = $property->id;
                $application->save();
            }

            if ($row['intake_ref'] === 'INT-2024-001') {
                $this->seedDoc($application->id, 'Title', DocumentUploadStatus::Verified, 'title.pdf');
                $this->seedDoc($application->id, 'Tax Declaration', DocumentUploadStatus::Verified, 'tax_dec.pdf');
                $this->seedDoc($application->id, 'Survey Plan', DocumentUploadStatus::Uploaded, 'survey.pdf');
                $this->seedDoc($application->id, 'Government ID', DocumentUploadStatus::Verified, 'id.jpg');
            }
        }
    }

    private function seedDoc(string $applicationId, string $type, DocumentUploadStatus $status, string $fileName): void
    {
        ApplicationDocument::query()
            ->where('application_id', $applicationId)
            ->where('type', $type)
            ->where('is_current', true)
            ->update([
                'upload_status' => $status,
                'file_name' => $fileName,
                'file_size' => 100000,
                'mime_type' => str_ends_with($fileName, '.pdf') ? 'application/pdf' : 'image/jpeg',
                'uploaded_at' => now(),
            ]);
    }
}
