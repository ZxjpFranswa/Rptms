<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\DocumentUploadStatus;
use App\Enums\PropertyRecordStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationPropertyDetail;
use App\Models\Assessment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Taxpayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PropertyRegistrationSecurityAndValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $assessor;

    private User $admin;

    private User $cashier;

    private User $taxpayerUser;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->clerk = User::factory()->create(['username' => 'clerk_sec', 'role' => UserRole::AssessmentClerk, 'status' => UserStatus::Active, 'password' => Hash::make('demo')]);
        $this->assessor = User::factory()->create(['username' => 'assessor_sec', 'role' => UserRole::MunicipalAssessor, 'status' => UserStatus::Active, 'password' => Hash::make('demo')]);
        $this->admin = User::factory()->create(['username' => 'admin_sec', 'role' => UserRole::Administrator, 'status' => UserStatus::Active, 'password' => Hash::make('demo')]);
        $this->cashier = User::factory()->create(['username' => 'cashier_sec', 'role' => UserRole::Cashier, 'status' => UserStatus::Active, 'password' => Hash::make('demo')]);
        $this->taxpayerUser = User::factory()->create(['username' => 'tp_sec', 'role' => UserRole::Taxpayer, 'status' => UserStatus::Active, 'password' => Hash::make('demo')]);
    }

    public function test_non_pm_roles_cannot_read_registrations_properties_taxpayers_or_download_documents(): void
    {
        $app = Application::factory()->create(['status' => ApplicationStatus::UnderReview]);
        $path = UploadedFile::fake()->create('id.pdf', 80, 'application/pdf')->store("applications/{$app->id}", 'local');
        ApplicationDocument::create([
            'application_id' => $app->id,
            'type' => 'Government ID',
            'upload_status' => DocumentUploadStatus::Uploaded,
            'file_name' => 'id.pdf',
            'mime_type' => 'application/pdf',
            'storage_path' => $path,
            'version' => 1,
            'is_current' => true,
        ]);

        foreach ([$this->cashier, $this->taxpayerUser] as $unauthorized) {
            Sanctum::actingAs($unauthorized);

            $this->getJson('/api/applications')->assertForbidden();
            $this->getJson('/api/applications/summary')->assertForbidden();
            $this->getJson("/api/applications/{$app->id}")->assertForbidden();
            $this->getJson("/api/applications/{$app->id}/audit-logs")->assertForbidden();
            $this->getJson('/api/properties')->assertForbidden();
            $this->getJson('/api/reviews')->assertForbidden();
            $this->getJson('/api/taxpayers')->assertForbidden();
            $this->get("/api/applications/{$app->id}/documents/Government%20ID")->assertForbidden();
        }

        // Authorized PM user can download document with nosniff security header & browse properties
        Sanctum::actingAs($this->assessor);
        $this->get("/api/applications/{$app->id}/documents/Government%20ID")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/properties')->assertOk();
    }

    public function test_administrator_cannot_mutate_applications_via_policy_or_routes(): void
    {
        $app = Application::factory()->create(['status' => ApplicationStatus::Active]);

        Sanctum::actingAs($this->admin);

        $this->assertFalse($this->admin->can('update', $app));
        $this->patchJson("/api/applications/{$app->id}", ['remarks' => 'Tamper'])->assertForbidden();
        $this->deleteJson("/api/applications/{$app->id}")->assertForbidden();
        $this->postJson("/api/applications/{$app->id}/hold", ['reason' => 'Tamper'])->assertForbidden();

        // Admin retains read-only oversight
        $this->getJson("/api/applications/{$app->id}")->assertOk();
        $this->getJson('/api/properties')->assertOk();
    }

    public function test_land_photo_mutations_are_locked_on_under_review_rejected_and_authorized_assessment(): void
    {
        $underReview = Application::factory()->create(['status' => ApplicationStatus::UnderReview]);
        $rejected = Application::factory()->create(['status' => ApplicationStatus::Rejected]);
        $activeAuth = Application::factory()->create(['status' => ApplicationStatus::Active]);
        Assessment::create([
            'application_id' => $activeAuth->id,
            'pin' => '010-12-0008-001-01',
            'total_market_value' => 100000,
            'total_assessed_value' => 20000,
            'taxability_status' => 'Taxable',
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'status' => 'Authorized',
            'created_by' => $this->clerk->id,
        ]);

        // Clerk blocked from uploading land photos while Under_Review (403)
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/applications/{$underReview->id}/land-photos", [
            'title' => 'Frontage',
            'file' => UploadedFile::fake()->create('photo.jpg', 50, 'image/jpeg'),
        ])->assertForbidden();

        // Blocked on Rejected registration (422)
        $this->postJson("/api/applications/{$rejected->id}/land-photos", [
            'title' => 'Frontage',
            'file' => UploadedFile::fake()->create('photo.jpg', 50, 'image/jpeg'),
        ])->assertStatus(422);

        // Blocked once Assessment is Authorized (422)
        $this->postJson("/api/applications/{$activeAuth->id}/land-photos", [
            'title' => 'Post-Auth Attempt',
            'file' => UploadedFile::fake()->create('photo.jpg', 50, 'image/jpeg'),
        ])->assertStatus(422);
    }

    public function test_strict_validation_blocks_invalid_barangay_negative_area_bad_pin_and_direct_submit_without_docs(): void
    {
        Sanctum::actingAs($this->clerk);

        $this->postJson('/api/applications', [
            'asDraft' => false,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'lastName' => 'Test',
                'firstName' => 'User',
                'address' => 'Some Address',
                'contact' => '09170000001',
            ],
            'property' => [
                'pin' => 'NOT-A-VALID-PIN',
                'landClassification' => 'Residential',
                'totalArea' => -10,
            ],
            'location' => [
                'barangay' => 'Nonexistent Barangay',
                'municipality' => 'Magarao',
                'province' => 'Camarines Sur',
            ],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'property.pin',
            'location.barangay',
            'property.totalArea',
            'location.street',
        ]);

        // Direct non-draft submission with valid fields (even without actualUse) but zero uploaded docs is blocked
        $this->postJson('/api/applications', [
            'asDraft' => false,
            'priorRecordSearchConfirmed' => true,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'lastName' => 'Direct',
                'firstName' => 'Submit',
                'address' => 'Bell, Magarao',
                'contact' => '09170000002',
            ],
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-2026-002',
                'landClassification' => 'Residential',
                'totalArea' => 150,
            ],
            'location' => [
                'street' => 'Main St',
                'barangay' => 'Bell (Poblacion)',
                'municipality' => 'Magarao',
                'province' => 'Camarines Sur',
                'zip' => '4403',
            ],
            'technical' => [
                'northBoundary' => 'Main St',
                'southBoundary' => 'Lot 2',
                'eastBoundary' => 'Lot 3',
                'westBoundary' => 'Lot 4',
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['documents']);

        // Rejects future dates, bad contact/TIN, missing titleNumber on TCT, non-individual without declarant, & missing boundaries
        $this->postJson('/api/applications', [
            'asDraft' => false,
            'propertyType' => 'Residential',
            'swornStatementDate' => now()->addDays(5)->toDateString(),
            'isOwnerDeclarant' => true,
            'taxpayer' => [
                'ownerType' => 'Corporation',
                'corporateName' => 'Magarao Agri Corp',
                'tin' => 'INVALID-TIN',
                'address' => 'Bell, Magarao',
                'contact' => 'not-a-phone',
            ],
            'property' => [
                'titleType' => 'TCT',
                'titleDate' => now()->addMonth()->toDateString(),
                'landClassification' => 'BogusClass',
                'totalArea' => 200,
                'declaredMarketValue' => 0,
            ],
            'location' => [
                'street' => 'Main St',
                'barangay' => 'Bell (Poblacion)',
                'municipality' => 'Magarao',
                'province' => 'Camarines Sur',
            ],
            'technical' => [
                'ocularInspectionDate' => now()->addDay()->toDateString(),
                'floors' => -2,
            ],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'priorRecordSearchConfirmed',
            'swornStatementDate',
            'isOwnerDeclarant',
            'taxpayer.tin',
            'taxpayer.contact',
            'property.titleNumber',
            'property.titleDate',
            'property.landClassification',
            'property.declaredMarketValue',
            'technical.ocularInspectionDate',
            'technical.floors',
            'technical.northBoundary',
        ]);
    }

    public function test_duplicate_property_detection_flags_conflicts_across_applications_properties_and_survey(): void
    {
        $existing = Application::factory()->create([
            'status' => ApplicationStatus::Active,
            'barangay' => 'Carangcang',
        ]);
        ApplicationPropertyDetail::create([
            'application_id' => $existing->id,
            'pin' => '010-12-0003-001-05',
            'arp_number' => 'ARP-2026-005',
            'title_type' => 'TCT',
            'title_number' => 'TCT-55555',
            'survey_number' => 'PSD-05-998877',
            'land_classification' => 'Residential',
            'actual_use' => 'Residential',
            'total_area' => 300,
        ]);

        Property::create([
            'pin' => '010-12-0099-001-01',
            'declared_owner_name' => 'Master Owner',
            'barangay' => 'Carangcang',
            'declared_classification' => 'Residential',
            'total_area' => 500,
            'record_status' => PropertyRecordStatus::Active,
            'taxability_status' => 'Taxable',
        ]);

        Sanctum::actingAs($this->clerk);

        $this->postJson('/api/applications/check-duplicates', [
            'pin' => '010-12-0003-001-05',
            'titleType' => 'TCT',
            'titleNumber' => 'TCT-55555',
            'surveyNumber' => 'PSD-05-998877',
        ])->assertOk()
            ->assertJsonPath('hasBlocking', true)
            ->assertJsonPath('hasWarnings', true)
            ->assertJsonCount(3, 'matches');

        // Matches standalone Property Master Record
        $this->postJson('/api/applications/check-duplicates', [
            'pin' => '010-12-0099-001-01',
        ])->assertOk()
            ->assertJsonPath('hasBlocking', true)
            ->assertJsonCount(1, 'matches');
    }

    public function test_duplicate_tin_returns_422_validation_error_on_taxpayer_store(): void
    {
        Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'First',
            'first_name' => 'Owner',
            'tin' => '999-888-777-000',
            'address' => 'Magarao',
            'contact' => '09171112222',
        ]);

        Sanctum::actingAs($this->clerk);

        // Rejects exact duplicate TIN AND unhyphenated duplicate TIN (normalized digits check)
        $this->postJson('/api/taxpayers', [
            'ownerType' => 'Individual',
            'lastName' => 'Second',
            'firstName' => 'Owner',
            'tin' => '999-888-777-000',
            'address' => 'Magarao',
            'contact' => '09173334444',
        ])->assertStatus(422)->assertJsonValidationErrors(['tin']);

        $this->postJson('/api/taxpayers', [
            'ownerType' => 'Individual',
            'lastName' => 'Third',
            'firstName' => 'Owner',
            'tin' => '999888777000',
            'address' => 'Magarao',
            'contact' => '09173335555',
        ])->assertStatus(422)->assertJsonValidationErrors(['tin']);
    }

    public function test_sanctum_idle_session_timeout_revokes_expired_tokens(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'rptms'],
            ['value' => ['sessionTimeout' => 15]],
        );
        Cache::forget('rptms_session_timeout_minutes');

        $tokenResult = $this->clerk->createToken('api');
        $plainTextToken = $tokenResult->plainTextToken;

        // Fresh token works
        $this->withHeader('Authorization', "Bearer {$plainTextToken}")
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('sessionTimeout', 15);

        // Simulate 20 minutes of inactivity (> 15 min timeout)
        PersonalAccessToken::query()
            ->where('id', $tokenResult->accessToken->id)
            ->update(['last_used_at' => now()->subMinutes(20)]);

        // Clear cached guard state inside the same test process so Sanctum re-validates the Bearer token
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$plainTextToken}")
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }
}
