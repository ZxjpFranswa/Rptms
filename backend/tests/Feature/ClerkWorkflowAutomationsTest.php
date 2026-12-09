<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Mail\RptmsNotificationMail;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Taxpayer;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClerkWorkflowAutomationsTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $assessor;

    private User $admin;

    private Taxpayer $taxpayer;

    private User $taxpayerUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();

        $this->clerk = User::factory()->create([
            'username' => 'clerk_auto',
            'full_name' => 'Maria Clerk',
            'role' => UserRole::AssessmentClerk,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->assessor = User::factory()->create([
            'username' => 'assessor_auto',
            'full_name' => 'Jose Assessor',
            'role' => UserRole::MunicipalAssessor,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->admin = User::factory()->create([
            'username' => 'admin_auto',
            'full_name' => 'System Admin',
            'role' => UserRole::Administrator,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->taxpayer = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Mendoza',
            'first_name' => 'Carlos',
            'tin' => '456-789-123-000',
            'address' => 'Bell (Poblacion), Magarao, Camarines Sur',
            'contact' => '09171234500',
            'email' => 'carlos.mendoza@example.test',
        ]);

        $this->taxpayerUser = User::factory()->create([
            'username' => 'carlos.mendoza',
            'email' => 'carlos.mendoza@example.test',
            'full_name' => 'Carlos Mendoza',
            'role' => UserRole::Taxpayer,
            'status' => UserStatus::Active,
            'taxpayer_id' => $this->taxpayer->id,
            'password' => Hash::make('demo'),
        ]);
    }

    private function createCompleteOnlineDeclaration(
        string $titleNumber = 'TCT-080-2026111001',
        string $propertyKind = 'Land',
        array $plantsTrees = [],
    ): array {
        Sanctum::actingAs($this->taxpayerUser);

        $draftRes = $this->postJson('/api/portal/declarations', [
            'isOwnerDeclarant' => true,
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => $titleNumber,
                'propertyKind' => $propertyKind,
                'landClassification' => 'Residential',
                'actualUse' => 'Residential',
                'totalArea' => 300,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'barangay' => 'Bell (Poblacion)',
                'street' => 'Rizal Street',
            ],
            'technical' => [
                'northBoundary' => 'Rizal St',
                'southBoundary' => 'Lot 10',
                'eastBoundary' => 'Lot 11',
                'westBoundary' => 'Lot 12',
                'buildingClassification' => $propertyKind === 'Land with Improvements' ? 'Commercial' : null,
                'buildingActualUse' => $propertyKind === 'Land with Improvements' ? 'Commercial' : null,
                'buildingType' => $propertyKind === 'Land with Improvements' ? 'Type II - Semi-Concrete' : null,
                'floors' => $propertyKind === 'Land with Improvements' ? 2 : null,
                'buildingArea' => $propertyKind === 'Land with Improvements' ? 120 : null,
                'yearBuilt' => $propertyKind === 'Land with Improvements' ? 2018 : null,
                'plantsTrees' => $plantsTrees,
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');
        $required = $propertyKind === 'Land with Improvements'
            ? ['Title', 'Survey Plan', 'Building Plans', 'Construction Specifications']
            : ['Title', 'Survey Plan'];

        foreach ($required as $idx => $docType) {
            $this->post("/api/portal/declarations/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->createWithContent(
                    strtolower(str_replace(' ', '_', $docType)).'.pdf',
                    "%PDF-1.4 unique content for {$docType} #{$idx} ".bin2hex(random_bytes(8)),
                ),
            ])->assertCreated();
        }

        return ['id' => $appId, 'intakeRef' => $draftRes->json('intakeRef')];
    }

    public function test_online_submission_auto_confirms_prior_record_check_screens_ready_and_supports_one_click_fast_track(): void
    {
        $created = $this->createCompleteOnlineDeclaration('TCT-080-2026111101');
        $appId = $created['id'];

        Sanctum::actingAs($this->taxpayerUser);
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingAssessorReview->value);

        $app = Application::findOrFail($appId);
        $this->assertTrue((bool) $app->prior_record_search_confirmed);

        // Municipal Assessor approves Stage 1 taxpayer documents -> Pending_Intake (For Clerk Encoding)
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/approve-documents")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingIntake->value);

        // Automated pre-intake screening reports 'needs_review' until Clerk assigns PIN, field checks & syncs appraisal
        Sanctum::actingAs($this->clerk);
        $this->getJson("/api/applications/{$appId}/intake-screening")
            ->assertOk()
            ->assertJsonPath('verdict', 'needs_review')
            ->assertJsonPath('canFastTrack', false);

        // Clerk assigns BLGF PIN, records field verification, and initializes appraisal draft
        $pinRes = $this->getJson('/api/applications/suggest-pin?barangay=Bell%20(Poblacion)')->assertOk();
        $this->patchJson("/api/applications/{$appId}", [
            'property' => [
                'pin' => $pinRes->json('pin'),
                'arpNumber' => $pinRes->json('arpNumber'),
            ],
            'technical' => [
                'mappingReference' => 'Sec. 001 / Map 01',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();

        // Automated screening now reports 'ready' (100%)
        $this->getJson("/api/applications/{$appId}/intake-screening")
            ->assertOk()
            ->assertJsonPath('verdict', 'ready')
            ->assertJsonPath('score', 100)
            ->assertJsonPath('canFastTrack', true);

        // Summary reflects readyForFastTrack count
        $this->getJson('/api/applications/summary')
            ->assertOk()
            ->assertJsonPath('pendingIntake', 1)
            ->assertJsonPath('readyForFastTrack', 1);

        // Fast-Track forwards the complete packet (with verified docs & appraisal) to Under_Review
        $this->postJson("/api/applications/{$appId}/fast-track")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('verificationStatus', 'Verified')
            ->assertJsonPath('lastAction', 'Fast-Tracked Complete Packet');

        // Receiving slip was auto-archived and is accessible via notices API
        $noticesRes = $this->getJson("/api/applications/{$appId}/notices")->assertOk();
        $this->assertGreaterThanOrEqual(1, count($noticesRes->json()));
        $firstNoticeUrl = $noticesRes->json('0.url');
        $this->get($firstNoticeUrl)->assertOk();
    }

    public function test_online_filings_route_directly_to_pending_assessor_review_even_when_legacy_auto_forward_enabled(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'rptms'],
            ['value' => [
                'emailNotifications' => true,
                'autoForwardCleanOnlineFilings' => true,
                'autoInitializeDraftAssessment' => true,
            ]],
        );

        $created = $this->createCompleteOnlineDeclaration('TCT-080-2026111202');
        $appId = $created['id'];

        Sanctum::actingAs($this->taxpayerUser);
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::PendingAssessorReview->value);

        Mail::assertSent(RptmsNotificationMail::class);
    }

    public function test_taxpayer_identity_match_scoring_recommends_link_or_create_accurately(): void
    {
        // Case 1: Self-registration matching existing Taxpayer's TIN + name -> recommends 'link'
        $matchingReg = $this->post('/api/auth/register', [
            'username' => 'carlos.match',
            'email' => 'carlos.match@example.test',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'ownerType' => 'Individual',
            'lastName' => 'Dela Cruz',
            'firstName' => 'Elena',
            'contact' => '09178889999',
            'address' => 'Bell (Poblacion), Magarao',
            'tin' => '999-888-777-000',
            'idDocumentType' => 'PhilSys National ID',
            'idFile' => UploadedFile::fake()->create('id.pdf', 120, 'application/pdf'),
            'privacyConsent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $unlinkedOwner = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Elena',
            'tin' => '999-888-777-000',
            'address' => 'Bell (Poblacion), Magarao',
            'contact' => '09178889999',
        ]);

        Sanctum::actingAs($this->clerk);
        $this->getJson('/api/taxpayer-verifications/'.$matchingReg->json('request.id').'/matches')
            ->assertOk()
            ->assertJsonPath('recommendedAction', 'link')
            ->assertJsonPath('recommendedTaxpayerId', $unlinkedOwner->id);

        // Case 2: Brand-new taxpayer with no matching records -> recommends 'create'
        $freshReg = $this->post('/api/auth/register', [
            'username' => 'brandnew.owner',
            'email' => 'brandnew.owner@example.test',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'ownerType' => 'Individual',
            'lastName' => 'Zabaleta',
            'firstName' => 'Ramon',
            'contact' => '09195551234',
            'address' => 'Casuray, Magarao',
            'idDocumentType' => 'Philippine Passport',
            'idFile' => UploadedFile::fake()->create('passport.pdf', 120, 'application/pdf'),
            'privacyConsent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->getJson('/api/taxpayer-verifications/'.$freshReg->json('request.id').'/matches')
            ->assertOk()
            ->assertJsonPath('recommendedAction', 'create')
            ->assertJsonPath('recommendedTaxpayerId', null);
    }

    public function test_blgf_pin_suggestion_returns_next_conflict_free_sequence_per_barangay(): void
    {
        Sanctum::actingAs($this->clerk);

        // First suggestion for Bell (Poblacion) (Camarines Sur 026, Magarao 20, Brgy 0002) -> 026-20-0002-001-01
        $first = $this->getJson('/api/applications/suggest-pin?barangay=Bell%20(Poblacion)')
            ->assertOk()
            ->assertJsonPath('pin', '026-20-0002-001-01')
            ->assertJsonPath('arpNumber', '026-20-0002-0001')
            ->assertJsonPath('provinceCode', '026')
            ->assertJsonPath('municipalityCode', '20')
            ->assertJsonPath('barangayCode', '0002')
            ->assertJsonPath('nextParcel', 1);

        // Persist a Property holding 026-20-0002-001-01
        Property::create([
            'pin' => $first->json('pin'),
            'arp_number' => $first->json('arpNumber'),
            'taxpayer_id' => $this->taxpayer->id,
            'declared_owner_name' => $this->taxpayer->display_name,
            'property_kind' => 'Land',
            'barangay' => 'Bell (Poblacion)',
            'municipality' => 'Magarao',
            'province' => 'Camarines Sur',
            'zip' => '4403',
            'declared_classification' => 'Residential',
            'total_area' => 250,
            'area_unit' => 'sq.m',
            'record_status' => 'Active',
            'taxability_status' => 'Taxable',
        ]);

        // Next suggestion automatically increments to 026-20-0002-001-02
        $this->getJson('/api/applications/suggest-pin?barangay=Bell%20(Poblacion)')
            ->assertOk()
            ->assertJsonPath('pin', '026-20-0002-001-02')
            ->assertJsonPath('arpNumber', '026-20-0002-0002')
            ->assertJsonPath('nextParcel', 2);
    }

    public function test_approving_registration_auto_initializes_draft_assessment_with_land_and_building_items(): void
    {
        $created = $this->createCompleteOnlineDeclaration(
            'TCT-080-2026111303',
            'Land with Improvements',
            [
                [
                    'plantKind' => 'Coconut',
                    'ageBracket' => '10-20 years',
                    'bearingStatus' => 'Bearing',
                    'quantity' => 50,
                ],
            ],
        );
        $appId = $created['id'];

        Sanctum::actingAs($this->taxpayerUser);
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])->assertOk();

        // Municipal Assessor approves Stage 1 docs -> forwards to Clerk encoding queue
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/approve-documents")->assertOk();

        // Clerk assigns BLGF PIN, records field verification, syncs appraisal draft (Land + Building + Plants), and forwards
        Sanctum::actingAs($this->clerk);
        $pinRes = $this->getJson('/api/applications/suggest-pin?barangay=Bell%20(Poblacion)')->assertOk();
        $this->patchJson("/api/applications/{$appId}", [
            'property' => [
                'pin' => $pinRes->json('pin'),
                'arpNumber' => $pinRes->json('arpNumber'),
            ],
            'technical' => [
                'mappingReference' => 'Sec. 001 / Map 02',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ])->assertOk();
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();
        $this->postJson("/api/applications/{$appId}/fast-track")->assertOk();

        // Assessor reviews by exception and approves + issues TD in one step (no re-verification of Clerk-verified docs)
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/approve", [
            'remarks' => 'Verified land and semi-concrete house.',
            'pin' => $pinRes->json('pin'),
            'arpNumber' => $pinRes->json('arpNumber'),
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value)
            ->assertJsonPath('assessmentSummary.status', 'Authorized');

        // Assessment was authorized in one step with Land + Building + Plants/Trees items and an issued TD!
        $assessment = Assessment::where('application_id', $appId)->with(['items', 'taxDeclaration'])->first();
        $this->assertNotNull($assessment);
        $this->assertSame('Authorized', $assessment->status);
        $this->assertNotNull($assessment->taxDeclaration?->td_number);
        $this->assertSame('Taxable', $assessment->taxability_status);
        $this->assertCount(3, $assessment->items);

        $landItem = $assessment->items->firstWhere('item_type', 'Land');
        $bldgItem = $assessment->items->firstWhere('item_type', 'Building');
        $plantItem = $assessment->items->firstWhere('item_type', 'Plants/Trees');

        $this->assertNotNull($landItem);
        $this->assertEquals(300.0, (float) $landItem->area_sqm);

        $this->assertNotNull($bldgItem);
        $this->assertSame('Commercial', $bldgItem->classification);
        $this->assertSame('Commercial', $bldgItem->actual_use);
        $this->assertEquals(120.0, (float) $bldgItem->area_sqm);
        $this->assertSame('Type II - Semi-Concrete', $bldgItem->details['structural_type'] ?? null);
        $this->assertSame(2, $bldgItem->details['number_of_storeys'] ?? null);
        $this->assertSame(2018, $bldgItem->details['year_built'] ?? null);
        $this->assertSame(max(0, (int) now()->year - 2018), $bldgItem->details['age_years'] ?? null);

        $this->assertNotNull($plantItem);
        $this->assertEquals(50.0, (float) $plantItem->area_sqm);
        $this->assertSame('Coconut', $plantItem->details['plant_kind'] ?? null);
        $this->assertSame('10-20 years', $plantItem->details['age_bracket'] ?? null);
        $this->assertSame('Bearing', $plantItem->details['bearing_status'] ?? null);
        $this->assertEquals(50, (int) ($plantItem->details['quantity_trees'] ?? 0));

        // Approval confirmation notice archived in generated-notices/ and NOT flagged by orphan audit
        $notices = $this->getJson("/api/applications/{$appId}/notices")->assertOk()->json();
        $this->assertTrue(collect($notices)->contains(fn ($n) => str_contains($n['fileName'], 'APPROVAL-NOTICE')));

        $this->artisan('storage:audit-orphans')
            ->expectsOutputToContain('0 orphaned')
            ->assertExitCode(0);
    }

    public function test_identical_file_bytes_across_slots_returns_duplicate_warning_and_flags_intake_screening(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'lastName' => 'HashTest',
                'firstName' => 'Lina',
                'address' => 'Bell (Poblacion), Magarao',
                'contact' => '09176667777',
            ],
            'property' => [
                'pin' => '026-20-0002-001-88',
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-080-2026111404',
                'propertyKind' => 'Land',
                'landClassification' => 'Residential',
                'totalArea' => 200,
            ],
            'location' => [
                'barangay' => 'Bell (Poblacion)',
                'street' => 'Poblacion Rd',
            ],
            'technical' => [
                'northBoundary' => 'N',
                'southBoundary' => 'S',
                'eastBoundary' => 'E',
                'westBoundary' => 'W',
                'mappingReference' => 'Sec. 001 / Map 04',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');
        $identicalBytes = '%PDF-1.4 EXACT SAME FILE CONTENT FOR TESTING SHA256';

        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->createWithContent('title.pdf', $identicalBytes),
        ])->assertCreated()
            ->assertJsonPath('duplicateWarning', null);

        $dupRes = $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Survey Plan',
            'file' => UploadedFile::fake()->createWithContent('survey.pdf', $identicalBytes),
        ])->assertCreated();

        $this->assertNotEmpty($dupRes->json('duplicateWarning'));

        // Initialize draft appraisal so only the identical SHA-256 hash flags verdict = needs_review
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();

        // Checklist is complete (Title + Survey Plan), but identical file hash flags screening verdict = needs_review
        $this->getJson("/api/applications/{$appId}/intake-screening")
            ->assertOk()
            ->assertJsonPath('verdict', 'needs_review')
            ->assertJsonCount(1, 'duplicateFilePairs');
    }

    public function test_email_notifications_respect_settings_and_sla_reminders_are_deduplicated(): void
    {
        $created = $this->createCompleteOnlineDeclaration('TCT-080-2026111505');
        $appId = $created['id'];

        // Disable email notifications -> submit should NOT send email
        Setting::query()->updateOrCreate(
            ['key' => 'rptms'],
            ['value' => ['emailNotifications' => false]],
        );

        Sanctum::actingAs($this->taxpayerUser);
        $this->postJson("/api/portal/declarations/{$appId}/submit", ['attested' => true])->assertOk();
        Mail::assertNothingSent();

        // Re-enable email notifications and age the Pending_Intake application by 5 days
        Setting::query()->updateOrCreate(
            ['key' => 'rptms'],
            ['value' => ['emailNotifications' => true]],
        );

        Application::where('id', $appId)->update([
            'taxpayer_submitted_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        // First SLA run alerts Municipal Assessor once for aging Pending_Assessor_Review
        $this->artisan('workflow:send-sla-reminders --intake-days=3')
            ->expectsOutputToContain('1 pending-assessor-review')
            ->assertExitCode(0);

        $this->assertSame(
            1,
            UserNotification::where('user_id', $this->assessor->id)
                ->where('type', 'sla_reminder')
                ->count(),
        );

        // Re-running on the same day must NOT duplicate reminders
        $this->artisan('workflow:send-sla-reminders --intake-days=3')
            ->expectsOutputToContain('0 pending-assessor-review')
            ->assertExitCode(0);

        // Municipal Assessor returns to taxpayer -> triggers automated email + Deficiency Notice archive
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/return", [
            'reason' => 'Please clarify lot number.',
        ])->assertOk();

        Mail::assertSent(RptmsNotificationMail::class, function (RptmsNotificationMail $mail) {
            return $mail->hasTo('carlos.mendoza@example.test');
        });

        $notices = $this->getJson("/api/applications/{$appId}/notices")->assertOk()->json();
        $this->assertTrue(collect($notices)->contains(fn ($n) => str_contains($n['fileName'], 'DEFICIENCY-NOTICE')));
    }
}
