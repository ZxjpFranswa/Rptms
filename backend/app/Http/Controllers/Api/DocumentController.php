<?php

namespace App\Http\Controllers\Api;

use App\Enums\DocumentUploadStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationDocumentResource;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Services\AuditService;
use App\Services\DocumentStorageService;
use App\Services\StoragePathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentStorageService $storage,
        private readonly AuditService $audit,
    ) {}

    public function store(Request $request, Application $application): JsonResponse
    {
        $this->authorize('update', $application);

        $data = $request->validate([
            'type' => ['required', 'string', 'max:100'],
            'file' => ['required', 'file'],
            'documentRefNo' => ['nullable', 'string', 'max:120'],
            'issuedDate' => ['nullable', 'date', 'before_or_equal:today'],
            'isCertifiedTrueCopy' => ['nullable', 'boolean'],
        ]);

        $isClerkUpload = $request->user()?->role === UserRole::AssessmentClerk;

        $document = $this->storage->store(
            $application,
            $data['type'],
            $data['file'],
            $request->user(),
            [
                'documentRefNo' => $data['documentRefNo'] ?? null,
                'issuedDate' => $data['issuedDate'] ?? null,
                'isCertifiedTrueCopy' => $data['isCertifiedTrueCopy'] ?? false,
            ],
            autoVerify: $isClerkUpload,
        );

        $this->audit->log(
            $request->user(),
            'Uploaded Document',
            $application->intake_ref,
            "{$data['type']} (v{$document->version}: {$document->file_name})",
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
            newValues: [
                'document_type' => $data['type'],
                'file_name' => $document->file_name,
                'original_file_name' => $document->original_file_name,
                'storage_folder' => StoragePathResolver::extractStorageFolder($document->storage_path),
                'version' => $document->version,
                'document_ref_no' => $document->document_ref_no,
                'issued_date' => $document->issued_date?->format('Y-m-d'),
                'is_certified_true_copy' => (bool) $document->is_certified_true_copy,
            ],
        );

        return response()->json(new ApplicationDocumentResource($document->load(['uploader', 'verifier'])), 201);
    }

    public function updateMeta(Request $request, Application $application, string $type): JsonResponse
    {
        $this->authorize('update', $application);

        $data = $request->validate([
            'documentRefNo' => ['nullable', 'string', 'max:120'],
            'issuedDate' => ['nullable', 'date', 'before_or_equal:today'],
            'isCertifiedTrueCopy' => ['sometimes', 'boolean'],
        ]);

        $existing = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->where('type', $type)
            ->where('is_current', true)
            ->first();

        $oldMeta = $existing ? [
            'document_ref_no' => $existing->document_ref_no,
            'issued_date' => $existing->issued_date?->format('Y-m-d'),
            'is_certified_true_copy' => (bool) $existing->is_certified_true_copy,
        ] : null;

        $document = $this->storage->updateMeta($application, $type, $data);

        $this->audit->log(
            $request->user(),
            'Updated Document Metadata',
            "{$application->intake_ref}: {$type}",
            implode(' | ', array_filter([
                $document->document_ref_no ? "Ref: {$document->document_ref_no}" : null,
                $document->issued_date ? "Issued: {$document->issued_date->format('Y-m-d')}" : null,
                $document->is_certified_true_copy ? 'Certified True Copy' : null,
            ])) ?: 'Cleared metadata',
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
            oldValues: $oldMeta,
            newValues: [
                'document_ref_no' => $document->document_ref_no,
                'issued_date' => $document->issued_date?->format('Y-m-d'),
                'is_certified_true_copy' => (bool) $document->is_certified_true_copy,
            ],
        );

        return response()->json(new ApplicationDocumentResource($document->load(['uploader', 'verifier'])));
    }

    public function show(Request $request, Application $application, string $type): StreamedResponse|JsonResponse
    {
        $this->authorize('view', $application);

        $document = ApplicationDocument::query()
            ->where('application_id', $application->id)
            ->where('type', $type)
            ->where('is_current', true)
            ->firstOrFail();

        if (! $document->storage_path || ! Storage::disk('local')->exists($document->storage_path)) {
            return response()->json(['message' => 'File not found.'], 404);
        }

        $safeName = StoragePathResolver::sanitizeDownloadName($document->file_name, 'document');

        return Storage::disk('local')->response(
            $document->storage_path,
            $safeName,
            [
                'Content-Type' => $document->mime_type ?? 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function destroy(Request $request, Application $application, string $type): JsonResponse
    {
        $this->authorize('update', $application);

        $document = $this->storage->remove($application, $type);

        $this->audit->log(
            $request->user(),
            'Removed Document',
            "{$application->intake_ref}: {$type}",
            'Pending',
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
        );

        return response()->json(new ApplicationDocumentResource($document->load(['uploader', 'verifier'])));
    }

    public function update(Request $request, Application $application, string $type): JsonResponse
    {
        $this->authorize('verifyDocument', $application);

        $data = $request->validate([
            'uploadStatus' => ['required', 'in:Verified,Rejected'],
            'rejectionRemarks' => ['nullable', 'required_if:uploadStatus,Rejected', 'string', 'min:3', 'max:1000'],
            'reviewRemarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $status = DocumentUploadStatus::from($data['uploadStatus']);
        $document = $this->storage->updateStatus(
            $application,
            $type,
            $status,
            $request->user(),
            $data['rejectionRemarks'] ?? null,
            $data['reviewRemarks'] ?? null,
        );

        $actionLabel = $status === DocumentUploadStatus::Verified ? 'Verified Document' : 'Rejected Document';
        $note = $status === DocumentUploadStatus::Rejected
            ? $document->rejection_remarks
            : $document->review_remarks;

        $this->audit->log(
            $request->user(),
            $actionLabel,
            $application->intake_ref,
            "{$type}: {$status->value}".($note ? " — {$note}" : ''),
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
            newValues: [
                'document_type' => $type,
                'upload_status' => $status->value,
                'rejection_remarks' => $document->rejection_remarks,
                'review_remarks' => $document->review_remarks,
            ],
        );

        return response()->json(new ApplicationDocumentResource($document->load(['uploader', 'verifier'])));
    }

    public function verifyAll(Request $request, Application $application): JsonResponse
    {
        $this->authorize('verifyDocument', $application);

        $data = $request->validate([
            'reviewRemarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $verifiedTypes = $this->storage->verifyAllUploaded(
            $application,
            $request->user(),
            $data['reviewRemarks'] ?? null,
        );

        if (count($verifiedTypes) > 0) {
            $this->audit->log(
                $request->user(),
                'Verified Uploaded Documents',
                $application->intake_ref,
                'Verified '.count($verifiedTypes).' document(s): '.implode(', ', $verifiedTypes),
                entityType: 'Application',
                entityId: $application->id,
                entityRef: $application->intake_ref,
                newValues: ['verified_types' => $verifiedTypes],
            );
        }

        $docs = $application->currentDocuments()->with(['uploader', 'verifier'])->get();

        return response()->json([
            'verifiedCount' => count($verifiedTypes),
            'verifiedTypes' => $verifiedTypes,
            'documents' => ApplicationDocumentResource::collection($docs),
        ]);
    }
}
