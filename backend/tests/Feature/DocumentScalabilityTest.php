<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Taxpayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentScalabilityTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $clerk;

    private Taxpayer $taxpayer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->clerk = User::factory()->create([
            'username' => 'clerk_scale_test',
            'full_name' => 'Maria Clerk',
            'role' => UserRole::AssessmentClerk,
            'status' => UserStatus::Active,
            'password' => Hash::make('demo'),
        ]);

        $this->taxpayer = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Reyes',
            'first_name' => 'Antonio',
            'address' => 'Bell (Poblacion), Magarao, Camarines Sur',
            'contact' => '09171234999',
            'email' => 'antonio@example.test',
        ]);
    }

    private function createClerkDraft(): string
    {
        Sanctum::actingAs($this->clerk);

        $res = $this->postJson('/api/applications', [
            'asDraft' => true,
            'taxpayerId' => $this->taxpayer->id,
            'propertyType' => 'Residential',
            'property' => [
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-SCALE-'.rand(1000, 9999),
                'propertyKind' => 'Land',
                'landClassification' => 'Residential',
                'totalArea' => 250,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Rizal St.',
                'barangay' => 'Bell (Poblacion)',
            ],
        ])->assertCreated();

        return (string) $res->json('id');
    }

    public function test_documents_use_configured_documents_disk_and_optional_nginx_accel_redirect_offload(): void
    {
        // 1. Swapping FILESYSTEM_DOCUMENTS_DISK to "s3" stores files on the s3 disk rather than local
        Storage::fake('s3');
        config(['filesystems.documents_disk' => 's3']);

        $s3AppId = $this->createClerkDraft();

        $this->post("/api/applications/{$s3AppId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->createWithContent('title.pdf', '%PDF-1.4 s3 disk payload'),
        ])->assertCreated();

        $s3Doc = ApplicationDocument::where('application_id', $s3AppId)
            ->where('type', 'Title')
            ->where('is_current', true)
            ->firstOrFail();

        Storage::disk('s3')->assertExists($s3Doc->storage_path);
        Storage::disk('local')->assertMissing($s3Doc->storage_path);

        // 2. Local disk with Nginx X-Accel-Redirect offload returns accel header and empty body
        config([
            'filesystems.documents_disk' => 'local',
            'filesystems.documents_accel_redirect_prefix' => '/internal-documents',
        ]);

        $localAppId = $this->createClerkDraft();

        $this->post("/api/applications/{$localAppId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->createWithContent('title_local.pdf', '%PDF-1.4 accel redirect test'),
        ])->assertCreated();

        $localDoc = ApplicationDocument::where('application_id', $localAppId)
            ->where('type', 'Title')
            ->where('is_current', true)
            ->firstOrFail();

        $res = $this->get("/api/applications/{$localAppId}/documents/Title")->assertOk();
        $res->assertHeader('X-Accel-Redirect', '/internal-documents/'.ltrim($localDoc->storage_path, '/'));
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('', $res->getContent());
    }

    public function test_per_application_storage_quota_blocks_oversized_cumulative_uploads(): void
    {
        config(['filesystems.max_application_storage_mb' => 1]);

        $appId = $this->createClerkDraft();
        $payload700Kb = '%PDF-1.4 '.str_repeat('A', 700 * 1024);

        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->createWithContent('title_large.pdf', $payload700Kb),
        ])->assertCreated();

        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Survey Plan',
            'file' => UploadedFile::fake()->createWithContent('survey_large.pdf', $payload700Kb),
        ], ['Accept' => 'application/json'])->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    public function test_land_photo_count_cap_blocks_excess_photos(): void
    {
        config(['filesystems.max_land_photos_per_application' => 2]);

        $appId = $this->createClerkDraft();
        $pngBytes = base64_decode(self::TINY_PNG_BASE64);

        for ($i = 1; $i <= 2; $i++) {
            $this->post("/api/applications/{$appId}/land-photos", [
                'title' => "Site Photo {$i}",
                'category' => 'Ground View',
                'file' => UploadedFile::fake()->createWithContent("site_{$i}.png", $pngBytes),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        $this->post("/api/applications/{$appId}/land-photos", [
            'title' => 'Site Photo 3',
            'category' => 'Ground View',
            'file' => UploadedFile::fake()->createWithContent('site_3.png', $pngBytes),
        ], ['Accept' => 'application/json'])->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    public function test_upload_rate_limiter_throttles_burst_document_uploads(): void
    {
        Cache::flush();
        config(['filesystems.upload_rate_limit_per_minute' => 2]);

        $appId = $this->createClerkDraft();

        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Title',
            'file' => UploadedFile::fake()->createWithContent('doc1.pdf', '%PDF-1.4 one'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Survey Plan',
            'file' => UploadedFile::fake()->createWithContent('doc2.pdf', '%PDF-1.4 two'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Tax Declaration',
            'file' => UploadedFile::fake()->createWithContent('doc3.pdf', '%PDF-1.4 three'),
        ], ['Accept' => 'application/json'])->assertStatus(429);
    }

    public function test_purge_stale_drafts_command_respects_dry_run_and_preserves_submitted_records(): void
    {
        $staleDraftId = $this->createClerkDraft();
        $freshDraftId = $this->createClerkDraft();
        $submittedAppId = $this->createClerkDraft();

        foreach ([$staleDraftId, $freshDraftId, $submittedAppId] as $id) {
            $this->post("/api/applications/{$id}/documents", [
                'type' => 'Title',
                'file' => UploadedFile::fake()->createWithContent("title_{$id}.pdf", '%PDF-1.4 content '.$id),
            ])->assertCreated();
        }

        $stalePath = ApplicationDocument::where('application_id', $staleDraftId)->where('type', 'Title')->value('storage_path');
        $freshPath = ApplicationDocument::where('application_id', $freshDraftId)->where('type', 'Title')->value('storage_path');
        $submittedPath = ApplicationDocument::where('application_id', $submittedAppId)->where('type', 'Title')->value('storage_path');

        // Age stale draft and submitted app to 90 days old; keep fresh draft recent
        Application::where('id', $staleDraftId)->update(['updated_at' => now()->subDays(90)]);
        Application::where('id', $submittedAppId)->update([
            'status' => ApplicationStatus::PendingAssessorReview->value,
            'taxpayer_submitted_at' => now()->subDays(90),
            'updated_at' => now()->subDays(90),
        ]);

        // Dry run reports 1 stale draft without deleting DB row or stored file
        $this->artisan('storage:purge-stale-drafts --days=60 --dry-run')
            ->expectsOutputToContain('Found 1 stale draft(s)')
            ->assertExitCode(0);

        $this->assertDatabaseHas('applications', ['id' => $staleDraftId, 'deleted_at' => null]);
        Storage::disk('local')->assertExists($stalePath);

        // Actual run purges only the stale draft and its file
        $this->artisan('storage:purge-stale-drafts --days=60')
            ->expectsOutputToContain('Purged 1 stale draft(s)')
            ->assertExitCode(0);

        $this->assertSoftDeleted('applications', ['id' => $staleDraftId]);
        Storage::disk('local')->assertMissing($stalePath);

        // Fresh draft and old submitted application remain completely intact
        $this->assertDatabaseHas('applications', ['id' => $freshDraftId, 'deleted_at' => null]);
        $this->assertDatabaseHas('applications', ['id' => $submittedAppId, 'deleted_at' => null]);
        Storage::disk('local')->assertExists($freshPath);
        Storage::disk('local')->assertExists($submittedPath);
    }
}
