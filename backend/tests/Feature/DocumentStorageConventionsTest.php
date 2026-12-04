<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationLandPhoto;
use App\Models\TaxpayerAccountRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentStorageConventionsTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $assessor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->clerk = User::factory()->create([
            'username' => 'clerk_storage',
            'full_name' => 'Maria Clerk',
            'role' => UserRole::AssessmentClerk,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->assessor = User::factory()->create([
            'username' => 'assessor_storage',
            'full_name' => 'Jose Assessor',
            'role' => UserRole::MunicipalAssessor,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);
    }

    public function test_documents_use_dedicated_folders_and_collision_proof_names_without_overwriting(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'lastName' => 'Dela Cruz',
                'firstName' => 'Juan',
                'address' => 'Bell (Poblacion), Magarao',
                'contact' => '09171234567',
            ],
            'property' => [
                'titleType' => 'TCT',
                'propertyKind' => 'Land with Improvements',
                'landClassification' => 'Residential',
                'totalArea' => 250,
            ],
            'location' => [
                'barangay' => 'Bell (Poblacion)',
                'street' => 'Rizal St',
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');
        $intakeRef = $draftRes->json('intakeRef');
        $year = substr($intakeRef, 4, 4);

        // Upload Title (v1) using generic filename scan.pdf
        $v1Res = $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->create('scan.pdf', 120, 'application/pdf'),
        ])->assertCreated();

        $v1FileName = $v1Res->json('fileName');
        $this->assertSame('scan.pdf', $v1Res->json('originalFileName'));
        $this->assertSame("applications/{$year}/{$intakeRef}/title", $v1Res->json('storageFolder'));
        $this->assertMatchesRegularExpression(
            "/^{$intakeRef}_TITLE_\d{8}_v1_[0-9a-f]{6}\.pdf$/",
            $v1FileName,
        );

        // Upload Survey Plan using the EXACT SAME original filename scan.pdf
        $surveyRes = $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Survey Plan',
            'file' => UploadedFile::fake()->create('scan.pdf', 110, 'application/pdf'),
        ])->assertCreated();

        $surveyFileName = $surveyRes->json('fileName');
        $this->assertSame("applications/{$year}/{$intakeRef}/survey-plan", $surveyRes->json('storageFolder'));
        $this->assertMatchesRegularExpression(
            "/^{$intakeRef}_SURVEY-PLAN_\d{8}_v1_[0-9a-f]{6}\.pdf$/",
            $surveyFileName,
        );

        // Upload Title (v2 replacement) ALSO named scan.pdf -> must NOT overwrite v1
        $v2Res = $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->create('scan.pdf', 150, 'application/pdf'),
        ])->assertCreated()
            ->assertJsonPath('version', 2);

        $v2FileName = $v2Res->json('fileName');
        $this->assertNotSame($v1FileName, $v2FileName);
        $this->assertMatchesRegularExpression(
            "/^{$intakeRef}_TITLE_\d{8}_v2_[0-9a-f]{6}\.pdf$/",
            $v2FileName,
        );

        $v1Path = "applications/{$year}/{$intakeRef}/title/{$v1FileName}";
        $v2Path = "applications/{$year}/{$intakeRef}/title/{$v2FileName}";
        $surveyPath = "applications/{$year}/{$intakeRef}/survey-plan/{$surveyFileName}";

        Storage::disk('local')->assertExists($v1Path);
        Storage::disk('local')->assertExists($v2Path);
        Storage::disk('local')->assertExists($surveyPath);

        // Streamed response Content-Disposition must carry the canonical v2 filename
        $download = $this->get("/api/applications/{$appId}/documents/Title")->assertOk();
        $this->assertStringContainsString($v2FileName, (string) $download->headers->get('Content-Disposition'));
    }

    public function test_land_photos_use_category_subfolders_and_canonical_names(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'propertyType' => 'Agricultural',
            'taxpayer' => [
                'lastName' => 'Santos',
                'firstName' => 'Pedro',
                'address' => 'Carangcang, Magarao',
                'contact' => '09181112222',
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');
        $intakeRef = $draftRes->json('intakeRef');
        $year = substr($intakeRef, 4, 4);

        $groundRes = $this->post("/api/applications/{$appId}/land-photos", [
            'title' => 'Parcel Overview',
            'category' => 'Ground View',
            'file' => UploadedFile::fake()->create('IMG_0001.jpg', 120, 'image/jpeg'),
        ])->assertCreated();

        $frontageRes = $this->post("/api/applications/{$appId}/land-photos", [
            'title' => 'Barangay Road Frontage',
            'category' => 'Frontage / Road Access',
            'file' => UploadedFile::fake()->create('IMG_0001.jpg', 140, 'image/jpeg'),
        ])->assertCreated();

        $this->assertSame(
            "applications/{$year}/{$intakeRef}/land-photos/ground-view",
            $groundRes->json('storage_folder'),
        );
        $this->assertSame('IMG_0001.jpg', $groundRes->json('original_file_name'));
        $this->assertMatchesRegularExpression(
            "/^{$intakeRef}_PHOTO_GROUND_\d{8}_01_[0-9a-f]{6}\.jpg$/",
            $groundRes->json('file_name'),
        );

        $this->assertSame(
            "applications/{$year}/{$intakeRef}/land-photos/frontage-road-access",
            $frontageRes->json('storage_folder'),
        );
        $this->assertMatchesRegularExpression(
            "/^{$intakeRef}_PHOTO_FRONTAGE_\d{8}_02_[0-9a-f]{6}\.jpg$/",
            $frontageRes->json('file_name'),
        );

        Storage::disk('local')->assertExists(
            $groundRes->json('storage_folder').'/'.$groundRes->json('file_name'),
        );
        Storage::disk('local')->assertExists(
            $frontageRes->json('storage_folder').'/'.$frontageRes->json('file_name'),
        );
    }

    public function test_discarding_draft_purges_uploaded_documents_and_land_photos_from_disk(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'lastName' => 'DraftCleanup',
                'firstName' => 'Ana',
                'address' => 'Bell (Poblacion), Magarao',
                'contact' => '09179998888',
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');

        $docRes = $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->create('draft_title.pdf', 100, 'application/pdf'),
        ])->assertCreated();

        $photoRes = $this->post("/api/applications/{$appId}/land-photos", [
            'title' => 'Temp Photo',
            'category' => 'Ground View',
            'file' => UploadedFile::fake()->create('temp.png', 90, 'image/png'),
        ])->assertCreated();

        $docPath = $docRes->json('storageFolder').'/'.$docRes->json('fileName');
        $photoPath = $photoRes->json('storage_folder').'/'.$photoRes->json('file_name');

        Storage::disk('local')->assertExists($docPath);
        Storage::disk('local')->assertExists($photoPath);

        $this->deleteJson("/api/applications/{$appId}")->assertOk();

        $this->assertSoftDeleted('applications', ['id' => $appId]);
        Storage::disk('local')->assertMissing($docPath);
        Storage::disk('local')->assertMissing($photoPath);
        $this->assertSame(0, ApplicationLandPhoto::where('application_id', $appId)->count());
    }

    public function test_taxpayer_verification_id_uses_dedicated_folder_and_archives_prior_versions(): void
    {
        $regRes = $this->post('/api/auth/register', [
            'username' => 'maria.santos',
            'email' => 'maria.santos@example.test',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'ownerType' => 'Individual',
            'lastName' => 'Santos',
            'firstName' => 'Maria',
            'contact' => '09171239999',
            'address' => 'San Isidro (Poblacion), Magarao',
            'idDocumentType' => 'PhilSys National ID',
            'idFile' => UploadedFile::fake()->create('my_id.pdf', 150, 'application/pdf'),
            'privacyConsent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $requestId = $regRes->json('request.id');
        $v1File = $regRes->json('request.idFileName');
        $v1Folder = $regRes->json('request.idStorageFolder');
        $v1Path = "{$v1Folder}/{$v1File}";

        $this->assertSame('my_id.pdf', $regRes->json('request.idOriginalFileName'));
        $this->assertStringEndsWith('/government-id', $v1Folder);
        $this->assertMatchesRegularExpression('/^VER_MARIA-SANTOS_PHILSYS_\d{8}_v1_[0-9a-f]{6}\.pdf$/', $v1File);
        Storage::disk('local')->assertExists($v1Path);

        // Clerk requests clearer ID
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/taxpayer-verifications/{$requestId}/request-info", [
            'remarks' => 'Please upload a clearer copy of your ID.',
        ])->assertOk();

        // Taxpayer resubmits ID (v2)
        $tpUser = User::findOrFail($regRes->json('user.id'));
        Sanctum::actingAs($tpUser);

        $resubmitRes = $this->post('/api/taxpayer-registration/me/resubmit-id', [
            'idDocumentType' => 'Philippine Passport',
            'idFile' => UploadedFile::fake()->create('passport.jpg', 180, 'image/jpeg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $v2File = $resubmitRes->json('request.idFileName');
        $v2Folder = $resubmitRes->json('request.idStorageFolder');
        $v2Path = "{$v2Folder}/{$v2File}";

        $this->assertSame($v1Folder, $v2Folder);
        $this->assertSame('passport.jpg', $resubmitRes->json('request.idOriginalFileName'));
        $this->assertSame(1, $resubmitRes->json('request.idArchivedVersionsCount'));
        $this->assertMatchesRegularExpression('/^VER_MARIA-SANTOS_PASSPORT_\d{8}_v2_[0-9a-f]{6}\.jpg$/', $v2File);

        Storage::disk('local')->assertExists($v1Path);
        Storage::disk('local')->assertExists($v2Path);

        $record = TaxpayerAccountRequest::findOrFail($requestId);
        $this->assertCount(1, $record->id_archived_versions ?? []);
        $this->assertSame($v1Path, $record->id_archived_versions[0]['storagePath']);

        // Orphan audit must recognize BOTH v1 (archived) and v2 (current) as referenced (0 orphans)
        $this->artisan('storage:audit-orphans')
            ->expectsOutputToContain('0 orphaned')
            ->assertExitCode(0);
    }

    public function test_clerk_resubmission_blocks_rejected_optional_supporting_document(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'priorRecordSearchConfirmed' => true,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'ownerType' => 'Individual',
                'lastName' => 'Garcia',
                'firstName' => 'Liza',
                'address' => 'Bell (Poblacion), Magarao',
                'contact' => '09173334444',
            ],
            'property' => [
                'pin' => '026-20-0002-001-77',
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-080-2026999001',
                'propertyKind' => 'Land',
                'landClassification' => 'Residential',
                'totalArea' => 200,
            ],
            'location' => [
                'barangay' => 'Bell (Poblacion)',
                'street' => 'Mabini St',
            ],
            'technical' => [
                'northBoundary' => 'Road',
                'southBoundary' => 'Lot 2',
                'eastBoundary' => 'Lot 3',
                'westBoundary' => 'Lot 4',
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');

        // Upload all required docs + 1 optional conditional doc (Deed of Sale) & sync draft appraisal
        foreach (['Title', 'Survey Plan', 'Deed of Sale'] as $docType) {
            $this->post("/api/applications/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
            ])->assertCreated();
        }
        $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();

        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value);

        // Assessor verifies required docs, rejects the optional Deed of Sale, and returns application
        Sanctum::actingAs($this->assessor);
        $this->patchJson("/api/applications/{$appId}/documents/Deed%20of%20Sale", [
            'uploadStatus' => 'Rejected',
            'rejectionRemarks' => 'Deed of Sale scan is cut off at the signature page.',
        ])->assertOk();

        $this->postJson("/api/applications/{$appId}/return", [
            'reason' => 'Fix rejected Deed of Sale before resubmitting.',
        ])->assertOk();

        // Clerk attempting to resubmit without fixing the rejected optional doc MUST be blocked
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/applications/{$appId}/resubmit", [
            'correctionNotes' => 'Trying to resubmit with rejected optional doc.',
        ])->assertStatus(422)->assertJsonValidationErrors(['documents']);

        // Replacing the rejected optional doc unblocks resubmission
        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Deed of Sale',
            'file' => UploadedFile::fake()->create('deed_clear.pdf', 130, 'application/pdf'),
        ])->assertCreated();

        $this->postJson("/api/applications/{$appId}/resubmit", [
            'correctionNotes' => 'Uploaded full clear scan of Deed of Sale.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value);
    }

    public function test_legacy_migration_and_orphan_audit_commands_work_safely(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'propertyType' => 'Residential',
            'taxpayer' => [
                'lastName' => 'Legacy',
                'firstName' => 'Owner',
                'address' => 'Bell (Poblacion), Magarao',
                'contact' => '09175556666',
            ],
        ])->assertCreated();

        $application = Application::findOrFail($draftRes->json('id'));
        $year = substr($application->intake_ref, 4, 4);

        // Simulate a pre-Phase-1 legacy flat-UUID document
        $legacyPath = "applications/{$application->id}/legacyRandomHash1234567890.pdf";
        Storage::disk('local')->put($legacyPath, '%PDF-1.4 mock content');

        $doc = ApplicationDocument::where('application_id', $application->id)
            ->where('type', 'Title')
            ->firstOrFail();

        $doc->update([
            'upload_status' => 'Uploaded',
            'file_name' => 'old_title_scan.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'storage_path' => $legacyPath,
            'uploaded_at' => now(),
        ]);

        // Place an unreferenced orphan file on disk
        $orphanPath = 'applications/2026/INT-2026-9999/title/orphan_file.pdf';
        Storage::disk('local')->put($orphanPath, 'stray data');

        // Dry-run does not move anything
        $this->artisan('storage:migrate-document-paths --dry-run')
            ->expectsOutputToContain('1 migrated')
            ->assertExitCode(0);
        Storage::disk('local')->assertExists($legacyPath);

        // Real migration relocates into dedicated folder + preserves original_file_name
        $this->artisan('storage:migrate-document-paths')
            ->expectsOutputToContain('1 migrated')
            ->assertExitCode(0);

        $doc->refresh();
        Storage::disk('local')->assertMissing($legacyPath);
        Storage::disk('local')->assertExists($doc->storage_path);
        $this->assertSame('old_title_scan.pdf', $doc->original_file_name);
        $this->assertStringStartsWith("applications/{$year}/{$application->intake_ref}/title/", $doc->storage_path);

        // Audit detects 1 orphan; --prune removes only the orphan and preserves migrated doc
        $this->artisan('storage:audit-orphans')
            ->expectsOutputToContain('1 orphaned')
            ->assertExitCode(0);

        $this->artisan('storage:audit-orphans --prune')
            ->expectsOutputToContain('Pruned 1 orphaned file(s)')
            ->assertExitCode(0);

        Storage::disk('local')->assertMissing($orphanPath);
        Storage::disk('local')->assertExists($doc->storage_path);
    }
}
