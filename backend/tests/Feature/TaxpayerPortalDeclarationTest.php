<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\ApplicationDocument;
use App\Models\Taxpayer;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaxpayerPortalDeclarationTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $assessor;

    private Taxpayer $taxpayerA;

    private User $taxpayerUserA;

    private Taxpayer $taxpayerB;

    private User $taxpayerUserB;

    private User $unverifiedTaxpayerUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->clerk = User::factory()->create([
            'username' => 'clerk_portal_test',
            'full_name' => 'Maria Clerk',
            'role' => UserRole::AssessmentClerk,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->assessor = User::factory()->create([
            'username' => 'assessor_portal_test',
            'full_name' => 'Jose Assessor',
            'role' => UserRole::MunicipalAssessor,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->taxpayerA = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'address' => 'Bell (Poblacion), Magarao, Camarines Sur',
            'contact' => '09171234567',
            'email' => 'juan@example.test',
        ]);

        $this->taxpayerUserA = User::factory()->create([
            'username' => 'juan_tp',
            'full_name' => 'Juan Dela Cruz',
            'email' => 'juan@example.test',
            'role' => UserRole::Taxpayer,
            'status' => UserStatus::Active,
            'taxpayer_id' => $this->taxpayerA->id,
            'password' => Hash::make('demo'),
        ]);

        $this->taxpayerB = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Santos',
            'first_name' => 'Maria',
            'address' => 'Barobaybay, Magarao, Camarines Sur',
            'contact' => '09189998888',
            'email' => 'maria@example.test',
        ]);

        $this->taxpayerUserB = User::factory()->create([
            'username' => 'maria_tp',
            'full_name' => 'Maria Santos',
            'email' => 'maria@example.test',
            'role' => UserRole::Taxpayer,
            'status' => UserStatus::Active,
            'taxpayer_id' => $this->taxpayerB->id,
            'password' => Hash::make('demo'),
        ]);

        $this->unverifiedTaxpayerUser = User::factory()->create([
            'username' => 'pending_tp',
            'full_name' => 'Pending User',
            'email' => 'pending@example.test',
            'role' => UserRole::Taxpayer,
            'status' => UserStatus::Pending,
            'taxpayer_id' => null,
            'password' => Hash::make('demo'),
        ]);
    }

    public function test_unverified_taxpayer_is_blocked_and_ownership_isolation_is_enforced(): void
    {
        // Unverified taxpayer cannot access /api/portal/declarations
        Sanctum::actingAs($this->unverifiedTaxpayerUser);
        $this->getJson('/api/portal/declarations')->assertForbidden();

        // Verified Taxpayer A creates a draft (internal fields like pin/status/taxpayerId are ignored)
        Sanctum::actingAs($this->taxpayerUserA);
        $createRes = $this->postJson('/api/portal/declarations', [
            'taxpayerId' => $this->taxpayerB->id,
            'status' => 'Active',
            'property' => [
                'pin' => '026-20-9999-001-01',
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-2026-001',
                'propertyKind' => 'Land',
                'landClassification' => 'Residential',
                'totalArea' => 250,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Rizal St.',
                'barangay' => 'Bell (Poblacion)',
            ],
            'technical' => [
                'northBoundary' => 'Road',
                'southBoundary' => 'Lot 2',
                'eastBoundary' => 'Lot 3',
                'westBoundary' => 'Lot 4',
            ],
        ])->assertCreated()
            ->assertJsonPath('taxpayerId', $this->taxpayerA->id)
            ->assertJsonPath('status', ApplicationStatus::Draft->value)
            ->assertJsonPath('submissionChannel', 'taxpayer_portal')
            ->assertJsonPath('property.pin', '')
            ->assertJsonPath('requiredDocuments', ['Title', 'Survey Plan']);

        $appId = $createRes->json('id');

        // Taxpayer B cannot view, update, upload to, or submit Taxpayer A's declaration
        Sanctum::actingAs($this->taxpayerUserB);
        $this->getJson("/api/portal/declarations/{$appId}")->assertForbidden();
        $this->patchJson("/api/portal/declarations/{$appId}", [
            'property' => ['titleNumber' => 'HIJACKED'],
        ])->assertForbidden();
        $this->post("/api/portal/declarations/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->create('fake.pdf', 50, 'application/pdf'),
        ])->assertForbidden();
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])->assertForbidden();
    }

    public function test_taxpayer_portal_full_document_submission_clerk_flag_resubmit_and_approval_lifecycle(): void
    {
        Sanctum::actingAs($this->taxpayerUserA);

        // 1. Create a Titled Land + Building declaration draft
        $draft = $this->postJson('/api/portal/declarations', [
            'property' => [
                'titleType' => 'OCT',
                'titleNumber' => 'OCT-080-2026001',
                'propertyKind' => 'Land with Improvements',
                'landClassification' => 'Residential',
                'totalArea' => 300,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Mabini Street',
                'barangay' => 'Bell (Poblacion)',
            ],
            'technical' => [
                'northBoundary' => 'Mabini Street',
                'southBoundary' => 'Lot 12',
                'eastBoundary' => 'Lot 14',
                'westBoundary' => 'Lot 10',
                'buildingType' => 'Concrete Residence',
                'floors' => 2,
                'buildingArea' => 140,
            ],
        ])->assertCreated()
            ->assertJsonPath('requiredDocuments', [
                'Title',
                'Survey Plan',
                'Building Plans',
                'Construction Specifications',
            ]);

        $appId = $draft->json('id');

        // 2. Submitting without required documents fails with 422
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['documents']);

        // 3. Upload all 4 required docs for Titled Land + Building
        foreach (['Title', 'Survey Plan', 'Building Plans', 'Construction Specifications'] as $docType) {
            $this->post("/api/portal/declarations/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create(strtolower(str_replace(' ', '_', $docType)).'.pdf', 120, 'application/pdf'),
            ])->assertCreated();
        }

        // 4. Submit online -> transitions directly to Pending_Assessor_Review and notifies Municipal Assessor (not Clerk)
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingAssessorReview->value);

        $this->assertTrue(
            UserNotification::where('user_id', $this->assessor->id)
                ->where('type', 'registration_pending')
                ->exists()
        );
        $this->assertFalse(
            UserNotification::where('user_id', $this->clerk->id)
                ->where('type', 'registration_pending')
                ->exists()
        );

        // Assessment Clerk cannot edit, verify docs, or submit while awaiting Stage 1 Municipal Assessor review
        Sanctum::actingAs($this->clerk);
        $this->patchJson("/api/applications/{$appId}", ['remarks' => 'Should be blocked'])->assertForbidden();
        $this->patchJson("/api/applications/{$appId}/documents/Title", [
            'uploadStatus' => 'Verified',
        ])->assertForbidden();

        // 5. Municipal Assessor inspects online documents during Pending_Assessor_Review, verifies Survey Plan, flags blurry Title, and returns to Taxpayer
        Sanctum::actingAs($this->assessor);

        $this->patchJson("/api/applications/{$appId}/documents/Survey%20Plan", [
            'uploadStatus' => 'Verified',
            'reviewRemarks' => 'Clear approved survey plan.',
        ])->assertOk()
            ->assertJsonPath('uploadStatus', 'Verified');

        $this->patchJson("/api/applications/{$appId}/documents/Title", [
            'uploadStatus' => 'Rejected',
            'rejectionRemarks' => 'Scan of OCT is blurred and unreadable.',
        ])->assertOk()
            ->assertJsonPath('uploadStatus', 'Rejected');

        // Cannot approve for encoding while a document is flagged/rejected
        $this->postJson("/api/applications/{$appId}/approve-documents")->assertStatus(422);

        // Assessor returns online submission directly to Taxpayer (returnTarget = taxpayer)
        $this->postJson("/api/applications/{$appId}/return", [
            'reason' => 'Please re-upload a clear copy of your OCT.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Returned->value)
            ->assertJsonPath('returnTarget', 'taxpayer');

        // Clerk still cannot edit while the filing is returned to Taxpayer
        Sanctum::actingAs($this->clerk);
        $this->patchJson("/api/applications/{$appId}", ['remarks' => 'Still blocked'])->assertForbidden();

        // 6. Taxpayer uploads v2 replacement and resubmits straight back to Municipal Assessor (Pending_Assessor_Review)
        Sanctum::actingAs($this->taxpayerUserA);

        $this->post("/api/portal/declarations/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->create('oct_clear.pdf', 180, 'application/pdf'),
        ])->assertCreated()
            ->assertJsonPath('uploadStatus', 'Uploaded')
            ->assertJsonPath('version', 2);

        $this->assertSame(
            1,
            ApplicationDocument::where('application_id', $appId)
                ->where('type', 'Title')
                ->where('is_current', false)
                ->count()
        );

        $this->postJson("/api/portal/declarations/{$appId}/resubmit", [
            'correctionNotes' => 'Uploaded a clearer scan of the OCT.',
            'attested' => true,
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingAssessorReview->value)
            ->assertJsonPath('returnTarget', null);

        // 7. Municipal Assessor approves documents for Assessment Clerk encoding -> Pending_Intake
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/approve-documents", [
            'remarks' => 'Documents verified clear. Ready for Clerk encoding and appraisal.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingIntake->value)
            ->assertJsonPath('verificationStatus', 'Verified')
            ->assertJsonPath('docsApprovedByName', $this->assessor->full_name);

        $this->assertTrue(
            UserNotification::where('user_id', $this->clerk->id)
                ->where('type', 'registration_pending')
                ->exists()
        );

        // 8. Assessment Clerk completes Prior Record Check, encodes yearBuilt & BLGF PIN, syncs appraisal & submits to Assessor (Under_Review)
        Sanctum::actingAs($this->clerk);
        $this->patchJson("/api/applications/{$appId}", [
            'priorRecordSearchConfirmed' => true,
            'property' => [
                'pin' => '026-20-0010-001-01',
            ],
            'technical' => [
                'yearBuilt' => 2019,
                'mappingReference' => 'Sec. 002 / Map 01',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();

        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('verificationStatus', 'Verified');

        // 9. Municipal Assessor reviews by exception and approves + issues Tax Declaration in one step
        Sanctum::actingAs($this->assessor);
        $approvedRes = $this->postJson("/api/applications/{$appId}/approve", [
            'pin' => '026-20-0010-001-01',
            'remarks' => 'Verified and approved online submission.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value)
            ->assertJsonPath('propertyRecord.pin', '026-20-0010-001-01')
            ->assertJsonPath('assessmentSummary.status', 'Authorized');

        $this->assertNotEmpty($approvedRes->json('assessmentSummary.tdNumber'));

        // 10. Taxpayer Portal reflects the issued Tax Declaration number
        Sanctum::actingAs($this->taxpayerUserA);
        $this->getJson("/api/portal/declarations/{$appId}")
            ->assertOk()
            ->assertJsonPath('assessmentSummary.tdNumber', $approvedRes->json('assessmentSummary.tdNumber'));
    }

    public function test_municipal_assessor_can_reject_taxpayer_submission_in_stage_one_without_entering_clerk_queue(): void
    {
        Sanctum::actingAs($this->taxpayerUserA);
        $draft = $this->postJson('/api/portal/declarations', [
            'property' => [
                'titleType' => 'TCT',
                'propertyKind' => 'Land',
            ],
        ])->assertCreated();
        $appId = $draft->json('id');

        foreach (['Title', 'Survey Plan'] as $docType) {
            $this->post("/api/portal/declarations/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create(strtolower(str_replace(' ', '_', $docType)).'.pdf', 80, 'application/pdf'),
            ])->assertCreated();
        }

        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingAssessorReview->value);

        // Municipal Assessor rejects in Stage 1
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/reject", [
            'reason' => 'Submitted property lies outside the Municipality of Magarao jurisdiction.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Rejected->value);

        $this->assertTrue(
            UserNotification::where('user_id', $this->taxpayerUserA->id)
                ->where('type', 'registration_denied')
                ->exists()
        );
        $this->assertFalse(
            UserNotification::where('user_id', $this->clerk->id)->exists()
        );

        $notices = $this->getJson("/api/applications/{$appId}/notices")->assertOk()->json();
        $this->assertTrue(collect($notices)->contains(fn ($n) => str_contains($n['fileName'], 'REJECTION-NOTICE')));

        // Clerk queue has 0 pendingIntake and Clerk cannot edit rejected filing
        Sanctum::actingAs($this->clerk);
        $this->getJson('/api/applications/summary')
            ->assertOk()
            ->assertJsonPath('pendingIntake', 0)
            ->assertJsonPath('rejected', 1);
        $this->patchJson("/api/applications/{$appId}", ['remarks' => 'Blocked'])->assertForbidden();
    }

    public function test_stage_two_return_to_clerk_keeps_taxpayer_portal_read_only_and_allows_clerk_fix(): void
    {
        Sanctum::actingAs($this->taxpayerUserA);
        $draft = $this->postJson('/api/portal/declarations', [
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-STAGE2-001',
                'propertyKind' => 'Land',
                'landClassification' => 'Residential',
                'totalArea' => 220,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Rizal St.',
                'barangay' => 'Bell (Poblacion)',
            ],
            'technical' => [
                'northBoundary' => 'Road',
                'southBoundary' => 'Lot 2',
                'eastBoundary' => 'Lot 3',
                'westBoundary' => 'Lot 4',
            ],
        ])->assertCreated();
        $appId = $draft->json('id');

        foreach (['Title', 'Survey Plan'] as $docType) {
            $this->post("/api/portal/declarations/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create(strtolower(str_replace(' ', '_', $docType)).'.pdf', 80, 'application/pdf'),
            ])->assertCreated();
        }
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])->assertOk();

        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/approve-documents")->assertOk();

        Sanctum::actingAs($this->clerk);
        $this->patchJson("/api/applications/{$appId}", [
            'priorRecordSearchConfirmed' => true,
            'property' => ['pin' => '026-20-0002-001-09'],
            'technical' => [
                'mappingReference' => 'Sec. 001 / Map 02',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();
        $this->postJson("/api/applications/{$appId}/submit")->assertOk();

        // Assessor returns encoded packet to Clerk (Stage 2 -> returnTarget = clerk)
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/return", [
            'reason' => 'Please verify east boundary spelling on the FAAS.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Returned->value)
            ->assertJsonPath('returnTarget', 'clerk');

        // Taxpayer cannot edit or resubmit while returned to Clerk
        Sanctum::actingAs($this->taxpayerUserA);
        $this->patchJson("/api/portal/declarations/{$appId}", ['remarks' => 'Blocked'])->assertForbidden();
        $this->postJson("/api/portal/declarations/{$appId}/resubmit", [
            'correctionNotes' => 'Should be blocked',
            'attested' => true,
        ])->assertForbidden();

        // Clerk can edit and resubmit back to Under_Review
        Sanctum::actingAs($this->clerk);
        $this->patchJson("/api/applications/{$appId}", [
            'technical' => ['eastBoundary' => 'Lot 3-A'],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/resubmit", [
            'correctionNotes' => 'Corrected east boundary to Lot 3-A.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('returnTarget', null);
    }

    public function test_unsubmitted_taxpayer_portal_draft_is_hidden_from_clerk_and_staff_until_submitted(): void
    {
        // Taxpayer A creates a private online portal draft
        Sanctum::actingAs($this->taxpayerUserA);
        $portalDraft = $this->postJson('/api/portal/declarations', [
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-PRIVATE-DRAFT-001',
                'propertyKind' => 'Land',
                'landClassification' => 'Residential',
                'totalArea' => 200,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Rizal St.',
                'barangay' => 'Bell (Poblacion)',
            ],
            'technical' => [
                'northBoundary' => 'Road',
                'southBoundary' => 'Lot 2',
                'eastBoundary' => 'Lot 3',
                'westBoundary' => 'Lot 4',
            ],
        ])->assertCreated();
        $portalDraftId = $portalDraft->json('id');

        // Assessment Clerk creates a normal counter draft
        Sanctum::actingAs($this->clerk);
        $counterDraft = $this->postJson('/api/applications', [
            'asDraft' => true,
            'taxpayerId' => $this->taxpayerB->id,
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-COUNTER-DRAFT-001',
                'propertyKind' => 'Land',
                'landClassification' => 'Residential',
                'totalArea' => 150,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Burgos St.',
                'barangay' => 'San Juan (Poblacion)',
            ],
        ])->assertCreated();
        $counterDraftId = $counterDraft->json('id');

        // Clerk application listings (all, Draft, combined) MUST show counter draft and NEVER the taxpayer portal draft
        $allIds = collect($this->getJson('/api/applications')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($counterDraftId, $allIds);
        $this->assertNotContains($portalDraftId, $allIds);

        $draftIds = collect($this->getJson('/api/applications?status=Draft')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($counterDraftId, $draftIds);
        $this->assertNotContains($portalDraftId, $draftIds);

        // Clerk summary counts only the counter draft (draft = 1, total = 1)
        $this->getJson('/api/applications/summary')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('draft', 1);

        // Clerk assessment workspace excludes the unsubmitted taxpayer portal draft
        $assessmentAppIds = collect($this->getJson('/api/assessments')->assertOk()->json('data'))->pluck('application_id')->all();
        $this->assertContains($counterDraftId, $assessmentAppIds);
        $this->assertNotContains($portalDraftId, $assessmentAppIds);

        // Direct staff access / mutation on the unsubmitted taxpayer portal draft is blocked (403)
        $this->getJson("/api/applications/{$portalDraftId}")->assertForbidden();
        $this->patchJson("/api/applications/{$portalDraftId}", ['remarks' => 'Should fail'])->assertForbidden();
        $this->deleteJson("/api/applications/{$portalDraftId}")->assertForbidden();
        $this->postJson("/api/applications/{$portalDraftId}/assessment/sync-from-registration")->assertForbidden();

        // Once Taxpayer A uploads required documents and submits, it transitions directly to Pending_Assessor_Review
        Sanctum::actingAs($this->taxpayerUserA);
        foreach (['Title', 'Survey Plan'] as $docType) {
            $this->post("/api/portal/declarations/{$portalDraftId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create(strtolower(str_replace(' ', '_', $docType)).'.pdf', 100, 'application/pdf'),
            ])->assertCreated();
        }
        $this->postJson("/api/portal/declarations/{$portalDraftId}/submit", ['attested' => true])
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingAssessorReview->value);

        // Municipal Assessor sees it in /api/reviews immediately
        Sanctum::actingAs($this->assessor);
        $reviewIds = collect($this->getJson('/api/reviews')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($portalDraftId, $reviewIds);
        $this->getJson('/api/applications/summary')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('draft', 1)
            ->assertJsonPath('pendingAssessorReview', 1)
            ->assertJsonPath('pendingIntake', 0);

        // Clerk cannot edit until Assessor approves documents
        Sanctum::actingAs($this->clerk);
        $this->patchJson("/api/applications/{$portalDraftId}", ['remarks' => 'Should fail'])->assertForbidden();

        // Once Assessor approves documents, it enters Clerk's Pending_Intake (For Clerk Encoding) queue
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$portalDraftId}/approve-documents")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingIntake->value);

        Sanctum::actingAs($this->clerk);
        $pendingIds = collect($this->getJson('/api/applications?status=Pending_Intake')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($portalDraftId, $pendingIds);
        $this->getJson("/api/applications/{$portalDraftId}")->assertOk();
        $this->getJson('/api/applications/summary')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('draft', 1)
            ->assertJsonPath('pendingAssessorReview', 0)
            ->assertJsonPath('pendingIntake', 1);
    }
}
