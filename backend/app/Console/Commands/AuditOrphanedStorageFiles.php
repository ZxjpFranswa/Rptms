<?php

namespace App\Console\Commands;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationLandPhoto;
use App\Models\TaxpayerAccountRequest;
use App\Services\StoragePathResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class AuditOrphanedStorageFiles extends Command
{
    protected $signature = 'storage:audit-orphans {--prune : Permanently delete orphaned files and emptied directories on the local disk}';

    protected $description = 'Audit private storage for unreferenced files under applications/ and taxpayer-verifications/ and optionally prune them';

    public function handle(StoragePathResolver $paths): int
    {
        $prune = (bool) $this->option('prune');
        $disk = Storage::disk('local');

        $normalize = static fn (string $path): string => trim(str_replace('\\', '/', $path), '/');

        // 1. Collect all database-referenced storage paths (active + archived versions)
        $referenced = [];

        foreach (ApplicationDocument::withTrashed()->whereNotNull('storage_path')->pluck('storage_path') as $path) {
            $referenced[$normalize((string) $path)] = true;
        }

        foreach (ApplicationLandPhoto::whereNotNull('storage_path')->pluck('storage_path') as $path) {
            $referenced[$normalize((string) $path)] = true;
        }

        foreach (TaxpayerAccountRequest::whereNotNull('id_storage_path')->pluck('id_storage_path') as $path) {
            $referenced[$normalize((string) $path)] = true;
        }

        foreach (TaxpayerAccountRequest::whereNotNull('id_archived_versions')->pluck('id_archived_versions') as $versions) {
            if (! is_array($versions)) {
                continue;
            }
            foreach ($versions as $entry) {
                $archivedPath = is_array($entry) ? ($entry['storagePath'] ?? $entry['storage_path'] ?? null) : null;
                if (is_string($archivedPath) && trim($archivedPath) !== '') {
                    $referenced[$normalize($archivedPath)] = true;
                }
            }
        }

        // System-archived official notices under applications/{YYYY}/{INTAKE_REF}/generated-notices/
        foreach (Application::query()->get(['id', 'intake_ref', 'created_at']) as $app) {
            $noticeDir = $paths->applicationRootFolder($app).'/generated-notices';
            if ($disk->directoryExists($noticeDir)) {
                foreach ($disk->files($noticeDir) as $noticeFile) {
                    $referenced[$normalize((string) $noticeFile)] = true;
                }
            }
        }

        // 2. Scan managed storage roots on disk
        $roots = ['applications', 'taxpayer-verifications'];
        $diskFiles = [];
        foreach ($roots as $root) {
            if ($disk->directoryExists($root)) {
                foreach ($disk->allFiles($root) as $file) {
                    $diskFiles[] = $normalize($file);
                }
            }
        }

        $orphans = array_values(array_filter(
            $diskFiles,
            static fn (string $file): bool => ! isset($referenced[$file]),
        ));

        $this->info(sprintf(
            'Scanned %d file(s) on disk · %d referenced in DB · %d orphaned.',
            count($diskFiles),
            count($referenced),
            count($orphans),
        ));

        if (count($orphans) === 0) {
            $this->info('No orphaned storage files found.');

            return self::SUCCESS;
        }

        $deleted = 0;
        foreach ($orphans as $orphan) {
            if ($prune) {
                if ($disk->delete($orphan)) {
                    $deleted++;
                    $this->line("  [PRUNED] {$orphan}");
                }
            } else {
                $this->line("  [ORPHAN] {$orphan}");
            }
        }

        if ($prune) {
            // Remove any directories left completely empty under managed roots
            foreach ($roots as $root) {
                if (! $disk->directoryExists($root)) {
                    continue;
                }
                $dirs = $disk->allDirectories($root);
                usort($dirs, static fn (string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/'));
                foreach ($dirs as $dir) {
                    if (count($disk->allFiles($dir)) === 0) {
                        $disk->deleteDirectory($dir);
                    }
                }
            }

            $this->info("Pruned {$deleted} orphaned file(s).");
        } else {
            $this->comment('Re-run with --prune to delete the orphaned file(s) listed above.');
        }

        return self::SUCCESS;
    }
}
