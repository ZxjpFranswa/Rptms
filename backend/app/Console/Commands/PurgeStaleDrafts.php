<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Services\DocumentStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeStaleDrafts extends Command
{
    protected $signature = 'storage:purge-stale-drafts
        {--days=60 : Minimum inactivity age in days before an unsubmitted Draft is purged}
        {--dry-run : Preview stale drafts and reclaimable storage without deleting anything}';

    protected $description = 'Purge abandoned unsubmitted Draft registrations and delete their stored files to reclaim storage';

    public function handle(DocumentStorageService $documents): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);

        $draftCount = 0;
        $fileCount = 0;
        $reclaimedBytes = 0;

        Application::query()
            ->where('status', ApplicationStatus::Draft->value)
            ->whereNull('submitted_at')
            ->whereNull('taxpayer_submitted_at')
            ->where('updated_at', '<=', $cutoff)
            ->chunkById(100, function ($drafts) use (
                $documents,
                $dryRun,
                &$draftCount,
                &$fileCount,
                &$reclaimedBytes,
            ): void {
                foreach ($drafts as $draft) {
                    $docBytes = (int) $draft->documents()->withTrashed()->sum('file_size');
                    $photoBytes = (int) $draft->landPhotos()->sum('file_size');
                    $docFiles = $draft->documents()->withTrashed()->whereNotNull('storage_path')->count();
                    $photoFiles = $draft->landPhotos()->whereNotNull('storage_path')->count();

                    $draftCount++;
                    $fileCount += ($docFiles + $photoFiles);
                    $reclaimedBytes += ($docBytes + $photoBytes);

                    if ($dryRun) {
                        continue;
                    }

                    $cleanup = DB::transaction(static function () use ($documents, $draft): array {
                        $plan = $documents->detachDraftFiles($draft);
                        $draft->delete();

                        return $plan;
                    });

                    $documents->deleteDetachedFiles($cleanup);
                }
            });

        $reclaimedMb = number_format($reclaimedBytes / (1024 * 1024), 2);

        if ($dryRun) {
            $this->info("[Dry Run] Found {$draftCount} stale draft(s) older than {$days} day(s) holding {$reclaimedMb} MB across {$fileCount} file(s).");
        } else {
            $this->info("Purged {$draftCount} stale draft(s) older than {$days} day(s) and reclaimed {$reclaimedMb} MB across {$fileCount} file(s).");
        }

        return self::SUCCESS;
    }
}
