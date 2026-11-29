<?php

namespace App\Console\Commands;

use App\Constants\DocumentTypes;
use App\Models\ApplicationDocument;
use App\Models\ApplicationLandPhoto;
use App\Models\TaxpayerAccountRequest;
use App\Services\StoragePathResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MigrateDocumentStoragePaths extends Command
{
    protected $signature = 'storage:migrate-document-paths {--dry-run : Preview legacy file moves without modifying disk or database}';

    protected $description = 'Relocate legacy flat-UUID registration documents, land photos, and verification IDs into dedicated folders with standardized filenames';

    public function handle(StoragePathResolver $paths): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $disk = Storage::disk('local');

        $stats = [
            'migrated' => 0,
            'skipped_modern' => 0,
            'skipped_missing' => 0,
            'errors' => 0,
        ];

        $this->info($dryRun
            ? 'Running DRY RUN for legacy document storage migration...'
            : 'Migrating legacy flat-UUID storage paths into structured folders...');

        $legacyDirsToCheck = [];

        // 1. Supporting registration documents (including archived versions)
        ApplicationDocument::query()
            ->withTrashed()
            ->with('application')
            ->whereNotNull('storage_path')
            ->orderBy('created_at')
            ->chunkById(100, function ($docs) use ($paths, $disk, $dryRun, &$stats, &$legacyDirsToCheck) {
                foreach ($docs as $doc) {
                    $oldPath = (string) $doc->storage_path;
                    if (! $paths->isLegacyPath($oldPath)) {
                        $stats['skipped_modern']++;

                        continue;
                    }

                    if (! $doc->application || ! $disk->exists($oldPath)) {
                        $stats['skipped_missing']++;
                        $this->warn("Skipping missing document file [{$doc->id}]: {$oldPath}");

                        continue;
                    }

                    $ext = DocumentTypes::extensionForMime($doc->mime_type, $doc->file_name ?: $oldPath);
                    $dateStamp = ($doc->uploaded_at ?? $doc->created_at)?->format('Ymd') ?? now()->format('Ymd');
                    $version = max(1, (int) ($doc->version ?? 1));

                    $folder = $paths->applicationDocumentFolder($doc->application, $doc->type);
                    $newName = $paths->buildApplicationDocumentName($doc->application, $doc->type, $version, $ext, $dateStamp);
                    $newPath = "{$folder}/{$newName}";

                    if ($dryRun) {
                        $this->line("  [DOC] {$oldPath} -> {$newPath}");
                        $stats['migrated']++;

                        continue;
                    }

                    try {
                        $disk->makeDirectory($folder);
                        if (! $disk->move($oldPath, $newPath)) {
                            throw new \RuntimeException("Unable to move {$oldPath} to {$newPath}");
                        }

                        try {
                            if (! $doc->original_file_name) {
                                $doc->original_file_name = $paths->sanitizeOriginalName($doc->file_name);
                            }
                            $doc->file_name = $newName;
                            $doc->storage_path = $newPath;
                            $doc->save();
                        } catch (Throwable $dbErr) {
                            if ($disk->exists($newPath)) {
                                $disk->move($newPath, $oldPath);
                            }
                            throw $dbErr;
                        }

                        $legacyDirsToCheck[] = "applications/{$doc->application_id}";
                        $stats['migrated']++;
                    } catch (Throwable $e) {
                        $stats['errors']++;
                        $this->error("Failed migrating document [{$doc->id}]: {$e->getMessage()}");
                    }
                }
            });

        // 2. Land / Site Photos
        $photoSequences = [];
        ApplicationLandPhoto::query()
            ->with('application')
            ->whereNotNull('storage_path')
            ->orderBy('created_at')
            ->chunkById(100, function ($photos) use ($paths, $disk, $dryRun, &$stats, &$photoSequences, &$legacyDirsToCheck) {
                foreach ($photos as $photo) {
                    $oldPath = (string) $photo->storage_path;
                    if (! $paths->isLegacyPath($oldPath)) {
                        $stats['skipped_modern']++;

                        continue;
                    }

                    if (! $photo->application || ! $disk->exists($oldPath)) {
                        $stats['skipped_missing']++;
                        $this->warn("Skipping missing land photo [{$photo->id}]: {$oldPath}");

                        continue;
                    }

                    $appId = (string) $photo->application_id;
                    $photoSequences[$appId] = ($photoSequences[$appId] ?? 0) + 1;

                    $ext = DocumentTypes::extensionForMime($photo->mime_type, $photo->file_name ?: $oldPath);
                    $dateStamp = $photo->created_at?->format('Ymd') ?? now()->format('Ymd');
                    $folder = $paths->landPhotoFolder($photo->application, $photo->category);
                    $newName = $paths->buildLandPhotoName(
                        $photo->application,
                        $photo->category,
                        $photoSequences[$appId],
                        $ext,
                        $dateStamp,
                    );
                    $newPath = "{$folder}/{$newName}";

                    if ($dryRun) {
                        $this->line("  [PHOTO] {$oldPath} -> {$newPath}");
                        $stats['migrated']++;

                        continue;
                    }

                    try {
                        $disk->makeDirectory($folder);
                        if (! $disk->move($oldPath, $newPath)) {
                            throw new \RuntimeException("Unable to move {$oldPath} to {$newPath}");
                        }

                        try {
                            if (! $photo->original_file_name) {
                                $photo->original_file_name = $paths->sanitizeOriginalName($photo->file_name);
                            }
                            $photo->file_name = $newName;
                            $photo->storage_path = $newPath;
                            $photo->save();
                        } catch (Throwable $dbErr) {
                            if ($disk->exists($newPath)) {
                                $disk->move($newPath, $oldPath);
                            }
                            throw $dbErr;
                        }

                        $legacyDirsToCheck[] = "applications/{$appId}/land-photos";
                        $legacyDirsToCheck[] = "applications/{$appId}";
                        $stats['migrated']++;
                    } catch (Throwable $e) {
                        $stats['errors']++;
                        $this->error("Failed migrating land photo [{$photo->id}]: {$e->getMessage()}");
                    }
                }
            });

        // 3. Taxpayer Verification Government IDs
        TaxpayerAccountRequest::query()
            ->with('user')
            ->whereNotNull('id_storage_path')
            ->orderBy('created_at')
            ->chunkById(100, function ($requests) use ($paths, $disk, $dryRun, &$stats, &$legacyDirsToCheck) {
                foreach ($requests as $req) {
                    $oldPath = (string) $req->id_storage_path;
                    if (! $paths->isLegacyPath($oldPath)) {
                        $stats['skipped_modern']++;

                        continue;
                    }

                    if (! $disk->exists($oldPath)) {
                        $stats['skipped_missing']++;
                        $this->warn("Skipping missing verification ID [{$req->id}]: {$oldPath}");

                        continue;
                    }

                    $username = (string) ($req->user?->username ?: 'taxpayer');
                    $year = $req->created_at?->format('Y') ?? now()->format('Y');
                    $dateStamp = $req->updated_at?->format('Ymd') ?? $req->created_at?->format('Ymd') ?? now()->format('Ymd');
                    $version = max(1, (int) ($req->id_version ?? 1));
                    $ext = DocumentTypes::extensionForMime($req->id_mime_type, $req->id_file_name ?: $oldPath);

                    $folder = $paths->verificationIdFolder($username, $req->id, $year);
                    $newName = $paths->buildVerificationIdName($username, $req->id_document_type, $version, $ext, $dateStamp);
                    $newPath = "{$folder}/{$newName}";

                    if ($dryRun) {
                        $this->line("  [GOV-ID] {$oldPath} -> {$newPath}");
                        $stats['migrated']++;

                        continue;
                    }

                    try {
                        $disk->makeDirectory($folder);
                        if (! $disk->move($oldPath, $newPath)) {
                            throw new \RuntimeException("Unable to move {$oldPath} to {$newPath}");
                        }

                        try {
                            if (! $req->id_original_file_name) {
                                $req->id_original_file_name = $paths->sanitizeOriginalName($req->id_file_name);
                            }
                            $req->id_file_name = $newName;
                            $req->id_storage_path = $newPath;
                            $req->save();
                        } catch (Throwable $dbErr) {
                            if ($disk->exists($newPath)) {
                                $disk->move($newPath, $oldPath);
                            }
                            throw $dbErr;
                        }

                        $legacyDirsToCheck[] = "taxpayer-verifications/{$req->id}";
                        $stats['migrated']++;
                    } catch (Throwable $e) {
                        $stats['errors']++;
                        $this->error("Failed migrating verification ID [{$req->id}]: {$e->getMessage()}");
                    }
                }
            });

        // Clean up emptied legacy directories after real migration
        if (! $dryRun) {
            foreach (array_unique($legacyDirsToCheck) as $dir) {
                if ($disk->directoryExists($dir) && count($disk->allFiles($dir)) === 0) {
                    $disk->deleteDirectory($dir);
                }
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'Done (%s): %d migrated, %d already structured, %d missing on disk, %d errors.',
            $dryRun ? 'dry-run' : 'applied',
            $stats['migrated'],
            $stats['skipped_modern'],
            $stats['skipped_missing'],
            $stats['errors'],
        ));

        return $stats['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
