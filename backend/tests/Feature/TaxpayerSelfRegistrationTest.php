<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\TaxpayerVerificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\TaxDeclaration;
use App\Models\Taxpayer;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaxpayerSelfRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $assessor;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->clerk = User::factory()->create([
            'username' => 'clerk_verify',
            'full_name' => 'Maria Assessment Clerk',
            'role' => UserRole::AssessmentClerk,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->assessor = User::factory()->create([
            'username' => 'assessor_verify',
            'full_name' => 'Jose Municipal Assessor',
            'role' => UserRole::MunicipalAssessor,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->cashier = User::factory()->create([
            'username' => 'cashier_verify',
            'full_name' => 'Ana Cashier',
            'role' => UserRole::Cashier,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);
    }

    public function test_public_registration_creates_pending_taxpayer_ignores_mass_assigned_role_and_notifies_clerks(): void
    {
        $response = $this->post('/api/auth/register', [
            'username' => 'juan.owner',
            'email' => 'juan.owner@example.test',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'role' => UserRole::Administrator->value,
            'status' => UserStatus::Active->value,
            'ownerType' => 'Individual',
            'lastName' => 'Dela Cruz',
            'firstName' => 'Juan',
            'contact' => '09171234567',
            'address' => 'Bell (Poblacion), Magarao, Camarines Sur',
            'tin' => '123-456-789-001',
            'claimedReference' => 'TD-2024-0001',
            'idDocumentType' => 'PhilSys National ID',
            'idFile' => UploadedFile::fake()->create('philsys.pdf', 200, 'application/pdf'),
            'privacyConsent' => '1',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('user.role', UserRole::Taxpayer->value)
            ->assertJsonPath('user.status', UserStatus::Pending->value)
            ->assertJsonPath('user.taxpayerId', null)
            ->assertJsonPath('request.status', TaxpayerVerificationStatus::Pending->value)
            ->assertJsonPath('request.idVersion', 1);

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotEmpty($response->json('request.idSha256Hash'));
        $this->assertStringEndsWith('/api/taxpayer-registration/me/id-document', (string) $response->json('request.idDownloadUrl'));

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $this->clerk->id,
            'type' => 'account_verification',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'TaxpayerAccountRequest',
            'entity_ref' => 'juan.owner',
            'action' => 'Submitted Taxpayer Self-Registration',
        ]);
    }

    public function test_pending_taxpayer_can_login_and_check_status_but_is_blocked_from_portal_and_internal_routes(): void
    {
        $reg = $this->registerSampleTaxpayer('pending.tp', 'pending.tp@example.test');
        $user = User::findOrFail($reg['user']['id']);

        // Pending taxpayer can log in to view verification status
        $loginRes = $this->postJson('/api/auth/login', [
            'username' => 'pending.tp',
            'password' => 'Secret123',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('user.status', UserStatus::Pending->value)
            ->assertJsonPath('user.verificationStatus', TaxpayerVerificationStatus::Pending->value);

        Sanctum::actingAs($user);

        // Allowed: own verification status & own ID document
        $this->getJson('/api/taxpayer-registration/me')
            ->assertOk()
            ->assertJsonPath('request.status', TaxpayerVerificationStatus::Pending->value);

        $this->get('/api/taxpayer-registration/me/id-document')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Blocked: all protected Taxpayer Portal endpoints
        $this->getJson('/api/portal/dues')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_PENDING_VERIFICATION');
        $this->getJson('/api/portal/bills')->assertForbidden();
        $this->getJson('/api/portal/soas')->assertForbidden();
        $this->getJson('/api/portal/payments')->assertForbidden();
        $this->getJson('/api/portal/notifications')->assertForbidden();

        // Blocked: all internal Property Management & staff endpoints
        $this->getJson('/api/applications')->assertForbidden();
        $this->getJson('/api/taxpayers')->assertForbidden();
        $this->getJson('/api/reviews')->assertForbidden();
        $this->getJson('/api/taxpayer-verifications')->assertForbidden();
    }

    public function test_portal_privacy_prevents_name_and_email_fallback_cross_taxpayer_leakage(): void
    {
        $realOwner = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'tin' => '222-333-444-000',
            'address' => 'Bell (Poblacion), Magarao',
            'contact' => '09171112222',
            'email' => 'real.juan@example.test',
        ]);

        $app = Application::create([
            'intake_ref' => 'INT-2026-901',
            'taxpayer_id' => $realOwner->id,
            'taxpayer_name' => 'Dela Cruz, Juan',
            'property_type' => 'Residential',
            'barangay' => 'Bell (Poblacion)',
            'submission_date' => '2026-01-10',
            'status' => ApplicationStatus::Active,
        ]);

        $assessment = Assessment::create([
            'application_id' => $app->id,
            'pin' => '026-20-0009-001-01',
            'arp_number' => '026-20-0009',
            'total_market_value' => 500000.00,
            'total_assessed_value' => 100000.00,
            'taxability_status' => 'Taxable',
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'status' => 'Authorized',
        ]);

        TaxDeclaration::create([
            'assessment_id' => $assessment->id,
            'td_number' => 'TD-2026-PRIVATE-01',
            'owner_name' => 'Juan Dela Cruz',
            'barangay' => 'Bell (Poblacion)',
            'total_market_value' => 500000.00,
            'total_assessed_value' => 100000.00,
            'effectivity_date' => '2026-01-01',
            'status' => 'Active',
        ]);

        // Unlinked Taxpayer user sharing the exact email -> blocked with 403
        $unlinkedSameEmail = User::factory()->create([
            'username' => 'spoof.email',
            'email' => 'real.juan@example.test',
            'full_name' => 'Juan Dela Cruz',
            'role' => UserRole::Taxpayer,
            'status' => UserStatus::Active,
            'taxpayer_id' => null,
        ]);

        Sanctum::actingAs($unlinkedSameEmail);
        $this->getJson('/api/portal/dues')->assertForbidden();

        // Different verified Taxpayer who shares the EXACT same full name -> sees ZERO of realOwner's TDs
        $differentOwnerSameName = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'tin' => '888-777-666-000',
            'address' => 'Barobaybay, Magarao',
            'contact' => '09179998888',
            'email' => 'other.juan@example.test',
        ]);

        $otherUser = User::factory()->create([
            'username' => 'other.juan',
            'email' => 'other.juan@example.test',
            'full_name' => 'Juan Dela Cruz',
            'role' => UserRole::Taxpayer,
            'status' => UserStatus::Active,
            'taxpayer_id' => $differentOwnerSameName->id,
        ]);

        Sanctum::actingAs($otherUser);
        $this->getJson('/api/portal/dues')
            ->assertOk()
            ->assertJsonCount(0, 'properties');
    }

    public function test_clerk_needs_info_resubmit_and_approve_link_with_one_to_one_owner_binding(): void
    {
        $existingOwner = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Reyes',
            'first_name' => 'Elena',
            'tin' => '321-654-987-000',
            'address' => 'San Isidro (Poblacion), Magarao',
            'contact' => '09182223333',
            'email' => 'elena.reyes@example.test',
        ]);

        $reg = $this->registerSampleTaxpayer('elena.reyes', 'elena.reyes@example.test', 'Reyes', 'Elena');
        $requestId = $reg['request']['id'];
        $tpUser = User::findOrFail($reg['user']['id']);

        // 1. Clerk requests clearer ID
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/taxpayer-verifications/{$requestId}/request-info", [
            'remarks' => 'ID image is blurry. Please upload a clearer photo.',
        ])->assertOk()
            ->assertJsonPath('status', TaxpayerVerificationStatus::NeedsInfo->value);

        // 2. Taxpayer uploads replacement ID
        Sanctum::actingAs($tpUser);
        $this->post('/api/taxpayer-registration/me/resubmit-id', [
            'idDocumentType' => 'Philippine Passport',
            'idFile' => UploadedFile::fake()->create('passport_clear.jpg', 180, 'image/jpeg'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('request.status', TaxpayerVerificationStatus::Pending->value)
            ->assertJsonPath('request.idVersion', 2);

        // 3. Clerk approves and links to existingOwner
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/taxpayer-verifications/{$requestId}/approve", [
            'mode' => 'link',
            'taxpayerId' => $existingOwner->id,
            'remarks' => 'Verified Passport against existing owner record.',
        ])->assertOk()
            ->assertJsonPath('status', TaxpayerVerificationStatus::Approved->value)
            ->assertJsonPath('linkedTaxpayerId', $existingOwner->id);

        // 4. Taxpayer now has full Taxpayer Portal access scoped to existingOwner
        Sanctum::actingAs($tpUser->fresh());
        $this->getJson('/api/portal/dues')
            ->assertOk()
            ->assertJsonPath('taxpayer.id', $existingOwner->id);

        // 5. Second registrant cannot be linked to the SAME already-linked Taxpayer record
        $secondReg = $this->registerSampleTaxpayer('impostor.elena', 'impostor@example.test', 'Reyes', 'Elena');
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/taxpayer-verifications/{$secondReg['request']['id']}/approve", [
            'mode' => 'link',
            'taxpayerId' => $existingOwner->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['taxpayerId']);
    }

    public function test_clerk_approve_create_new_taxpayer_and_reject_deactivates_and_revokes_tokens(): void
    {
        // Approve & Create New Taxpayer
        $regA = $this->registerSampleTaxpayer('new.owner', 'new.owner@example.test', 'Santos', 'Marco', '555-666-777-000');

        Sanctum::actingAs($this->clerk);
        $approveRes = $this->postJson("/api/taxpayer-verifications/{$regA['request']['id']}/approve", [
            'mode' => 'create',
            'remarks' => 'Verified ID; new taxpayer record created.',
        ])->assertOk()
            ->assertJsonPath('status', TaxpayerVerificationStatus::Approved->value);

        $createdTaxpayerId = $approveRes->json('linkedTaxpayerId');
        $this->assertNotNull($createdTaxpayerId);
        $this->assertDatabaseHas('taxpayers', [
            'id' => $createdTaxpayerId,
            'tin' => '555-666-777-000',
            'last_name' => 'Santos',
        ]);

        // Reject registration -> deactivates user, revokes tokens, blocks login
        $regB = $this->registerSampleTaxpayer('fake.applicant', 'fake@example.test', 'Fake', 'Person');
        $rejectedUser = User::findOrFail($regB['user']['id']);
        $this->assertGreaterThan(0, $rejectedUser->tokens()->count());

        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/taxpayer-verifications/{$regB['request']['id']}/reject", [
            'remarks' => 'Submitted document is not a valid government-issued ID.',
        ])->assertOk()
            ->assertJsonPath('status', TaxpayerVerificationStatus::Rejected->value);

        $this->assertSame(UserStatus::Inactive, $rejectedUser->fresh()->status);
        $this->assertSame(0, $rejectedUser->tokens()->count());

        $this->postJson('/api/auth/login', [
            'username' => 'fake.applicant',
            'password' => 'Secret123',
        ])->assertStatus(422);
    }

    public function test_assessor_oversight_can_suspend_linked_account_and_non_pm_roles_are_forbidden(): void
    {
        $reg = $this->registerSampleTaxpayer('linked.user', 'linked.user@example.test', 'Mendoza', 'Liza');
        $requestId = $reg['request']['id'];
        $tpUser = User::findOrFail($reg['user']['id']);

        // Cashier (non-PM) gets 403 on all staff verification endpoints
        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/taxpayer-verifications')->assertForbidden();
        $this->getJson('/api/taxpayer-verifications/summary')->assertForbidden();
        $this->get("/api/taxpayer-verifications/{$requestId}/id-document")->assertForbidden();

        // Assessor cannot execute Clerk-only approve/reject/request-info
        Sanctum::actingAs($this->assessor);
        $this->getJson('/api/taxpayer-verifications')->assertOk();
        $this->get("/api/taxpayer-verifications/{$requestId}/id-document")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson("/api/taxpayer-verifications/{$requestId}/approve", ['mode' => 'create'])->assertForbidden();
        $this->postJson("/api/taxpayer-verifications/{$requestId}/reject", ['remarks' => 'Not assessor duty'])->assertForbidden();

        // Clerk approves first
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/taxpayer-verifications/{$requestId}/approve", ['mode' => 'create'])->assertOk();

        // Assessor suspends linked account -> locks user, revokes tokens, notifies Clerk, logs audit
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/taxpayer-verifications/{$requestId}/suspend", [
            'reason' => 'Suspected mislinked owner record pending physical audit.',
        ])->assertOk()
            ->assertJsonPath('status', TaxpayerVerificationStatus::Suspended->value);

        $this->assertSame(UserStatus::Locked, $tpUser->fresh()->status);
        $this->assertSame(0, $tpUser->tokens()->count());
        $this->assertTrue(
            UserNotification::where('user_id', $this->clerk->id)
                ->where('type', 'account_suspended')
                ->exists()
        );
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'TaxpayerAccountRequest',
            'entity_id' => $requestId,
            'action' => 'Suspended Linked Taxpayer Account',
        ]);

        // Suspended taxpayer cannot log in
        $this->postJson('/api/auth/login', [
            'username' => 'linked.user',
            'password' => 'Secret123',
        ])->assertStatus(422);
    }

    private function registerSampleTaxpayer(
        string $username,
        string $email,
        string $lastName = 'Owner',
        string $firstName = 'Sample',
        ?string $tin = null,
    ): array {
        $payload = [
            'username' => $username,
            'email' => $email,
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'ownerType' => 'Individual',
            'lastName' => $lastName,
            'firstName' => $firstName,
            'contact' => '09175550000',
            'address' => 'Magarao, Camarines Sur',
            'idDocumentType' => 'PhilSys National ID',
            'idFile' => UploadedFile::fake()->create('gov_id.png', 100, 'image/png'),
            'privacyConsent' => '1',
        ];
        if ($tin !== null) {
            $payload['tin'] = $tin;
        }

        $res = $this->post('/api/auth/register', $payload, ['Accept' => 'application/json']);
        $res->assertCreated();

        return $res->json();
    }
}
