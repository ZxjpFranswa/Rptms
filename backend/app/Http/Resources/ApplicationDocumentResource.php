<?php

namespace App\Http\Resources;

use App\Services\StoragePathResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $applicationId = $this->application_id;
        $hasFile = (bool) $this->storage_path;
        $uploader = $this->relationLoaded('uploader') ? $this->uploader : null;
        $verifier = $this->relationLoaded('verifier') ? $this->verifier : null;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'fileName' => $this->file_name,
            'originalFileName' => $this->original_file_name,
            'storageFolder' => StoragePathResolver::extractStorageFolder($this->storage_path),
            'fileSize' => $this->file_size,
            'mimeType' => $this->mime_type,
            'uploadedAt' => $this->uploaded_at?->toIso8601String(),
            'uploaderName' => $uploader?->full_name,
            'uploadStatus' => $this->upload_status instanceof \BackedEnum
                ? $this->upload_status->value
                : $this->upload_status,
            'verifiedAt' => $this->verified_at?->toIso8601String(),
            'verifierName' => $verifier?->full_name,
            'rejectionRemarks' => $this->rejection_remarks,
            'reviewRemarks' => $this->review_remarks,
            'documentRefNo' => $this->document_ref_no,
            'issuedDate' => $this->issued_date?->format('Y-m-d'),
            'isCertifiedTrueCopy' => (bool) $this->is_certified_true_copy,
            'version' => (int) ($this->version ?? 1),
            'sha256Hash' => $this->sha256_hash,
            'duplicateWarning' => $this->getAttribute('duplicate_warning'),
            'downloadUrl' => $hasFile
                ? url("/api/applications/{$applicationId}/documents/".rawurlencode($this->type))
                : null,
        ];
    }
}
