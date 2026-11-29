<?php

namespace App\Services;

use App\Constants\DocumentTypes;
use App\Enums\TaxpayerVerificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Taxpayer;
use App\Models\TaxpayerAccountRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaxpayerVerificationService
{
    public const VALID_ID_TYPES = [
        'PhilSys National ID',
        "Driver's License",
        'Philippine Passport',
        'UMID / SSS / GSIS ID',
        'PRC ID',
        'Postal ID',
        "Voter's ID",
        'Senior Citizen ID',
        'BIR TIN ID',
        'Barangay / LGU Clearance ID',
    ];

    public function __construct(
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
        private readonly StoragePathResolver $paths,
    ) {}

    /**
     * Public self-registration creating a pending Taxpayer user and an identity verification request.
     *
     * @return array{user: User, request: TaxpayerAccountRequest}
     */
    public function register(array $data, UploadedFile $idFile): array
    {
        $this->assertValidIdFile($idFile);

        $ownerType = trim((string) ($data['ownerType'] ?? 'Individual')) ?: 'Individual';
        $corporateName = $ownerType === 'Individual' ? null : $this->nullIfBlank($data['corporateName'] ?? null);
        $lastName = trim((string) ($data['lastName'] ?? ''));
        $firstName = trim((string) ($data['firstName'] ?? ''));
        $middleName = $this->nullIfBlank($data['middleName'] ?? null);
        $suffix = $this->nullIfBlank($data['suffix'] ?? null);

        $fullName = $ownerType !== 'Individual' && $corporateName
            ? $corporateName
            : trim(preg_replace('/\s+/', ' ', "{$firstName} {$middleName} {$lastName} {$suffix}"));

        $username = trim((string) $data['username']);
        $idDocumentType = trim((string) $data['idDocumentType']);
        $requestId = (string) Str::uuid();

        $hash = $idFile->getRealPath() && is_file($idFile->getRealPath())
            ? hash_file('sha256', $idFile->getRealPath())
            : null;

        $stored = $this->paths->storeVerificationId($username, $requestId, $idDocumentType, $idFile, 1);
        $storedPath = $stored['storage_path'];

        try {
            return DB::transaction(function () use (
                $data,
                $ownerType,
                $corporateName,
                $lastName,
                $firstName,
                $middleName,
                $suffix,
                $fullName,
                $username,
                $idDocumentType,
                $requestId,
                $stored,
                $storedPath,
                $hash,
            ) {
                // Hardcode Taxpayer role, pending status, and null taxpayer_id server-side
                $user = User::create([
                    'username' => $username,
                    'email' => strtolower(trim((string) $data['email'])),
                    'password' => Hash::make((string) $data['password']),
                    'full_name' => $fullName,
                    'role' => UserRole::Taxpayer,
                    'status' => UserStatus::Pending,
                    'taxpayer_id' => null,
                ]);

                $accountRequest = new TaxpayerAccountRequest([
                    'user_id' => $user->id,
                    'owner_type' => $ownerType,
                    'corporate_name' => $corporateName,
                    'last_name' => $lastName,
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'suffix' => $suffix,
                    'tin' => $this->nullIfBlank($data['tin'] ?? null),
                    'contact' => trim((string) $data['contact']),
                    'address' => trim((string) $data['address']),
                    'claimed_reference' => $this->nullIfBlank($data['claimedReference'] ?? null),
                    'id_document_type' => $idDocumentType,
                    'id_file_name' => $stored['file_name'],
                    'id_original_file_name' => $stored['original_file_name'],
                    'id_file_size' => $stored['file_size'],
                    'id_mime_type' => $stored['mime_type'],
                    'id_storage_path' => $storedPath,
                    'id_sha256_hash' => $hash,
                    'id_version' => 1,
                    'id_archived_versions' => [],
                    'privacy_consent_at' => now(),
                    'status' => TaxpayerVerificationStatus::Pending,
                ]);
                $accountRequest->id = $requestId;
                $accountRequest->save();

                $this->notifications->notifyRole(
                    UserRole::AssessmentClerk,
                    "New Taxpayer Account Verification ({$user->username})",
                    "{$fullName} registered a Taxpayer Portal account and uploaded a {$accountRequest->id_document_type} for identity verification.",
                    'account_verification',
                    '/clerk/account-verifications',
                );

                $this->audit->log(
                    $user,
                    'Submitted Taxpayer Self-Registration',
                    '-',
                    "{$user->username} ({$fullName})",
                    entityType: 'TaxpayerAccountRequest',
                    entityId: $accountRequest->id,
                    entityRef: $user->username,
                    newValues: [
                        'owner_type' => $ownerType,
                        'id_document_type' => $accountRequest->id_document_type,
                        'id_file_name' => $accountRequest->id_file_name,
                        'claimed_reference' => $accountRequest->claimed_reference,
                    ],
                );

                return [
                    'user' => $user->fresh('accountRequest'),
                    'request' => $accountRequest->fresh($this->eagerRelations()),
                ];
            });
        } catch (Throwable $e) {
            if ($storedPath !== '' && Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $e;
        }
    }

    /**
     * Allows a pending Taxpayer to re-upload a clearer Government ID ONLY when status is Needs_Info.
     */
    public function resubmitId(User $user, UploadedFile $idFile, ?string $idDocumentType = null): TaxpayerAccountRequest
    {
        $this->assertValidIdFile($idFile);

        $accountRequest = $user->accountRequest()->first();
        if (! $accountRequest) {
            throw ValidationException::withMessages([
                'request' => 'No self-registration verification request exists for this account.',
            ]);
        }

        if ($accountRequest->status !== TaxpayerVerificationStatus::NeedsInfo) {
            throw ValidationException::withMessages([
                'status' => 'You can only upload a replacement ID when the Assessment Clerk has requested additional information.',
            ]);
        }

        $oldVersion = (int) ($accountRequest->id_version ?? 1);
        $nextVersion = $oldVersion + 1;
        $resolvedDocType = $idDocumentType ? trim($idDocumentType) : $accountRequest->id_document_type;
        $folderYear = $accountRequest->created_at?->format('Y') ?? now()->format('Y');

        $hash = $idFile->getRealPath() && is_file($idFile->getRealPath())
            ? hash_file('sha256', $idFile->getRealPath())
            : null;

        $stored = $this->paths->storeVerificationId(
            $user->username,
            $accountRequest->id,
            $resolvedDocType,
            $idFile,
            $nextVersion,
            $folderYear,
        );
        $storedPath = $stored['storage_path'];

        try {
            return DB::transaction(function () use (
                $user,
                $accountRequest,
                $resolvedDocType,
                $stored,
                $storedPath,
                $hash,
                $oldVersion,
                $nextVersion,
            ) {
                $archived = is_array($accountRequest->id_archived_versions)
                    ? $accountRequest->id_archived_versions
                    : [];

                if ($accountRequest->id_storage_path) {
                    $archived[] = [
                        'version' => $oldVersion,
                        'documentType' => $accountRequest->id_document_type,
                        'fileName' => $accountRequest->id_file_name,
                        'originalFileName' => $accountRequest->id_original_file_name,
                        'storagePath' => $accountRequest->id_storage_path,
                        'sha256Hash' => $accountRequest->id_sha256_hash,
                        'archivedAt' => now()->toIso8601String(),
                    ];
                }

                $accountRequest->fill([
                    'id_document_type' => $resolvedDocType,
                    'id_file_name' => $stored['file_name'],
                    'id_original_file_name' => $stored['original_file_name'],
                    'id_file_size' => $stored['file_size'],
                    'id_mime_type' => $stored['mime_type'],
                    'id_storage_path' => $storedPath,
                    'id_sha256_hash' => $hash,
                    'id_version' => $nextVersion,
                    'id_archived_versions' => $archived,
                    'status' => TaxpayerVerificationStatus::Pending,
                ]);
                $accountRequest->save();

                $this->notifications->notifyRole(
                    UserRole::AssessmentClerk,
                    "Replacement ID Uploaded ({$user->username})",
                    "{$user->full_name} uploaded replacement {$accountRequest->id_document_type} (v{$accountRequest->id_version}) for re-verification.",
                    'account_verification',
                    '/clerk/account-verifications',
                );

                $this->audit->log(
                    $user,
                    'Resubmitted Verification ID',
                    "v{$oldVersion} (Needs_Info)",
                    "v{$accountRequest->id_version} (Pending): {$accountRequest->id_file_name}",
                    entityType: 'TaxpayerAccountRequest',
                    entityId: $accountRequest->id,
                    entityRef: $user->username,
                );

                return $accountRequest->fresh($this->eagerRelations());
            });
        } catch (Throwable $e) {
            if ($storedPath !== '' && Storage::disk('local')->exists($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $e;
        }
    }

    /**
     * Assessment Clerk approves the request by linking the User to an existing verified Taxpayer record.
     */
    public function approveAndLink(
        TaxpayerAccountRequest $accountRequest,
        User $clerk,
        string $taxpayerId,
        ?string $remarks = null,
    ): TaxpayerAccountRequest {
        $this->assertReviewable($accountRequest);

        $taxpayer = Taxpayer::query()->findOrFail($taxpayerId);

        // Enforce 1:1 active portal account per Taxpayer record to prevent unauthorized takeover
        $alreadyLinked = User::query()
            ->where('taxpayer_id', $taxpayer->id)
            ->where('id', '!=', $accountRequest->user_id)
            ->whereIn('status', [UserStatus::Active->value, UserStatus::Pending->value])
            ->exists();

        if ($alreadyLinked) {
            throw ValidationException::withMessages([
                'taxpayerId' => "Owner record {$taxpayer->display_name} is already linked to another active Taxpayer Portal account.",
            ]);
        }

        return DB::transaction(function () use ($accountRequest, $clerk, $taxpayer, $remarks) {
            $oldStatus = $accountRequest->status->value;
            $note = trim((string) $remarks) ?: "Identity verified and linked to owner record {$taxpayer->display_name}.";

            $targetUser = $accountRequest->user()->firstOrFail();
            $targetUser->taxpayer_id = $taxpayer->id;
            $targetUser->status = UserStatus::Active;
            $targetUser->save();

            $accountRequest->fill([
                'status' => TaxpayerVerificationStatus::Approved,
                'linked_taxpayer_id' => $taxpayer->id,
                'reviewed_by' => $clerk->id,
                'reviewed_at' => now(),
                'review_remarks' => $note,
            ]);
            $accountRequest->save();

            $this->notifications->notifyUser(
                $targetUser,
                'Taxpayer Account Approved',
                'Your identity has been verified by the Office of the Municipal Assessor. You can now access the Taxpayer Portal.',
                'account_approved',
                '/taxpayer/portal',
            );
            $this->notifications->notifyEmailDirect(
                $targetUser->email,
                'Taxpayer Account Approved',
                'Your identity has been verified by the Office of the Municipal Assessor. You can now sign in and access the Taxpayer Portal.',
                '/taxpayer/portal',
            );

            $this->audit->log(
                $clerk,
                'Approved & Linked Taxpayer Account',
                "{$targetUser->username}: {$oldStatus}",
                "{$targetUser->username}: Approved -> {$taxpayer->display_name}",
                entityType: 'TaxpayerAccountRequest',
                entityId: $accountRequest->id,
                entityRef: $targetUser->username,
                oldValues: ['status' => $oldStatus, 'taxpayer_id' => null],
                newValues: ['status' => TaxpayerVerificationStatus::Approved->value, 'taxpayer_id' => $taxpayer->id, 'remarks' => $note],
            );

            return $accountRequest->fresh($this->eagerRelations());
        });
    }

    /**
     * Assessment Clerk approves the request and creates a brand-new Taxpayer owner record.
     */
    public function approveAndCreateTaxpayer(
        TaxpayerAccountRequest $accountRequest,
        User $clerk,
        array $overrides = [],
        ?string $remarks = null,
    ): TaxpayerAccountRequest {
        $this->assertReviewable($accountRequest);

        $ownerType = trim((string) ($overrides['ownerType'] ?? $accountRequest->owner_type ?? 'Individual')) ?: 'Individual';
        $tin = $this->nullIfBlank($overrides['tin'] ?? $accountRequest->tin);

        if ($tin) {
            $conflict = Taxpayer::query()->where('tin', $tin)->first();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'tin' => "TIN {$tin} already belongs to {$conflict->display_name}. Use 'Link Existing Owner' instead.",
                ]);
            }
        }

        return DB::transaction(function () use ($accountRequest, $clerk, $overrides, $ownerType, $tin, $remarks) {
            $oldStatus = $accountRequest->status->value;
            $targetUser = $accountRequest->user()->firstOrFail();

            $taxpayer = Taxpayer::create([
                'owner_type' => $ownerType,
                'corporate_name' => $ownerType === 'Individual'
                    ? null
                    : $this->nullIfBlank($overrides['corporateName'] ?? $accountRequest->corporate_name),
                'last_name' => trim((string) ($overrides['lastName'] ?? $accountRequest->last_name ?? '')),
                'first_name' => trim((string) ($overrides['firstName'] ?? $accountRequest->first_name ?? '')),
                'middle_name' => $this->nullIfBlank($overrides['middleName'] ?? $accountRequest->middle_name),
                'suffix' => $this->nullIfBlank($overrides['suffix'] ?? $accountRequest->suffix),
                'tin' => $tin,
                'contact' => trim((string) ($overrides['contact'] ?? $accountRequest->contact)),
                'address' => trim((string) ($overrides['address'] ?? $accountRequest->address)),
                'email' => $targetUser->email,
            ]);

            $note = trim((string) $remarks) ?: "Identity verified and new taxpayer record created ({$taxpayer->display_name}).";

            $targetUser->taxpayer_id = $taxpayer->id;
            $targetUser->status = UserStatus::Active;
            $targetUser->save();

            $accountRequest->fill([
                'status' => TaxpayerVerificationStatus::Approved,
                'linked_taxpayer_id' => $taxpayer->id,
                'reviewed_by' => $clerk->id,
                'reviewed_at' => now(),
                'review_remarks' => $note,
            ]);
            $accountRequest->save();

            $this->notifications->notifyUser(
                $targetUser,
                'Taxpayer Account Approved',
                'Your identity has been verified and your Taxpayer Portal account is now active.',
                'account_approved',
                '/taxpayer/portal',
            );
            $this->notifications->notifyEmailDirect(
                $targetUser->email,
                'Taxpayer Account Approved',
                'Your identity has been verified and your Taxpayer Portal account is now active. You may now submit declarations and view tax records online.',
                '/taxpayer/portal',
            );

            $this->audit->log(
                $clerk,
                'Approved & Created Taxpayer Account',
                "{$targetUser->username}: {$oldStatus}",
                "{$targetUser->username}: Approved -> New Taxpayer {$taxpayer->display_name}",
                entityType: 'TaxpayerAccountRequest',
                entityId: $accountRequest->id,
                entityRef: $targetUser->username,
                oldValues: ['status' => $oldStatus, 'taxpayer_id' => null],
                newValues: ['status' => TaxpayerVerificationStatus::Approved->value, 'taxpayer_id' => $taxpayer->id, 'remarks' => $note],
            );

            return $accountRequest->fresh($this->eagerRelations());
        });
    }

    /**
     * Assessment Clerk requests a clearer ID or additional details; keeps account pending so taxpayer can re-upload.
     */
    public function requestMoreInfo(
        TaxpayerAccountRequest $accountRequest,
        User $clerk,
        string $remarks,
    ): TaxpayerAccountRequest {
        $this->assertReviewable($accountRequest);

        $cleanRemarks = trim($remarks);

        return DB::transaction(function () use ($accountRequest, $clerk, $cleanRemarks) {
            $oldStatus = $accountRequest->status->value;
            $targetUser = $accountRequest->user()->firstOrFail();

            $accountRequest->fill([
                'status' => TaxpayerVerificationStatus::NeedsInfo,
                'reviewed_by' => $clerk->id,
                'reviewed_at' => now(),
                'review_remarks' => $cleanRemarks,
            ]);
            $accountRequest->save();

            $this->notifications->notifyUser(
                $targetUser,
                'Additional Identity Verification Required',
                "Assessment Clerk note: {$cleanRemarks}",
                'account_needs_info',
                '/taxpayer/verification-status',
            );
            $this->notifications->notifyEmailDirect(
                $targetUser->email,
                'Additional Identity Verification Required',
                "The Assessment Clerk requested a clearer ID or additional information for your Taxpayer Portal registration:\n\n{$cleanRemarks}",
                '/taxpayer/verification-status',
            );

            $this->audit->log(
                $clerk,
                'Requested Taxpayer Verification Info',
                "{$targetUser->username}: {$oldStatus}",
                "{$targetUser->username}: Needs_Info — {$cleanRemarks}",
                entityType: 'TaxpayerAccountRequest',
                entityId: $accountRequest->id,
                entityRef: $targetUser->username,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => TaxpayerVerificationStatus::NeedsInfo->value, 'remarks' => $cleanRemarks],
            );

            return $accountRequest->fresh($this->eagerRelations());
        });
    }

    /**
     * Assessment Clerk rejects a registration request, deactivates the user, and revokes active tokens.
     */
    public function reject(
        TaxpayerAccountRequest $accountRequest,
        User $clerk,
        string $remarks,
    ): TaxpayerAccountRequest {
        $this->assertReviewable($accountRequest);

        $cleanRemarks = trim($remarks);

        return DB::transaction(function () use ($accountRequest, $clerk, $cleanRemarks) {
            $oldStatus = $accountRequest->status->value;
            $targetUser = $accountRequest->user()->firstOrFail();

            $targetUser->status = UserStatus::Inactive;
            $targetUser->taxpayer_id = null;
            $targetUser->save();
            $targetUser->tokens()->delete();

            $accountRequest->fill([
                'status' => TaxpayerVerificationStatus::Rejected,
                'reviewed_by' => $clerk->id,
                'reviewed_at' => now(),
                'review_remarks' => $cleanRemarks,
            ]);
            $accountRequest->save();

            $this->notifications->notifyEmailDirect(
                $targetUser->email,
                'Taxpayer Portal Registration Declined',
                "Your Taxpayer Portal account registration was not approved:\n\n{$cleanRemarks}",
                '/login',
            );

            $this->audit->log(
                $clerk,
                'Rejected Taxpayer Account Registration',
                "{$targetUser->username}: {$oldStatus}",
                "{$targetUser->username}: Rejected — {$cleanRemarks}",
                entityType: 'TaxpayerAccountRequest',
                entityId: $accountRequest->id,
                entityRef: $targetUser->username,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => TaxpayerVerificationStatus::Rejected->value, 'remarks' => $cleanRemarks],
            );

            return $accountRequest->fresh($this->eagerRelations());
        });
    }

    /**
     * Municipal Assessor oversight control: suspends an approved/linked Taxpayer account and revokes tokens.
     */
    public function suspendLinkedAccount(
        TaxpayerAccountRequest $accountRequest,
        User $assessor,
        string $reason,
    ): TaxpayerAccountRequest {
        if ($accountRequest->status !== TaxpayerVerificationStatus::Approved) {
            throw ValidationException::withMessages([
                'status' => 'Only approved and linked taxpayer accounts can be suspended from this queue.',
            ]);
        }

        $cleanReason = trim($reason);

        return DB::transaction(function () use ($accountRequest, $assessor, $cleanReason) {
            $targetUser = $accountRequest->user()->firstOrFail();
            $targetUser->status = UserStatus::Locked;
            $targetUser->save();
            $targetUser->tokens()->delete();

            $accountRequest->fill([
                'status' => TaxpayerVerificationStatus::Suspended,
                'suspended_by' => $assessor->id,
                'suspended_at' => now(),
                'suspension_reason' => $cleanReason,
            ]);
            $accountRequest->save();

            $this->notifications->notifyRole(
                UserRole::AssessmentClerk,
                "Taxpayer Account Suspended ({$targetUser->username})",
                "Municipal Assessor {$assessor->full_name} suspended taxpayer account {$targetUser->username}: {$cleanReason}",
                'account_suspended',
                '/clerk/account-verifications',
            );

            $this->audit->log(
                $assessor,
                'Suspended Linked Taxpayer Account',
                "{$targetUser->username}: Approved",
                "{$targetUser->username}: Suspended — {$cleanReason}",
                entityType: 'TaxpayerAccountRequest',
                entityId: $accountRequest->id,
                entityRef: $targetUser->username,
                oldValues: ['status' => TaxpayerVerificationStatus::Approved->value, 'user_status' => UserStatus::Active->value],
                newValues: ['status' => TaxpayerVerificationStatus::Suspended->value, 'user_status' => UserStatus::Locked->value, 'reason' => $cleanReason],
            );

            return $accountRequest->fresh($this->eagerRelations());
        });
    }

    public function eagerRelations(): array
    {
        return ['user', 'linkedTaxpayer', 'reviewer', 'suspender'];
    }

    private function assertReviewable(TaxpayerAccountRequest $accountRequest): void
    {
        if (! in_array($accountRequest->status, [TaxpayerVerificationStatus::Pending, TaxpayerVerificationStatus::NeedsInfo], true)) {
            throw ValidationException::withMessages([
                'status' => "This verification request is already {$accountRequest->status->value} and cannot be modified.",
            ]);
        }
    }

    private function assertValidIdFile(UploadedFile $file): void
    {
        if ($file->getSize() > DocumentTypes::MAX_BYTES) {
            throw ValidationException::withMessages([
                'idFile' => 'Government ID file must be 10MB or smaller.',
            ]);
        }

        if (! in_array($file->getMimeType(), DocumentTypes::MIME_TYPES, true)) {
            throw ValidationException::withMessages([
                'idFile' => 'Only PDF, JPG, PNG, and WEBP files are allowed.',
            ]);
        }
    }

    private function nullIfBlank(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
