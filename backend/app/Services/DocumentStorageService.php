<?php

namespace App\Services;

use App\Constants\DocumentTypes;
use App\Enums\ApplicationStatus;
use App\Enums\DocumentUploadStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class DocumentStorageService
{
    public function __construct(
        private readonly StoragePathResolver $paths,
    ) {}

    public function store(
        Application $application,
        string $type,
        UploadedFile $file,
        ?User $uploader = null,
        array $meta = [],
    ): ApplicationDocument {
        if (! in_array($type, DocumentTypes::ALL, true)) {
            throw ValidationException::withMessages(['type' => 'Invalid document type.']);
        }

        $this->validateFile($file);

        $existingCurrent = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->where('type', $type)
            ->where('is_current', true)
            ->first();

        $targetVersion = $existingCurrent
            ? ($existingCurrent->storage_path
                ? ((int) $existingCurrent->version) + 1
                : max(1, (int) $existingCurrent->version))
            : 1;

        $hash = $file->getRealPath() && is_file($file->getRealPath())
            ? hash_file('sha256', $file->getRealPath())
            : null;

        $stored = $this->paths->storeApplicationDocument($application, $type, $file, $targetVersion);
        $path = $stored['storage_path'];

        try {
            return DB::transaction(function () use ($application, $type, $stored, $path, $hash, $uploader, $meta, $targetVersion) {
                $existing = ApplicationDocument::query()
                    ->where('application_id', $application->id)
                    ->where('type', $type)
                    ->where('is_current', true)
                    ->lockForUpdate()
                    ->first();

                $version = $targetVersion;

                if ($existing && $existing->storage_path) {
                    // Archive superseded version instead of permanently deleting evidentiary files
                    $version = max($targetVersion, ((int) $existing->version) + 1);
                    $existing->is_current = false;
                    $existing->save();
                    $document = new ApplicationDocument([
                        'application_id' => $application->id,
                        'type' => $type,
                    ]);
                } elseif ($existing) {
                    $version = max(1, (int) $existing->version);
                    $document = $existing;
                } else {
                    $document = new ApplicationDocument([
                        'application_id' => $application->id,
                        'type' => $type,
                    ]);
                }

                $document->fill([
                    'upload_status' => DocumentUploadStatus::Uploaded,
                    'file_name' => $stored['file_name'],
                    'original_file_name' => $stored['original_file_name'],
                    'file_size' => $stored['file_size'],
                    'mime_type' => $stored['mime_type'],
                    'storage_path' => $path,
                    'uploaded_at' => now(),
                    'uploaded_by' => $uploader?->id,
                    'verified_by' => null,
                    'verified_at' => null,
                    'rejection_remarks' => null,
                    'review_remarks' => null,
                    'document_ref_no' => $meta['documentRefNo'] ?? $document->document_ref_no,
                    'issued_date' => $meta['issuedDate'] ?? $document->issued_date,
                    'is_certified_true_copy' => array_key_exists('isCertifiedTrueCopy', $meta)
                        ? filter_var($meta['isCertifiedTrueCopy'], FILTER_VALIDATE_BOOLEAN)
                        : (bool) $document->is_certified_true_copy,
                    'sha256_hash' => $hash,
                    'version' => $version,
                    'is_current' => true,
                ]);
                $document->save();

                $fresh = $document->fresh(['uploader', 'verifier']);

                if ($hash) {
                    $sibling = $this->findSiblingByHash($application, $type, $hash);
                    if ($sibling) {
                        $fresh->setAttribute(
                            'duplicate_warning',
                            "This file is byte-identical (same SHA-256) to your uploaded \"{$sibling->type}\" document. Verify you attached the right file.",
                        );
                    }
                }

                return $fresh;
            });
        } catch (Throwable $e) {
            if ($path !== '' && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Persist reference number, issued date, and Certified True Copy flag without requiring file re-upload.
     */
    public function updateMeta(Application $application, string $type, array $meta): ApplicationDocument
    {
        if (! in_array($application->status, [ApplicationStatus::Draft, ApplicationStatus::Returned], true)) {
            throw ValidationException::withMessages([
                'status' => 'Document metadata can only be updated while an application is Draft or Returned.',
            ]);
        }

        if (! in_array($type, DocumentTypes::ALL, true)) {
            throw ValidationException::withMessages(['type' => 'Invalid document type.']);
        }

        $document = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->where('type', $type)
            ->where('is_current', true)
            ->first();

        if (! $document) {
            $document = ApplicationDocument::create([
                'application_id' => $application->id,
                'type' => $type,
                'upload_status' => DocumentUploadStatus::Pending,
                'version' => 1,
                'is_current' => true,
            ]);
        }

        if ($document->upload_status === DocumentUploadStatus::Verified) {
            throw ValidationException::withMessages([
                'document' => 'Verified document metadata cannot be altered.',
            ]);
        }

        if (array_key_exists('documentRefNo', $meta)) {
            $ref = trim((string) ($meta['documentRefNo'] ?? ''));
            $document->document_ref_no = $ref === '' ? null : $ref;
        }
        if (array_key_exists('issuedDate', $meta)) {
            $issued = trim((string) ($meta['issuedDate'] ?? ''));
            $document->issued_date = $issued === '' ? null : $issued;
        }
        if (array_key_exists('isCertifiedTrueCopy', $meta)) {
            $document->is_certified_true_copy = filter_var($meta['isCertifiedTrueCopy'], FILTER_VALIDATE_BOOLEAN);
        }

        $document->save();

        return $document->fresh(['uploader', 'verifier']);
    }

    public function remove(Application $application, string $type): ApplicationDocument
    {
        if (! in_array($application->status, [ApplicationStatus::Draft, ApplicationStatus::Returned], true)) {
            throw ValidationException::withMessages([
                'status' => 'Documents can only be removed while an application is Draft or Returned.',
            ]);
        }

        return DB::transaction(function () use ($application, $type) {
            $document = ApplicationDocument::query()
                ->where('application_id', $application->id)
                ->where('type', $type)
                ->where('is_current', true)
                ->firstOrFail();

            if ($document->upload_status === DocumentUploadStatus::Verified) {
                throw ValidationException::withMessages([
                    'document' => 'Verified documents cannot be removed.',
                ]);
            }

            // Preserve previously rejected files as archived versions; clean up unreviewed draft files
            if ($document->upload_status === DocumentUploadStatus::Rejected && $document->storage_path) {
                $nextVersion = ((int) $document->version) + 1;
                $document->is_current = false;
                $document->save();

                return ApplicationDocument::create([
                    'application_id' => $application->id,
                    'type' => $type,
                    'upload_status' => DocumentUploadStatus::Pending,
                    'version' => $nextVersion,
                    'is_current' => true,
                ]);
            }

            if ($document->storage_path && Storage::disk('local')->exists($document->storage_path)) {
                Storage::disk('local')->delete($document->storage_path);
            }

            $document->fill([
                'upload_status' => DocumentUploadStatus::Pending,
                'file_name' => null,
                'original_file_name' => null,
                'file_size' => null,
                'mime_type' => null,
                'storage_path' => null,
                'uploaded_at' => null,
                'uploaded_by' => null,
                'verified_by' => null,
                'verified_at' => null,
                'rejection_remarks' => null,
                'review_remarks' => null,
                'document_ref_no' => null,
                'issued_date' => null,
                'is_certified_true_copy' => false,
                'sha256_hash' => null,
            ]);
            $document->save();

            return $document->fresh(['uploader', 'verifier']);
        });
    }

    /**
     * Collect all stored file paths belonging to an unsubmitted Draft and clear DB
     * references inside the active transaction. Call deleteDetachedFiles() once the
     * transaction completes to physically remove files from disk.
     *
     * @return array{paths: array<int, string>, directories: array<int, string>}
     */
    public function detachDraftFiles(Application $application): array
    {
        $docPaths = $application->documents()
            ->withTrashed()
            ->whereNotNull('storage_path')
            ->pluck('storage_path')
            ->all();

        $photoPaths = $application->landPhotos()
            ->whereNotNull('storage_path')
            ->pluck('storage_path')
            ->all();

        $pathsToDelete = array_values(array_unique(array_filter(array_merge($docPaths, $photoPaths))));

        $application->documents()->withTrashed()->update([
            'upload_status' => DocumentUploadStatus::Pending->value,
            'file_name' => null,
            'original_file_name' => null,
            'file_size' => null,
            'mime_type' => null,
            'storage_path' => null,
            'sha256_hash' => null,
        ]);

        $application->landPhotos()->delete();

        return [
            'paths' => $pathsToDelete,
            'directories' => array_values(array_unique([
                $this->paths->applicationRootFolder($application),
                "applications/{$application->id}",
            ])),
        ];
    }

    /**
     * Physically delete files and empty folders previously detached from a discarded Draft.
     *
     * @param  array{paths: array<int, string>, directories: array<int, string>}  $cleanup
     */
    public function deleteDetachedFiles(array $cleanup): void
    {
        $disk = Storage::disk('local');

        foreach ($cleanup['paths'] ?? [] as $filePath) {
            if ($filePath !== '' && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }
        }

        foreach ($cleanup['directories'] ?? [] as $dir) {
            if ($dir !== '' && $disk->directoryExists($dir)) {
                $disk->deleteDirectory($dir);
            }
        }
    }

    public function updateStatus(
        Application $application,
        string $type,
        DocumentUploadStatus $status,
        ?User $verifier = null,
        ?string $rejectionRemarks = null,
        ?string $reviewRemarks = null,
    ): ApplicationDocument {
        if (! in_array($application->status, [ApplicationStatus::UnderReview, ApplicationStatus::PendingIntake], true)) {
            throw ValidationException::withMessages([
                'status' => 'Documents can only be verified or flagged while the application is Under Review or Pending Clerk Intake.',
            ]);
        }

        $document = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->where('type', $type)
            ->where('is_current', true)
            ->firstOrFail();

        if ($document->upload_status === DocumentUploadStatus::Pending || ! $document->file_name) {
            throw ValidationException::withMessages([
                'document' => "Cannot mark {$type} as {$status->value} because no file has been uploaded.",
            ]);
        }

        if ($status === DocumentUploadStatus::Rejected && trim((string) $rejectionRemarks) === '') {
            throw ValidationException::withMessages([
                'rejectionRemarks' => 'A rejection reason is required when rejecting a document.',
            ]);
        }

        $document->upload_status = $status;
        $document->verified_by = $verifier?->id;
        $document->verified_at = now();
        $document->rejection_remarks = $status === DocumentUploadStatus::Rejected
            ? trim((string) $rejectionRemarks)
            : null;
        $trimmedReview = trim((string) $reviewRemarks);
        $document->review_remarks = $status === DocumentUploadStatus::Verified && $trimmedReview !== ''
            ? $trimmedReview
            : null;
        $document->save();

        $this->refreshApplicationVerificationStatus($application);

        return $document->fresh(['uploader', 'verifier']);
    }

    public function ensureSlots(Application $application): void
    {
        $application->loadMissing('propertyDetail');

        $slots = DocumentTypes::applicableFor(
            $application->propertyDetail?->title_type,
            (bool) $application->tax_exempt,
            (bool) ($application->is_owner_declarant ?? true),
            (int) ($application->checklist_version ?? 2),
            $application->propertyDetail?->property_kind ?? 'Land',
        );

        foreach ($slots as $type) {
            $exists = ApplicationDocument::query()
                ->where('application_id', $application->id)
                ->where('type', $type)
                ->where('is_current', true)
                ->exists();

            if (! $exists) {
                ApplicationDocument::create([
                    'application_id' => $application->id,
                    'type' => $type,
                    'upload_status' => DocumentUploadStatus::Pending,
                    'version' => 1,
                    'is_current' => true,
                ]);
            }
        }
    }

    public function requiredTypesFor(Application $application): array
    {
        $application->loadMissing('propertyDetail');

        return DocumentTypes::requiredFor(
            $application->propertyDetail?->title_type,
            (bool) $application->tax_exempt,
            (bool) ($application->is_owner_declarant ?? true),
            (int) ($application->checklist_version ?? 1),
            $application->propertyDetail?->property_kind ?? 'Land',
        );
    }

    public function situationalTypesFor(Application $application): array
    {
        $application->loadMissing('propertyDetail');

        return DocumentTypes::situationalFor(
            $application->propertyDetail?->title_type,
            (bool) $application->tax_exempt,
            (bool) ($application->is_owner_declarant ?? true),
            (int) ($application->checklist_version ?? 1),
            $application->propertyDetail?->property_kind ?? 'Land',
        );
    }

    /**
     * Required documents that are not uploaded (Pending or Rejected).
     */
    public function missingRequired(Application $application): array
    {
        $required = $this->requiredTypesFor($application);
        $current = $application->currentDocuments()->get()->keyBy('type');

        $missing = [];
        foreach ($required as $type) {
            $doc = $current->get($type);
            if (! $doc || in_array($doc->upload_status, [DocumentUploadStatus::Pending, DocumentUploadStatus::Rejected], true)) {
                $missing[] = $type;
            }
        }

        return $missing;
    }

    /**
     * Required documents not yet marked Verified by the Assessor.
     */
    public function unverifiedRequired(Application $application): array
    {
        $required = $this->requiredTypesFor($application);
        $current = $application->currentDocuments()->get()->keyBy('type');

        $unverified = [];
        foreach ($required as $type) {
            $doc = $current->get($type);
            if (! $doc || $doc->upload_status !== DocumentUploadStatus::Verified) {
                $unverified[] = $type;
            }
        }

        return $unverified;
    }

    /**
     * Any current documents currently marked Rejected.
     */
    public function rejectedDocuments(Application $application): array
    {
        return $application->currentDocuments()
            ->where('upload_status', DocumentUploadStatus::Rejected->value)
            ->pluck('type')
            ->all();
    }

    public function refreshApplicationVerificationStatus(Application $application): void
    {
        $rejected = $this->rejectedDocuments($application);
        if (count($rejected) > 0) {
            $application->verification_status = 'Deficient';
            $application->save();

            return;
        }

        $unverified = $this->unverifiedRequired($application);
        if (count($unverified) === 0) {
            $application->verification_status = 'Verified';
            $application->save();

            return;
        }

        $anyVerified = $application->currentDocuments()
            ->where('upload_status', DocumentUploadStatus::Verified->value)
            ->exists();

        $application->verification_status = $anyVerified ? 'In Progress' : 'Unverified';
        $application->save();
    }

    private const EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    public function findSiblingByHash(Application $application, string $type, ?string $hash): ?ApplicationDocument
    {
        if (! $hash || strtolower($hash) === self::EMPTY_SHA256) {
            return null;
        }

        return ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->where('is_current', true)
            ->where('type', '!=', $type)
            ->where('sha256_hash', $hash)
            ->whereNotNull('storage_path')
            ->first();
    }

    private function validateFile(UploadedFile $file): void
    {
        if ($file->getSize() > DocumentTypes::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'File must be 10MB or smaller.']);
        }

        $mime = $file->getMimeType();
        if (! in_array($mime, DocumentTypes::MIME_TYPES, true)) {
            throw ValidationException::withMessages(['file' => 'Only PDF, JPG, PNG, and WEBP files are allowed.']);
        }
    }
}
