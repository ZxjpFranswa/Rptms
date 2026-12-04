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

        // 4. Submit online -> transitions to Pending_Intake and notifies Assessment Clerk
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingIntake->value);

        $this->assertTrue(
            UserNotification::where('user_id', $this->clerk->id)
                ->where('type', 'registration_pending')
                ->exists()
        );

        // 5. Assessment Clerk inspects online documents during Pending_Intake, verifies clean ones, flags blurry Title, and returns to Taxpayer
        Sanctum::actingAs($this->clerk);

        // Clerk can verify clean online documents during Pending_Intake
        $this->patchJson("/api/applications/{$appId}/documents/Survey%20Plan", [
            'uploadStatus' => 'Verified',
            'reviewRemarks' => 'Clear approved survey plan.',
        ])->assertOk()
            ->assertJsonPath('uploadStatus', 'Verified');

        // Clerk flags Title as Rejected with reason
        $this->patchJson("/api/applications/{$appId}/documents/Title", [
            'uploadStatus' => 'Rejected',
            'rejectionRemarks' => 'Scan of OCT is blurred and unreadable.',
        ])->assertOk()
            ->assertJsonPath('uploadStatus', 'Rejected');

        // Clerk returns online submission to Taxpayer
        $this->postJson("/api/applications/{$appId}/return-to-taxpayer", [
            'reason' => 'Please re-upload a clear copy of your OCT.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Returned->value);

        // 6. Taxpayer uploads v2 replacement and resubmits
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
            ->assertJsonPath('status', ApplicationStatus::PendingIntake->value);

        // 7. Assessment Clerk completes Prior Record Check, encodes yearBuilt & BLGF PIN, verifies all docs, syncs appraisal & forwards to Assessor (Under_Review)
        Sanctum::actingAs($this->clerk);
        $this->patchJson("/api/applications/{$appId}", [
            'priorRecordSearchConfirmed' => true,
            'property' => [
                'pin' => '026-20-0010-001-01',
            ],
            'technical' => [
                'yearBuilt' => 2019,
            ],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/documents/verify-all")->assertOk();
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();

        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('verificationStatus', 'Verified');

        // 8. Municipal Assessor reviews by exception and approves + issues Tax Declaration in one step
        Sanctum::actingAs($this->assessor);
        $approvedRes = $this->postJson("/api/applications/{$appId}/approve", [
            'pin' => '026-20-0010-001-01',
            'remarks' => 'Verified and approved online submission.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value)
            ->assertJsonPath('propertyRecord.pin', '026-20-0010-001-01')
            ->assertJsonPath('assessmentSummary.status', 'Authorized');

        $this->assertNotEmpty($approvedRes->json('assessmentSummary.tdNumber'));

        // 9. Taxpayer Portal reflects the issued Tax Declaration number
        Sanctum::actingAs($this->taxpayerUserA);
        $this->getJson("/api/portal/declarations/{$appId}")
            ->assertOk()
            ->assertJsonPath('assessmentSummary.tdNumber', $approvedRes->json('assessmentSummary.tdNumber'));
    }
}
