<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\DocumentUploadStatus;
use App\Enums\ExemptionClaimStatus;
use App\Enums\PropertyRecordStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationLocation;
use App\Models\ApplicationPropertyDetail;
use App\Models\ApplicationTechnicalData;
use App\Models\AuditLog;
use App\Models\Property;
use App\Models\Taxpayer;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AssessmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApplicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $assessor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->clerk = User::factory()->create([
            'username' => 'clerk',
            'full_name' => 'Maria Clerk',
            'role' => UserRole::AssessmentClerk,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->assessor = User::factory()->create([
            'username' => 'assessor',
            'full_name' => 'Jose Assessor',
            'role' => UserRole::MunicipalAssessor,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);
    }

    public function test_assessor_can_approve_application_after_verifying_required_documents_and_confirming_pin(): void
    {
        $application = $this->createUnderReviewApplicationWithDocs(pin: null, titleType: 'TCT');

        Sanctum::actingAs($this->assessor);

        // Blocked before required documents are verified
        $this->postJson("/api/applications/{$application->id}/approve", [
            'remarks' => 'Attempting premature approval',
            'pin' => '026-20-0001-001-01',
        ])->assertStatus(422)->assertJsonValidationErrors(['documents']);

        // Verify required documents (Survey Plan & Title)
        $this->patchJson("/api/applications/{$application->id}/documents/Survey%20Plan", [
            'uploadStatus' => 'Verified',
            'reviewRemarks' => 'Matched original approved survey plan presented at counter.',
        ])->assertOk()
            ->assertJsonPath('reviewRemarks', 'Matched original approved survey plan presented at counter.');

        $this->patchJson("/api/applications/{$application->id}/documents/Title", [
            'uploadStatus' => 'Verified',
        ])->assertOk();

        // Blocked if PIN is still blank
        $this->postJson("/api/applications/{$application->id}/approve", [
            'remarks' => 'Missing PIN',
        ])->assertStatus(422)->assertJsonValidationErrors(['pin']);

        // Blocked if PIN format is invalid
        $this->postJson("/api/applications/{$application->id}/approve", [
            'remarks' => 'Malformed PIN',
            'pin' => 'INVALID-PIN-TEXT',
        ])->assertStatus(422)->assertJsonValidationErrors(['pin']);

        // Succeeds when Assessor assigns/confirms valid BLGF PIN & establishes Property Master Record
        $response = $this->postJson("/api/applications/{$application->id}/approve", [
            'remarks' => 'All documents verified and PIN assigned',
            'pin' => '026-20-0001-001-01',
            'arpNumber' => '026-20-0001',
            'mappingReference' => 'Sec-12 / Sheet-03',
            'boundariesVerified' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value)
            ->assertJsonPath('property.pin', '026-20-0001-001-01')
            ->assertJsonPath('property.arpNumber', '026-20-0001')
            ->assertJsonPath('technical.pinStatus', 'Confirmed')
            ->assertJsonPath('technical.mappingReference', 'Sec-12 / Sheet-03')
            ->assertJsonPath('technical.boundariesVerified', true)
            ->assertJsonPath('verificationStatus', 'Verified')
            ->assertJsonPath('lastAssessorAction', 'Activated')
            ->assertJsonPath('propertyRecord.pin', '026-20-0001-001-01')
            ->assertJsonPath('propertyRecord.recordStatus', PropertyRecordStatus::Active->value)
            ->assertJsonPath('propertyRecord.taxabilityStatus', 'Taxable');

        $this->assertNotEmpty($response->json('propertyId'));
        $this->assertNotEmpty($response->json('statusHistory'));

        // Official Property Master Record exists in `properties` and is queryable via /api/properties
        $this->assertDatabaseHas('properties', [
            'pin' => '026-20-0001-001-01',
            'origin_application_id' => $application->id,
            'record_status' => 'Active',
            'taxability_status' => 'Taxable',
        ]);

        $this->getJson('/api/properties?search=026-20-0001-001-01')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.pin', '026-20-0001-001-01');

        // Audit logs record both Application activation/TD issuance and Property Master establishment
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'Application',
            'entity_id' => $application->id,
            'entity_ref' => $application->intake_ref,
            'action' => 'Approved & Issued Tax Declaration',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'Property',
            'entity_ref' => '026-20-0001-001-01',
            'action' => 'Established Property Master Record',
        ]);
        $this->assertNotEmpty($response->json('assessmentSummary.tdNumber'));

        // Clerk receives notification
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $this->clerk->id,
            'type' => 'registration_approved',
        ]);
    }

    public function test_untitled_property_requires_blgf_v2_checklist_and_full_lifecycle_works(): void
    {
        Sanctum::actingAs($this->clerk);

        // 1. Create Draft without PIN/ARP, without email, and without actualUse (optional at registration)
        $createRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'propertyType' => 'Agricultural',
            'priorRecordSearchConfirmed' => true,
            'taxpayer' => [
                'ownerType' => 'Individual',
                'lastName' => 'Reyes',
                'firstName' => 'Pedro',
                'citizenship' => 'Filipino',
                'civilStatus' => 'Married',
                'address' => 'Sitio Riverside, Barobaybay, Magarao',
                'contact' => '09171234567',
                'email' => null,
            ],
            'property' => [
                'titleType' => 'Untitled',
                'propertyKind' => 'Land',
                'landClassification' => 'Agricultural',
                'declaredMarketValue' => 450000.00,
                'propertyDescription' => 'Irrigated riceland with perimeter dike',
                'totalArea' => 1.7505,
                'areaUnit' => 'hectares',
                'surveyNumber' => 'SUR-2026-045',
            ],
            'location' => [
                'sitioPurok' => 'Sitio Riverside',
                'barangay' => 'Barobaybay',
                'municipality' => 'Magarao',
                'province' => 'Camarines Sur',
                'zip' => '4403',
            ],
            'technical' => [
                'northBoundary' => 'Irrigation Canal',
                'southBoundary' => 'Lot 18 (Santos)',
                'eastBoundary' => 'Barangay Road',
                'westBoundary' => 'Barobaybay Creek',
                'mappingReference' => 'Sec. 001 / Map 04',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('status', ApplicationStatus::Draft->value)
            ->assertJsonPath('checklistVersion', 2)
            ->assertJsonPath('property.surveyNumber', 'SUR-2026-045')
            ->assertJsonPath('property.totalArea', '1.7505')
            ->assertJsonPath('property.totalAreaSqm', 17505)
            ->assertJsonPath('property.declaredMarketValue', '450000.00')
            ->assertJsonPath('taxpayer.citizenship', 'Filipino')
            ->assertJsonPath('requiredDocuments', [
                'Affidavit',
                'Survey Plan',
            ]);

        $appId = $createRes->json('id');

        // 2. Submit Draft without docs -> blocked (requires both untitled docs)
        $this->postJson("/api/applications/{$appId}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['documents']);

        // 3. Upload all 2 required docs for untitled parcel
        foreach (['Affidavit', 'Survey Plan'] as $docType) {
            $this->post("/api/applications/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create(str_replace(' ', '_', strtolower($docType)).'.pdf', 120, 'application/pdf'),
                'documentRefNo' => 'REF-2026-01',
                'isCertifiedTrueCopy' => true,
            ])->assertCreated();
        }

        // 3b. Metadata can be updated independently via PATCH .../meta without re-uploading
        $this->patchJson("/api/applications/{$appId}/documents/Affidavit/meta", [
            'documentRefNo' => 'AFF-2026-UPDATED',
            'issuedDate' => '2026-10-15',
            'isCertifiedTrueCopy' => true,
        ])->assertOk()
            ->assertJsonPath('documentRefNo', 'AFF-2026-UPDATED')
            ->assertJsonPath('issuedDate', '2026-10-15');

        // 3c. Assign valid BLGF PIN & initialize Draft Appraisal before submitting unified packet
        $this->patchJson("/api/applications/{$appId}", [
            'property' => [
                'pin' => '026-20-0001-01-01', // Also tests 2-digit section PIN acceptance
            ],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")
            ->assertOk();

        // 4. Submit Draft -> succeeds and reflects Clerk-verified counter uploads
        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('intakeCompleteness', 'Complete')
            ->assertJsonPath('verificationStatus', 'Verified');

        $this->assertTrue(
            UserNotification::where('user_id', $this->assessor->id)
                ->where('type', 'registration_pending')
                ->exists()
        );

        // 5. Assessor review-by-exception approval (no redundant re-verification needed) & hectares -> 17505 sq.m check
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/approve", [
            'pin' => '026-20-0001-01-01',
            'remarks' => 'Verified untitled agricultural lot',
        ])->assertOk()
            ->assertJsonPath('assessmentSummary.status', 'Authorized');

        Sanctum::actingAs($this->clerk);
        $this->getJson('/api/assessments?search=Reyes')
            ->assertOk()
            ->assertJsonPath('data.0.area_unit', 'hectares')
            ->assertJsonPath('data.0.declared_area', 1.7505)
            ->assertJsonPath('data.0.total_area', 17505)
            ->assertJsonPath('data.0.total_area_sqm', 17505);
    }

    public function test_non_owner_declarant_requires_details_and_authorization_spa_document(): void
    {
        Sanctum::actingAs($this->clerk);

        $draft = $this->postJson('/api/applications', [
            'asDraft' => true,
            'priorRecordSearchConfirmed' => true,
            'isOwnerDeclarant' => false,
            'declarantCapacity' => 'Attorney-in-Fact',
            'declarantName' => 'Roberto Representative',
            'declarantAddress' => 'Poblacion, Magarao',
            'declarantContact' => '09179998888',
            'taxpayer' => [
                'ownerType' => 'Individual',
                'lastName' => 'Mendoza',
                'firstName' => 'Clara',
                'address' => 'Bell (Poblacion), Magarao',
                'contact' => '09171112222',
            ],
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-2026-777',
                'landClassification' => 'Residential',
                'totalArea' => 200,
            ],
            'location' => [
                'street' => 'Mabini St.',
                'barangay' => 'Bell (Poblacion)',
            ],
            'technical' => [
                'northBoundary' => 'Mabini Street',
                'southBoundary' => 'Lot 22',
                'eastBoundary' => 'Lot 20',
                'westBoundary' => 'Lot 19',
                'mappingReference' => 'Sec. 002 / Map 01',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ])->assertCreated()
            ->assertJsonPath('isOwnerDeclarant', false)
            ->assertJsonPath('declarantCapacity', 'Attorney-in-Fact')
            ->assertJsonPath('requiredDocuments', [
                'Title',
                'Survey Plan',
                'Authorization (SPA)',
            ]);

        $appId = $draft->json('id');

        // Uploading only Title and Survey Plan still blocks because Authorization (SPA) is missing
        foreach (['Title', 'Survey Plan'] as $docType) {
            $this->post("/api/applications/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
            ])->assertCreated();
        }

        $this->postJson("/api/applications/{$appId}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['documents']);

        // Upload Authorization (SPA), assign BLGF PIN & sync appraisal -> now submission passes
        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Authorization (SPA)',
            'file' => UploadedFile::fake()->create('spa.pdf', 100, 'application/pdf'),
        ])->assertCreated();

        $this->patchJson("/api/applications/{$appId}", [
            'property' => ['pin' => '026-20-0002-001-05'],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();

        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value);
    }

    public function test_assessor_can_place_on_hold_resume_review_and_return_from_hold(): void
    {
        $application = $this->createUnderReviewApplicationWithDocs(pin: '026-20-0005-001-01', titleType: 'TCT');

        Sanctum::actingAs($this->assessor);

        // Place On Hold
        $this->postJson("/api/applications/{$application->id}/hold", [
            'reason' => 'Scheduled ocular inspection for boundary verification on Friday.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::OnHold->value)
            ->assertJsonPath('holdReason', 'Scheduled ocular inspection for boundary verification on Friday.')
            ->assertJsonPath('lastAssessorAction', 'On Hold');

        // Approval is blocked while On Hold
        $this->postJson("/api/applications/{$application->id}/approve", [
            'pin' => '026-20-0005-001-01',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);

        // Resume review moves back to Under_Review
        $this->postJson("/api/applications/{$application->id}/resume-review", [
            'remarks' => 'Ocular inspection completed.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('holdReason', null);

        // Put back On Hold and verify Return directly from On_Hold works
        $this->postJson("/api/applications/{$application->id}/hold", [
            'reason' => 'Checking adjacent lot overlap.',
        ])->assertOk();

        $this->postJson("/api/applications/{$application->id}/return", [
            'reason' => 'Overlap found; please submit updated relocation survey.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Returned->value);
    }

    public function test_exemption_claim_never_auto_exempts_property_master_or_draft_assessment_and_td_preserves_remarks(): void
    {
        $application = $this->createUnderReviewApplicationWithDocs(pin: '026-20-0009-001-01', titleType: 'TCT');
        $application->update([
            'tax_exempt' => true,
            'exemption_claim_status' => ExemptionClaimStatus::PendingReview,
            'exemption_notes' => 'Charitable community clinic (RA 7160 Sec. 234-b)',
        ]);
        // Upload Exemption Document too
        $path = UploadedFile::fake()->create('exempt.pdf', 80, 'application/pdf')->store("applications/{$application->id}", 'local');
        ApplicationDocument::create([
            'application_id' => $application->id,
            'type' => 'Exemption Document',
            'upload_status' => DocumentUploadStatus::Uploaded,
            'file_name' => 'exempt.pdf',
            'mime_type' => 'application/pdf',
            'storage_path' => $path,
            'version' => 1,
            'is_current' => true,
        ]);

        Sanctum::actingAs($this->assessor);
        foreach (['Survey Plan', 'Title', 'Exemption Document'] as $type) {
            $this->patchJson("/api/applications/{$application->id}/documents/".rawurlencode($type), [
                'uploadStatus' => 'Verified',
            ])->assertOk();
        }

        $pmApprovalRemarks = 'Verified registration & exemption claim packet; issued Taxable TD.';
        $approved = $this->postJson("/api/applications/{$application->id}/approve", [
            'remarks' => $pmApprovalRemarks,
            'pin' => '026-20-0009-001-01',
        ])->assertOk();

        // Property Master & authorized TD default to Taxable (NEVER auto-exempt) when Assessor did not grant exemption
        $approved
            ->assertJsonPath('exemptionClaimStatus', ExemptionClaimStatus::NotEstablished->value)
            ->assertJsonPath('propertyRecord.taxabilityStatus', 'Taxable')
            ->assertJsonPath('propertyRecord.exemptionClaimStatus', ExemptionClaimStatus::NotEstablished->value)
            ->assertJsonPath('assessmentSummary.taxabilityStatus', 'Taxable')
            ->assertJsonPath('assessmentSummary.status', 'Authorized');

        // Unified one-step TD issuance preserves Application approval remarks
        $this->assertSame($pmApprovalRemarks, $application->fresh()->remarks);
    }

    public function test_material_field_updates_are_diffed_in_audit_logs_and_record_audit_endpoint_works(): void
    {
        Sanctum::actingAs($this->clerk);

        $draft = $this->postJson('/api/applications', [
            'asDraft' => true,
            'taxpayer' => [
                'lastName' => 'AuditTest',
                'firstName' => 'Maria',
                'address' => 'Bell, Magarao',
                'contact' => '09171234567',
            ],
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-OLD-001',
                'landClassification' => 'Residential',
                'totalArea' => 100,
            ],
            'location' => [
                'street' => 'Old Street',
                'barangay' => 'Bell (Poblacion)',
            ],
        ])->assertCreated();

        $appId = $draft->json('id');

        $this->patchJson("/api/applications/{$appId}", [
            'property' => [
                'titleNumber' => 'TCT-NEW-002',
                'declaredMarketValue' => 950000,
                'hasSourceConflict' => true,
                'sourceConflictNotes' => 'Title area differs from survey by 5 sqm',
            ],
            'location' => [
                'street' => 'New Rizal Avenue',
                'barangay' => 'Bell (Poblacion)',
            ],
            'technical' => [
                'northBoundary' => 'Provincial Road',
                'mappingReference' => 'Map-01-Sec-02',
            ],
        ])->assertOk();

        $updateLog = AuditLog::where('entity_type', 'Application')
            ->where('entity_id', $appId)
            ->where('action', 'Updated Registration')
            ->latest()
            ->first();

        $this->assertNotNull($updateLog);
        $this->assertSame('TCT-OLD-001', $updateLog->old_values['title_number'] ?? null);
        $this->assertSame('TCT-NEW-002', $updateLog->new_values['title_number'] ?? null);
        $this->assertSame('Old Street', $updateLog->old_values['street'] ?? null);
        $this->assertSame('New Rizal Avenue', $updateLog->new_values['street'] ?? null);
        $this->assertSame('Provincial Road', $updateLog->new_values['north_boundary'] ?? null);

        // Per-record audit-logs endpoint returns history for Clerk/Assessor/Admin
        $this->getJson("/api/applications/{$appId}/audit-logs")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_document_rejection_blocks_resubmit_and_replacement_archives_previous_version(): void
    {
        $application = $this->createUnderReviewApplicationWithDocs(pin: '026-20-0002-001-01', titleType: 'TCT');

        Sanctum::actingAs($this->assessor);

        $this->patchJson("/api/applications/{$application->id}/documents/Title", [
            'uploadStatus' => 'Rejected',
        ])->assertStatus(422)->assertJsonValidationErrors(['rejectionRemarks']);

        $this->patchJson("/api/applications/{$application->id}/documents/Title", [
            'uploadStatus' => 'Rejected',
            'rejectionRemarks' => 'Scan is blurred and unreadable.',
        ])->assertOk()
            ->assertJsonPath('uploadStatus', 'Rejected')
            ->assertJsonPath('rejectionRemarks', 'Scan is blurred and unreadable.');

        $this->postJson("/api/applications/{$application->id}/return", [
            'reason' => 'Please upload a clearer copy of the Title.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Returned->value)
            ->assertJsonPath('returnCount', 1);

        Sanctum::actingAs($this->clerk);

        $this->postJson("/api/applications/{$application->id}/resubmit", [
            'correctionNotes' => 'Attempted without replacing file',
        ])->assertStatus(422)->assertJsonValidationErrors(['documents']);

        // Clerk counter replacement auto-verifies to Verified and archives v1
        $this->post("/api/applications/{$application->id}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->create('title_clear.pdf', 200, 'application/pdf'),
        ])->assertCreated()
            ->assertJsonPath('uploadStatus', 'Verified')
            ->assertJsonPath('version', 2);

        $this->assertEquals(
            2,
            ApplicationDocument::where('application_id', $application->id)->where('type', 'Title')->count()
        );
        $this->assertEquals(
            1,
            ApplicationDocument::where('application_id', $application->id)
                ->where('type', 'Title')
                ->where('is_current', false)
                ->count()
        );

        // Verify remaining uploaded doc and ensure appraisal draft exists before resubmitting
        $this->postJson("/api/applications/{$application->id}/documents/verify-all")->assertOk();
        $this->postJson("/api/applications/{$application->id}/assessment/sync-from-registration")->assertOk();

        $this->postJson("/api/applications/{$application->id}/resubmit", [
            'correctionNotes' => 'Uploaded clear scan of TCT title.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('correctionNotes', 'Uploaded clear scan of TCT title.');
    }

    public function test_clerk_can_remove_unverified_draft_document_and_discard_draft(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'lastName' => 'DraftOwner',
                'firstName' => 'Test',
                'address' => 'Magarao',
                'contact' => '09170000000',
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');

        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Government ID',
            'file' => UploadedFile::fake()->create('id.png', 50, 'image/png'),
        ])->assertCreated();

        $this->deleteJson("/api/applications/{$appId}/documents/Government%20ID")
            ->assertOk()
            ->assertJsonPath('uploadStatus', 'Pending')
            ->assertJsonPath('fileName', null);

        $this->deleteJson("/api/applications/{$appId}")
            ->assertOk();

        $this->assertSoftDeleted('applications', ['id' => $appId]);
    }

    public function test_existing_owner_linking_never_overwrites_and_blank_tin_patch_creates_no_duplicates(): void
    {
        $existing = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Santos',
            'first_name' => 'Elena',
            'tin' => '111-222-333-000',
            'address' => 'Original Address, Bell (Poblacion)',
            'contact' => '09181112222',
            'email' => 'elena@example.test',
        ]);

        Sanctum::actingAs($this->clerk);

        $this->postJson('/api/applications', [
            'asDraft' => true,
            'taxpayer' => [
                'lastName' => 'OverwriteAttempt',
                'firstName' => 'Wrong',
                'tin' => '111-222-333-000',
                'address' => 'Wrong Address',
                'contact' => '09999999999',
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['taxpayer.tin']);

        $this->assertSame('Santos', $existing->fresh()->last_name);

        $linked = $this->postJson('/api/applications', [
            'asDraft' => true,
            'taxpayerId' => $existing->id,
            'propertyType' => 'Residential',
        ])->assertCreated();

        $this->assertSame($existing->id, $linked->json('taxpayerId'));

        $beforeCount = Taxpayer::count();
        $draft = $this->postJson('/api/applications', [
            'asDraft' => true,
            'taxpayer' => [
                'lastName' => 'NoTin',
                'firstName' => 'Juan',
                'address' => 'Addr 1',
                'contact' => '09171110000',
            ],
        ])->assertCreated();

        $this->assertSame($beforeCount + 1, Taxpayer::count());

        $this->patchJson("/api/applications/{$draft->json('id')}", [
            'taxpayer' => [
                'lastName' => 'NoTinUpdated',
                'firstName' => 'Juan',
                'address' => 'Addr 2',
                'contact' => '09171110000',
            ],
        ])->assertOk();

        $this->assertSame($beforeCount + 1, Taxpayer::count());
    }

    public function test_summary_endpoint_and_server_side_search_return_accurate_counts(): void
    {
        Application::factory()->create(['status' => ApplicationStatus::Draft, 'barangay' => 'Bell (Poblacion)']);
        Application::factory()->create(['status' => ApplicationStatus::UnderReview, 'barangay' => 'Barobaybay']);
        Application::factory()->create(['status' => ApplicationStatus::OnHold, 'barangay' => 'Barobaybay']);
        Application::factory()->create([
            'status' => ApplicationStatus::Active,
            'barangay' => 'Barobaybay',
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($this->assessor);

        $this->getJson('/api/applications/summary')
            ->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonPath('draft', 1)
            ->assertJsonPath('underReview', 1)
            ->assertJsonPath('onHold', 1)
            ->assertJsonPath('active', 1)
            ->assertJsonPath('activatedToday', 1)
            ->assertJsonPath('timezone', 'Asia/Manila');

        $this->getJson('/api/applications?barangay=Barobaybay&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_exclude_active_filter_and_summary_queue_total_keep_active_properties_in_registry_only(): void
    {
        $approvedApp = $this->createUnderReviewApplicationWithDocs(pin: '026-20-0002-001-71', titleType: 'TCT');
        $queueApp = $this->createUnderReviewApplicationWithDocs(pin: '026-20-0002-001-72', titleType: 'TCT');
        $queueApp->propertyDetail()->update(['title_number' => 'TCT-2026-998']);

        Sanctum::actingAs($this->assessor);

        // Verify required documents on approvedApp and approve -> becomes Active + creates Property Registry record
        $this->patchJson("/api/applications/{$approvedApp->id}/documents/Survey%20Plan", [
            'uploadStatus' => 'Verified',
        ])->assertOk();
        $this->patchJson("/api/applications/{$approvedApp->id}/documents/Title", [
            'uploadStatus' => 'Verified',
        ])->assertOk();

        $this->postJson("/api/applications/{$approvedApp->id}/approve", [
            'remarks' => 'Approved for Property Registry',
            'pin' => '026-20-0002-001-71',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value);

        // Registration queue query (exclude_active=1) hides Active records and only returns non-active queue items
        Sanctum::actingAs($this->clerk);
        $queueIds = collect(
            $this->getJson('/api/applications?exclude_active=1')->assertOk()->json('data'),
        )->pluck('id')->all();

        $this->assertContains($queueApp->id, $queueIds);
        $this->assertNotContains($approvedApp->id, $queueIds);

        // Explicitly asking for status=Active alongside exclude_active=1 returns empty
        $this->getJson('/api/applications?exclude_active=1&status=Active')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Summary reports total=2, active=1, queueTotal=1, activeProperties=1
        $this->getJson('/api/applications/summary')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('active', 1)
            ->assertJsonPath('queueTotal', 1)
            ->assertJsonPath('activeProperties', 1);

        // Official Property Registry lists the Active property, and origin filing detail remains readable
        $this->getJson('/api/properties?record_status=Active')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.pin', '026-20-0002-001-71');

        $this->getJson("/api/applications/{$approvedApp->id}")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value);
    }

    private function createUnderReviewApplicationWithDocs(?string $pin, string $titleType): Application
    {
        $tp = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Cruz',
            'first_name' => 'Ana',
            'address' => 'Bell (Poblacion), Magarao',
            'contact' => '09175551234',
        ]);

        $app = Application::factory()->create([
            'taxpayer_id' => $tp->id,
            'taxpayer_name' => 'Cruz, Ana',
            'barangay' => 'Bell (Poblacion)',
            'status' => ApplicationStatus::UnderReview,
            'verification_status' => 'Unverified',
            'intake_completeness' => 'Complete',
            'prior_record_search_confirmed' => true,
            'checklist_version' => 2,
            'created_by' => $this->clerk->id,
        ]);

        ApplicationPropertyDetail::create([
            'application_id' => $app->id,
            'pin' => $pin,
            'arp_number' => null,
            'title_type' => $titleType,
            'title_number' => $titleType === 'Untitled' ? null : 'TCT-2026-999',
            'land_classification' => 'Residential',
            'actual_use' => 'Residential',
            'total_area' => 250.50,
            'area_unit' => 'sq.m',
        ]);

        ApplicationLocation::create([
            'application_id' => $app->id,
            'street' => 'Rizal St.',
            'barangay' => 'Bell (Poblacion)',
            'municipality' => 'Magarao',
            'province' => 'Camarines Sur',
            'zip' => '4403',
        ]);

        ApplicationTechnicalData::create([
            'application_id' => $app->id,
            'north_boundary' => 'Rizal St.',
            'south_boundary' => 'Lot 2',
            'east_boundary' => 'Lot 3',
            'west_boundary' => 'Lot 4',
            'mapping_reference' => 'Sec. 001 / Map 01',
            'ocular_inspection_date' => now()->toDateString(),
            'boundaries_verified' => true,
        ]);

        foreach (['Survey Plan', 'Title'] as $type) {
            $path = UploadedFile::fake()->create("{$type}.pdf", 100, 'application/pdf')
                ->store("applications/{$app->id}", 'local');
            ApplicationDocument::create([
                'application_id' => $app->id,
                'type' => $type,
                'upload_status' => DocumentUploadStatus::Uploaded,
                'file_name' => "{$type}.pdf",
                'file_size' => 102400,
                'mime_type' => 'application/pdf',
                'storage_path' => $path,
                'uploaded_at' => now(),
                'uploaded_by' => $this->clerk->id,
                'version' => 1,
                'is_current' => true,
            ]);
        }

        return $app;
    }
}
