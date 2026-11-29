<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Services\StoragePathResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxpayerAccountRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->relationLoaded('user') ? $this->user : null;
        $linked = $this->relationLoaded('linkedTaxpayer') ? $this->linkedTaxpayer : null;
        $reviewer = $this->relationLoaded('reviewer') ? $this->reviewer : null;
        $suspender = $this->relationLoaded('suspender') ? $this->suspender : null;

        $authUser = $request->user();
        $isTaxpayerViewer = ! $authUser || $authUser->role === UserRole::Taxpayer;

        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'username' => $user?->username,
            'email' => $user?->email,
            'userStatus' => $user?->status instanceof \BackedEnum ? $user->status->value : ($user?->status ?? null),
            'ownerType' => $this->owner_type ?? 'Individual',
            'corporateName' => $this->corporate_name,
            'lastName' => $this->last_name,
            'firstName' => $this->first_name,
            'middleName' => $this->middle_name,
            'suffix' => $this->suffix,
            'displayName' => $this->display_name,
            'tin' => $this->tin,
            'contact' => $this->contact,
            'address' => $this->address,
            'claimedReference' => $this->claimed_reference,
            'idDocumentType' => $this->id_document_type,
            'idFileName' => $this->id_file_name,
            'idOriginalFileName' => $this->id_original_file_name,
            'idStorageFolder' => StoragePathResolver::extractStorageFolder($this->id_storage_path),
            'idFileSize' => (int) $this->id_file_size,
            'idMimeType' => $this->id_mime_type,
            'idVersion' => (int) ($this->id_version ?? 1),
            'idArchivedVersionsCount' => is_array($this->id_archived_versions) ? count($this->id_archived_versions) : 0,
            'idSha256Hash' => $this->id_sha256_hash,
            'idDownloadUrl' => $this->id_storage_path
                ? ($isTaxpayerViewer
                    ? url('/api/taxpayer-registration/me/id-document')
                    : url("/api/taxpayer-verifications/{$this->id}/id-document"))
                : null,
            'privacyConsentAt' => $this->privacy_consent_at?->toIso8601String(),
            'status' => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'linkedTaxpayerId' => $this->linked_taxpayer_id,
            'linkedTaxpayer' => $linked ? [
                'id' => $linked->id,
                'ownerType' => $linked->owner_type ?? 'Individual',
                'displayName' => $linked->display_name,
                'tin' => $linked->tin,
                'contact' => $linked->contact,
                'address' => $linked->address,
            ] : null,
            'reviewedByName' => $reviewer?->full_name,
            'reviewedAt' => $this->reviewed_at?->toIso8601String(),
            'reviewRemarks' => $this->review_remarks,
            'suspendedByName' => $suspender?->full_name,
            'suspendedAt' => $this->suspended_at?->toIso8601String(),
            'suspensionReason' => $this->suspension_reason,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
