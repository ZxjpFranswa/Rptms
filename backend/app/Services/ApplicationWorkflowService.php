<?php

namespace App\Services;

use App\Constants\DocumentTypes;
use App\Constants\MagaraoBarangays;
use App\Enums\ApplicationStatus;
use App\Enums\ExemptionClaimStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ValidPhilippineContact;
use App\Rules\ValidPinFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplicationWorkflowService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly DocumentStorageService $documents,
        private readonly DuplicatePropertyDetectionService $duplicates,
        private readonly NotificationService $notifications,
        private readonly PropertyRecordService $propertyRecords,
        private readonly IntakeAutomationService $intakeAutomation,
        private readonly AssessmentWorkflowService $assessments,
        private readonly NoticeDocumentService $notices,
    ) {}

    private function isSettingEnabled(string $key, bool $default): bool
    {
        $setting = Setting::query()->find('rptms');
        if ($setting && is_array($setting->value) && array_key_exists($key, $setting->value)) {
            return (bool) $setting->value[$key];
        }

        return $default;
    }

    public function submitNew(Application $application, User $user): Application
    {
        $this->assertReadyForSubmission($application);

        return DB::transaction(function () use ($application, $user) {
            $application->intake_completeness = 'Complete';
            $this->documents->refreshApplicationVerificationStatus($application);
            if ($application->tax_exempt) {
                $application->exemption_claim_status = ExemptionClaimStatus::PendingReview;
                $application->exemption_claimed_at = $application->exemption_claimed_at ?? now();
            }
            $application->save();

            $this->transition(
                application: $application,
                to: ApplicationStatus::UnderReview,
                user: $user,
                expectedFrom: [ApplicationStatus::Draft],
                remarks: 'Submitted by Assessment Clerk with verified documents, assigned PIN, and appraisal draft for Municipal Assessor review',
                updateAssessorAction: false,
                actionLabel: 'Submitted Complete Packet',
            );

            $assessment = $application->assessment;
            if ($assessment && in_array($assessment->status, ['Draft', 'Returned'], true)) {
                $this->assessments->submitForReview($assessment, $user, notifyAssessor: false);
            }

            $avLabel = $assessment
                ? ' · AV ₱'.number_format((float) $assessment->total_assessed_value, 2)
                : '';

            $this->notifications->notifyRole(
                UserRole::MunicipalAssessor,
                "Complete Packet Ready for Review ({$application->intake_ref})",
                "{$user->full_name} submitted verified registration & appraisal packet {$application->intake_ref} for {$application->taxpayer_name} ({$application->barangay}{$avLabel}).",
                'registration_pending',
                "/assessor/review/{$application->id}",
            );

            $this->notices->generateReceivingSlip($application, $user);

            return $application->fresh();
        });
    }

    public function submitDraft(Application $application, User $user): Application
    {
        if ($application->isUnsubmittedTaxpayerDraft()) {
            throw ValidationException::withMessages([
                'application' => 'Unsubmitted Taxpayer Portal drafts cannot be submitted by staff until the taxpayer formally submits them.',
            ]);
        }

        $this->assertReadyForSubmission($application);

        return DB::transaction(function () use ($application, $user) {
            $wasPendingIntake = $application->status === ApplicationStatus::PendingIntake;
            $application->intake_completeness = 'Complete';
            $application->return_target = null;
            $this->documents->refreshApplicationVerificationStatus($application);
            if ($application->tax_exempt) {
                $application->exemption_claim_status = ExemptionClaimStatus::PendingReview;
                $application->exemption_claimed_at = $application->exemption_claimed_at ?? now();
            }
            $application->save();

            $this->transition(
                application: $application,
                to: ApplicationStatus::UnderReview,
                user: $user,
                expectedFrom: [ApplicationStatus::Draft, ApplicationStatus::PendingIntake],
                remarks: $wasPendingIntake
                    ? 'Verified, encoded, assigned PIN, and appraised by Assessment Clerk for Municipal Assessor review'
                    : 'Submitted by Assessment Clerk with verified documents, assigned PIN, and appraisal for Municipal Assessor review',
                updateAssessorAction: false,
                actionLabel: 'Submitted Complete Packet',
            );

            $assessment = $application->assessment;
            if ($assessment && in_array($assessment->status, ['Draft', 'Returned'], true)) {
                $this->assessments->submitForReview($assessment, $user, notifyAssessor: false);
            }

            $avLabel = $assessment
                ? ' · AV ₱'.number_format((float) $assessment->total_assessed_value, 2)
                : '';

            $this->notifications->notifyRole(
                UserRole::MunicipalAssessor,
                "Complete Packet Ready for Review ({$application->intake_ref})",
                "{$user->full_name} submitted verified registration & appraisal packet {$application->intake_ref} for {$application->taxpayer_name} ({$application->barangay}{$avLabel}).",
                'registration_pending',
                "/assessor/review/{$application->id}",
            );

            if ($application->submission_channel === 'taxpayer_portal' && $application->taxpayer_id) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    "Declaration & Appraisal Forwarded to Municipal Assessor ({$application->intake_ref})",
                    "Your online declaration {$application->intake_ref} has been verified and appraised by the Assessment Clerk and is now awaiting Municipal Assessor approval.",
                    'info',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            $this->notices->generateReceivingSlip($application, $user);

            return $application->fresh();
        });
    }

    /**
     * Clerk Fast-Track: runs pre-intake screening, confirms prior record check, verifies PIN,
     * documents, and appraisal draft, and forwards a Pending_Intake online filing to Under_Review.
     */
    public function fastTrackToAssessor(Application $application, User $clerk, ?string $remarks = null): Application
    {
        if ($application->status !== ApplicationStatus::PendingIntake) {
            throw ValidationException::withMessages([
                'status' => 'Only Pending Intake online submissions can be fast-tracked to the Municipal Assessor.',
            ]);
        }

        $screening = $this->intakeAutomation->screen($application);
        if ($screening['verdict'] === 'blocked') {
            $firstFail = collect($screening['checks'])->firstWhere('status', 'fail');
            throw ValidationException::withMessages([
                'intakeScreening' => $firstFail['detail'] ?? 'Pre-intake screening found blocking issues that must be resolved before forwarding.',
            ]);
        }

        return DB::transaction(function () use ($application, $clerk, $remarks, $screening) {
            if (! (bool) $application->prior_record_search_confirmed) {
                $application->prior_record_search_confirmed = true;
                $application->save();
            }

            $this->assertReadyForSubmission($application);

            $application->intake_completeness = 'Complete';
            $application->return_target = null;
            if ($application->tax_exempt) {
                $application->exemption_claim_status = ExemptionClaimStatus::PendingReview;
                $application->exemption_claimed_at = $application->exemption_claimed_at ?? now();
            }
            $application->save();
            $this->documents->refreshApplicationVerificationStatus($application);

            $note = trim((string) $remarks) ?: (
                $screening['verdict'] === 'ready'
                    ? 'Fast-tracked by Assessment Clerk after automated pre-intake screening passed (100%).'
                    : 'Fast-tracked by Assessment Clerk after reviewing automated pre-intake warnings.'
            );

            $this->transition(
                application: $application,
                to: ApplicationStatus::UnderReview,
                user: $clerk,
                expectedFrom: [ApplicationStatus::PendingIntake],
                remarks: $note,
                updateAssessorAction: false,
                actionLabel: 'Fast-Tracked Complete Packet',
            );

            $assessment = $application->assessment;
            if ($assessment && in_array($assessment->status, ['Draft', 'Returned'], true)) {
                $this->assessments->submitForReview($assessment, $clerk, notifyAssessor: false);
            }

            $this->notifications->notifyRole(
                UserRole::MunicipalAssessor,
                "Fast-Tracked Registration Ready for Review ({$application->intake_ref})",
                "{$clerk->full_name} fast-tracked online declaration {$application->intake_ref} for {$application->taxpayer_name} ({$application->barangay}).",
                'registration_pending',
                "/assessor/review/{$application->id}",
            );

            if ($application->taxpayer_id) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    "Declaration Forwarded to Municipal Assessor ({$application->intake_ref})",
                    "Your online declaration {$application->intake_ref} passed automated pre-intake screening and has been forwarded to the Municipal Assessor for review.",
                    'info',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            $this->notices->generateReceivingSlip($application, $clerk);

            return $application->fresh();
        });
    }

    public function submitByTaxpayer(Application $application, User $user, bool $attested): Application
    {
        if (! $attested) {
            throw ValidationException::withMessages([
                'attested' => 'Please confirm that all submitted information and documents are true and accurate.',
            ]);
        }

        if ($application->status !== ApplicationStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => 'Only Draft declarations can be submitted.',
            ]);
        }

        $this->assertReadyForTaxpayerSubmission($application);

        return DB::transaction(function () use ($application, $user) {
            $screening = $this->intakeAutomation->screen($application);
            $autoPriorPassed = (bool) ($screening['autoPriorCheckPassed'] ?? false);

            if ($autoPriorPassed) {
                $application->prior_record_search_confirmed = true;
            }

            $application->intake_completeness = 'Submitted Online';
            $application->verification_status = 'Unverified';
            $application->return_target = null;
            $application->taxpayer_submitted_at = now();
            $application->taxpayer_attested_at = now();
            if ($application->tax_exempt) {
                $application->exemption_claim_status = ExemptionClaimStatus::PendingReview;
                $application->exemption_claimed_at = $application->exemption_claimed_at ?? now();
            }
            $application->save();

            if ($autoPriorPassed) {
                $this->audit->log(
                    $user,
                    'Automated Prior Record Check Passed',
                    'Unchecked',
                    'Confirmed (0 conflicts)',
                    entityType: 'Application',
                    entityId: $application->id,
                    entityRef: $application->intake_ref,
                    newValues: ['prior_record_search_confirmed' => true, 'screening_verdict' => $screening['verdict']],
                );
            }

            $this->transition(
                application: $application,
                to: ApplicationStatus::PendingAssessorReview,
                user: $user,
                expectedFrom: [ApplicationStatus::Draft],
                remarks: 'Submitted online by Taxpayer directly for Municipal Assessor document review',
                updateAssessorAction: false,
                actionLabel: 'Submitted Online by Taxpayer',
            );

            $titleType = $application->propertyDetail?->title_type ?: 'Property';
            $this->notifications->notifyRole(
                UserRole::MunicipalAssessor,
                "New Taxpayer Documents for Review ({$application->intake_ref})",
                "{$application->taxpayer_name} submitted online {$titleType} declaration documents ({$application->intake_ref}) directly for Municipal Assessor review.",
                'registration_pending',
                "/assessor/review/{$application->id}",
            );

            if ($application->taxpayer_id) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    "Declaration Submitted for Assessor Review ({$application->intake_ref})",
                    "Your online property declaration {$application->intake_ref} and supporting documents have been sent directly to the Municipal Assessor for review.",
                    'info',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            $this->notices->generateReceivingSlip($application, $user);

            return $application->fresh();
        });
    }

    public function resubmitByTaxpayer(Application $application, User $user, string $correctionNotes, bool $attested): Application
    {
        if (! $attested) {
            throw ValidationException::withMessages([
                'attested' => 'Please confirm that all updated information and replacement documents are accurate.',
            ]);
        }

        if ($application->status !== ApplicationStatus::Returned || $application->return_target === 'clerk') {
            throw ValidationException::withMessages([
                'status' => 'Only declarations returned to the taxpayer can be resubmitted from the Taxpayer Portal.',
            ]);
        }

        $notes = trim($correctionNotes);
        if ($notes === '') {
            throw ValidationException::withMessages([
                'correctionNotes' => 'Please briefly describe the corrections or replacement documents uploaded.',
            ]);
        }

        $this->assertReadyForTaxpayerSubmission($application);

        return DB::transaction(function () use ($application, $user, $notes) {
            $screening = $this->intakeAutomation->screen($application);
            $autoPriorPassed = (bool) ($screening['autoPriorCheckPassed'] ?? false);

            if ($autoPriorPassed) {
                $application->prior_record_search_confirmed = true;
            }

            $application->intake_completeness = 'Submitted Online';
            $application->correction_notes = $notes;
            $application->return_target = null;
            $application->taxpayer_submitted_at = now();
            $application->taxpayer_attested_at = now();
            if ($application->tax_exempt) {
                $application->exemption_claim_status = ExemptionClaimStatus::PendingReview;
                $application->exemption_claimed_at = $application->exemption_claimed_at ?? now();
            }
            $application->save();

            $this->documents->refreshApplicationVerificationStatus($application);

            $this->transition(
                application: $application,
                to: ApplicationStatus::PendingAssessorReview,
                user: $user,
                expectedFrom: [ApplicationStatus::Returned],
                remarks: "Resubmitted by Taxpayer for Municipal Assessor document review: {$notes}",
                updateAssessorAction: false,
                actionLabel: 'Resubmitted Online by Taxpayer',
            );

            $this->notifications->notifyRole(
                UserRole::MunicipalAssessor,
                "Taxpayer Resubmitted Documents ({$application->intake_ref})",
                "{$application->taxpayer_name} uploaded replacement documents and resubmitted {$application->intake_ref} for Municipal Assessor review: {$notes}",
                'registration_pending',
                "/assessor/review/{$application->id}",
            );

            if ($application->taxpayer_id) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    "Declaration Resubmitted to Assessor ({$application->intake_ref})",
                    "Your updated documents for {$application->intake_ref} have been resubmitted directly to the Municipal Assessor for review.",
                    'info',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            $this->notices->generateReceivingSlip($application, $user);

            return $application->fresh();
        });
    }

    /**
     * Stage 1 Municipal Assessor Document Review approval:
     * Approves a taxpayer's uploaded supporting documents and forwards the filing
     * to the Assessment Clerk (`Pending_Intake`) for property encoding, BLGF PIN assignment, and appraisal.
     */
    public function approveDocumentsForEncoding(Application $application, User $assessor, ?string $remarks = null): Application
    {
        if ($application->status !== ApplicationStatus::PendingAssessorReview) {
            throw ValidationException::withMessages([
                'status' => 'Only submissions awaiting Municipal Assessor document review can be approved for clerk encoding.',
            ]);
        }

        $application->loadMissing(['propertyDetail', 'technicalData', 'currentDocuments']);

        $rejected = $this->documents->rejectedDocuments($application);
        if (count($rejected) > 0) {
            throw ValidationException::withMessages([
                'documents' => 'Cannot approve for encoding while documents are flagged/rejected: '.implode(', ', $rejected).'. Return the submission to the taxpayer for replacement instead.',
            ]);
        }

        $missing = $this->documents->missingRequired($application);
        if (count($missing) > 0) {
            throw ValidationException::withMessages([
                'documents' => 'Cannot approve for encoding while required documents are missing: '.implode(', ', $missing).'.',
            ]);
        }

        return DB::transaction(function () use ($application, $assessor, $remarks) {
            $note = trim((string) $remarks) ?: 'Supporting documents reviewed and approved by Municipal Assessor for Assessment Clerk encoding.';

            // Mark all currently uploaded taxpayer documents as Verified upon Assessor sign-off
            $this->documents->verifyAllUploaded(
                $application,
                $assessor,
                'Verified by Municipal Assessor during Stage 1 document review',
            );
            $this->documents->refreshApplicationVerificationStatus($application);

            $application->remarks = $note;
            $application->hold_reason = null;
            $application->return_target = null;
            $application->reviewed_by = $assessor->id;
            $application->reviewed_at = now();
            $application->docs_approved_by = $assessor->id;
            $application->docs_approved_at = now();

            $this->transition(
                application: $application,
                to: ApplicationStatus::PendingIntake,
                user: $assessor,
                expectedFrom: [ApplicationStatus::PendingAssessorReview],
                remarks: $note,
                updateAssessorAction: true,
                assessorAction: 'Documents Approved',
                actionLabel: 'Approved Documents for Encoding',
            );

            $this->notifications->notifyRole(
                UserRole::AssessmentClerk,
                "Assessor-Approved Docs Ready for Encoding ({$application->intake_ref})",
                "Municipal Assessor {$assessor->full_name} approved {$application->taxpayer_name}'s documents ({$application->intake_ref}). Open the Registration & Appraisal Wizard to encode property details, assign BLGF PIN, and compute valuation.",
                'registration_pending',
                "/clerk/properties/{$application->id}",
            );

            if ($application->taxpayer_id) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    "Documents Approved — Forwarded for Encoding ({$application->intake_ref})",
                    "Your supporting documents for {$application->intake_ref} have been approved by the Municipal Assessor and forwarded to the Assessment Clerk for property encoding and appraisal.",
                    'info',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            return $application->fresh();
        });
    }

    public function returnToTaxpayer(Application $application, User $user, string $reason): Application
    {
        if ($application->status !== ApplicationStatus::PendingIntake) {
            throw ValidationException::withMessages([
                'status' => 'Only Pending Intake online submissions can be returned directly to the taxpayer by an Assessment Clerk.',
            ]);
        }

        return DB::transaction(function () use ($application, $user, $reason) {
            $application->remarks = $reason;
            $application->return_target = 'taxpayer';
            $application->return_count = ((int) $application->return_count) + 1;

            $this->transition(
                application: $application,
                to: ApplicationStatus::Returned,
                user: $user,
                expectedFrom: [ApplicationStatus::PendingIntake],
                remarks: "Returned by Clerk for Taxpayer Correction: {$reason}",
                updateAssessorAction: false,
                actionLabel: 'Returned to Taxpayer',
            );

            if ($application->taxpayer_id) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    "Action Required: Corrections Requested ({$application->intake_ref})",
                    "Assessment Clerk {$user->full_name} requested corrections or replacement documents for {$application->intake_ref}: {$reason}",
                    'registration_denied',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            $this->notices->generateDeficiencyNotice($application, $user, $reason);

            return $application->fresh();
        });
    }

    public function resubmit(Application $application, User $user, ?string $correctionNotes = null): Application
    {
        if ($application->status !== ApplicationStatus::Returned || $application->return_target === 'taxpayer') {
            throw ValidationException::withMessages([
                'status' => 'Only applications returned to the Assessment Clerk can be resubmitted by staff.',
            ]);
        }

        $notes = trim((string) $correctionNotes);
        if ($notes === '') {
            throw ValidationException::withMessages([
                'correctionNotes' => 'Please enter a brief correction note describing what was fixed before resubmitting.',
            ]);
        }

        $this->assertReadyForSubmission($application);

        return DB::transaction(function () use ($application, $user, $notes) {
            $application->intake_completeness = 'Complete';
            $application->correction_notes = $notes;
            $application->return_target = null;
            if ($application->tax_exempt) {
                $application->exemption_claim_status = ExemptionClaimStatus::PendingReview;
                $application->exemption_claimed_at = $application->exemption_claimed_at ?? now();
            }
            $application->save();

            $this->documents->refreshApplicationVerificationStatus($application);

            $this->transition(
                application: $application,
                to: ApplicationStatus::UnderReview,
                user: $user,
                expectedFrom: [ApplicationStatus::Returned],
                remarks: "Resubmitted by Clerk: {$notes}",
                updateAssessorAction: false,
                actionLabel: 'Resubmitted Complete Packet',
            );

            $assessment = $application->assessment;
            if ($assessment && in_array($assessment->status, ['Draft', 'Returned'], true)) {
                $this->assessments->submitForReview($assessment, $user, notifyAssessor: false);
            }

            $this->notifications->notifyRole(
                UserRole::MunicipalAssessor,
                "Corrected Packet Resubmitted ({$application->intake_ref})",
                "{$user->full_name} corrected and resubmitted registration & appraisal packet {$application->intake_ref}: {$notes}",
                'registration_pending',
                "/assessor/review/{$application->id}",
            );

            return $application->fresh();
        });
    }

    /**
     * Place an Under_Review application On Hold pending field inspection, mapping confirmation,
     * or legal/source-document verification without returning it to the Clerk.
     */
    public function hold(Application $application, User $user, string $reason): Application
    {
        return DB::transaction(function () use ($application, $user, $reason) {
            $application->remarks = $reason;
            $application->hold_reason = $reason;
            $application->held_at = now();
            $application->reviewed_by = $user->id;
            $application->reviewed_at = now();

            $this->transition(
                application: $application,
                to: ApplicationStatus::OnHold,
                user: $user,
                expectedFrom: [ApplicationStatus::UnderReview],
                remarks: $reason,
                updateAssessorAction: true,
                assessorAction: 'On Hold',
                actionLabel: 'Placed On Hold',
            );

            $this->notifyClerk(
                $application,
                "Registration Placed On Hold ({$application->intake_ref})",
                "Municipal Assessor {$user->full_name} placed {$application->intake_ref} on hold: {$reason}",
                'registration_hold',
            );

            return $application->fresh();
        });
    }

    /**
     * Resume an On_Hold application back to Under_Review once inspection or verification completes.
     */
    public function resumeReview(Application $application, User $user, ?string $remarks = null): Application
    {
        $note = trim((string) $remarks) ?: 'Resumed Assessor review after hold verification';

        return DB::transaction(function () use ($application, $user, $note) {
            $application->reviewed_by = $user->id;
            $application->reviewed_at = now();
            $application->hold_reason = null;

            $this->transition(
                application: $application,
                to: ApplicationStatus::UnderReview,
                user: $user,
                expectedFrom: [ApplicationStatus::OnHold],
                remarks: $note,
                updateAssessorAction: true,
                assessorAction: 'Resumed Review',
                actionLabel: 'Resumed Review',
            );

            $this->notifyClerk(
                $application,
                "Registration Review Resumed ({$application->intake_ref})",
                "Municipal Assessor {$user->full_name} resumed review of {$application->intake_ref}: {$note}",
                'registration_pending',
            );

            return $application->fresh();
        });
    }

    public function approve(
        Application $application,
        User $user,
        string $remarks,
        ?string $pin = null,
        ?string $arpNumber = null,
        array $technicalVerification = [],
    ): Application {
        if ($application->status !== ApplicationStatus::UnderReview) {
            throw ValidationException::withMessages([
                'status' => "Invalid transition from {$application->status->value} to Active.",
            ]);
        }

        $application->loadMissing(['propertyDetail', 'location', 'technicalData', 'currentDocuments', 'assessment.items']);

        // Gate 1: Review-by-Exception — ZERO documents may be Rejected and all required documents must be Verified (verified by Clerk or Assessor)
        $rejected = $this->documents->rejectedDocuments($application);
        if (count($rejected) > 0) {
            throw ValidationException::withMessages([
                'documents' => 'Cannot approve while documents are marked Rejected: '.implode(', ', $rejected).'. Return the packet to the Clerk for replacement.',
            ]);
        }

        $unverified = $this->documents->unverifiedRequired($application);
        if (count($unverified) > 0) {
            throw ValidationException::withMessages([
                'documents' => 'All required documents must be verified before approval. Pending verification: '.implode(', ', $unverified).'.',
            ]);
        }

        // Gate 2: Ensure PIN is assigned (defaulting to Clerk-assigned PIN unless overridden by Assessor) and matches valid BLGF format
        $resolvedPin = trim((string) ($pin !== null && trim($pin) !== '' ? $pin : ($application->propertyDetail?->pin ?? '')));
        $resolvedArp = trim((string) ($arpNumber !== null && trim($arpNumber) !== '' ? $arpNumber : ($application->propertyDetail?->arp_number ?? '')));

        if ($resolvedPin === '') {
            throw ValidationException::withMessages([
                'pin' => 'A Property Identification Number (PIN) must be assigned and confirmed before approving and issuing a Tax Declaration.',
            ]);
        }

        if (! preg_match(ValidPinFormat::REGEX, $resolvedPin)) {
            throw ValidationException::withMessages([
                'pin' => 'PIN must follow the numeric BLGF format (e.g., 026-20-0001-001-01 or 026-20-0001-01-01).',
            ]);
        }

        // Gate 3: Block duplicate PIN / Title conflicts against Active, Under_Review, On_Hold, or Master Property records
        $dupCheck = $this->duplicates->check([
            'pin' => $resolvedPin,
            'arpNumber' => $resolvedArp,
            'titleType' => $application->propertyDetail?->title_type,
            'titleNumber' => $application->propertyDetail?->title_number,
            'surveyNumber' => $application->propertyDetail?->survey_number,
            'barangay' => $application->location?->barangay ?? $application->barangay,
            'cadastralLotNo' => $application->propertyDetail?->cadastral_lot_no,
            'blockNo' => $application->propertyDetail?->block_no,
        ], $application->id);

        if ($dupCheck['hasBlocking']) {
            $firstBlocking = collect($dupCheck['matches'])->firstWhere('severity', 'blocking');
            throw ValidationException::withMessages([
                'pin' => $firstBlocking['message'] ?? 'A duplicate active registration conflict was detected.',
            ]);
        }

        // Gate 4: If a unified appraisal packet is attached, ensure it passes final Assessor approval checks (e.g. custom "Other" plants priced)
        if ($application->assessment) {
            $this->assessments->validateReadyForAssessorApproval($application->assessment);
        }

        return DB::transaction(function () use ($application, $user, $remarks, $resolvedPin, $resolvedArp, $technicalVerification) {
            $detail = $application->propertyDetail;
            if ($detail) {
                $detail->pin = $resolvedPin;
                if ($resolvedArp !== '') {
                    $detail->arp_number = $resolvedArp;
                }
                $detail->save();
            } else {
                $application->propertyDetail()->create([
                    'pin' => $resolvedPin,
                    'arp_number' => $resolvedArp !== '' ? $resolvedArp : null,
                    'property_kind' => 'Land',
                    'land_classification' => $application->property_type ?: 'Residential',
                    'actual_use' => '',
                    'total_area' => 0,
                    'area_unit' => 'sq.m',
                ]);
            }

            // Confirm PIN & optional technical verification notes on technicalData
            $techUpdate = ['pin_status' => 'Confirmed'];
            if (array_key_exists('mappingReference', $technicalVerification)) {
                $val = trim((string) ($technicalVerification['mappingReference'] ?? ''));
                $techUpdate['mapping_reference'] = $val === '' ? null : $val;
            }
            if (array_key_exists('ocularInspectionDate', $technicalVerification)) {
                $val = trim((string) ($technicalVerification['ocularInspectionDate'] ?? ''));
                $techUpdate['ocular_inspection_date'] = $val === '' ? null : $val;
            }
            if (array_key_exists('technicalVerificationNotes', $technicalVerification)) {
                $val = trim((string) ($technicalVerification['technicalVerificationNotes'] ?? ''));
                $techUpdate['technical_verification_notes'] = $val === '' ? null : $val;
            }
            if (array_key_exists('boundariesVerified', $technicalVerification)) {
                $techUpdate['boundaries_verified'] = (bool) $technicalVerification['boundariesVerified'];
            }
            $application->technicalData()->updateOrCreate(
                ['application_id' => $application->id],
                $techUpdate,
            );

            // Establish the official Property Master Record (`properties` table)
            $property = $this->propertyRecords->establishFromApprovedApplication(
                $application,
                $user,
                $resolvedPin,
                $resolvedArp !== '' ? $resolvedArp : null,
            );

            $application->remarks = $remarks;
            $application->verification_status = 'Verified';
            $application->reviewed_by = $user->id;
            $application->reviewed_at = now();
            $application->approved_at = now();
            $application->property_id = $property->id;

            $this->transition(
                application: $application,
                to: ApplicationStatus::Active,
                user: $user,
                expectedFrom: [ApplicationStatus::UnderReview],
                remarks: $remarks,
                updateAssessorAction: true,
                assessorAction: 'Activated',
                actionLabel: 'Approved & Issued Tax Declaration',
            );

            $freshActive = $application->fresh(['property', 'propertyDetail', 'location', 'technicalData', 'assessment.items']);
            $assessment = $freshActive->assessment;

            // If a legacy filing reached review without a pre-built appraisal, initialize one automatically
            if (! $assessment) {
                $assessment = $this->assessments->initializeOrSyncDraftFromRegistration($freshActive, $user, false);
                if ($assessment && in_array($assessment->status, ['Draft', 'Returned'], true)) {
                    $assessment = $this->assessments->submitForReview($assessment, $user, notifyAssessor: false);
                }
            }

            $issuedTd = null;
            if ($assessment) {
                $assessment->update([
                    'property_id' => $property->id,
                    'pin' => $resolvedPin,
                    'arp_number' => $resolvedArp !== '' ? $resolvedArp : $assessment->arp_number,
                ]);
                if (in_array($assessment->status, ['Draft', 'Returned'], true)) {
                    $assessment = $this->assessments->submitForReview($assessment, $user, notifyAssessor: false);
                }
                if (in_array($assessment->status, ['UnderReview', 'Approved'], true)) {
                    $issuedTd = $this->assessments->approveAndAuthorize($assessment, $user, $remarks, notifyParties: false);
                } else {
                    $issuedTd = $assessment->taxDeclaration;
                }
            }

            $tdSuffix = $issuedTd ? " and issued Tax Declaration {$issuedTd->td_number}" : '';

            $this->notifyClerk(
                $application,
                $issuedTd
                    ? "Approved & TD Issued ({$issuedTd->td_number})"
                    : "Registration Approved ({$application->intake_ref})",
                "Municipal Assessor {$user->full_name} approved {$application->intake_ref}, confirmed PIN {$resolvedPin}{$tdSuffix}.",
                'registration_approved',
            );

            if ($application->taxpayer_id) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    $issuedTd
                        ? "Property Approved & TD Issued ({$issuedTd->td_number})"
                        : "Property Declaration Approved ({$application->intake_ref})",
                    "Your property declaration {$application->intake_ref} has been approved by the Municipal Assessor (PIN: {$resolvedPin}".($issuedTd ? ", Tax Declaration: {$issuedTd->td_number}, Assessed Value: ₱".number_format((float) $issuedTd->total_assessed_value, 2) : '').').',
                    'registration_approved',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            // Archive Official Registration & TD Approval Confirmation notice
            $this->notices->generateApprovalNotice(
                $application->fresh(['property', 'propertyDetail', 'location', 'technicalData', 'assessment.taxDeclaration']),
                $user,
                $resolvedPin,
            );

            return $application->fresh();
        });
    }

    public function return(Application $application, User $user, string $reason): Application
    {
        return DB::transaction(function () use ($application, $user, $reason) {
            $fromStage1 = $application->status === ApplicationStatus::PendingAssessorReview;

            $application->remarks = $reason;
            $application->hold_reason = null;
            $application->reviewed_by = $user->id;
            $application->reviewed_at = now();
            $application->return_count = ((int) $application->return_count) + 1;
            $application->return_target = $fromStage1 ? 'taxpayer' : 'clerk';

            $this->transition(
                application: $application,
                to: ApplicationStatus::Returned,
                user: $user,
                expectedFrom: [
                    ApplicationStatus::PendingAssessorReview,
                    ApplicationStatus::UnderReview,
                    ApplicationStatus::OnHold,
                ],
                remarks: $reason,
                updateAssessorAction: true,
                assessorAction: $fromStage1 ? 'Returned to Taxpayer' : 'Returned',
                actionLabel: $fromStage1 ? 'Returned to Taxpayer' : 'Returned for Correction',
            );

            if (! $fromStage1) {
                $assessment = $application->assessment;
                if ($assessment && in_array($assessment->status, ['UnderReview', 'Approved'], true)) {
                    $this->assessments->returnToClerk($assessment, $user, $reason, notifyClerk: false);
                }
            }

            $this->notices->generateDeficiencyNotice($application, $user, $reason);

            if ($fromStage1) {
                if ($application->taxpayer_id) {
                    $this->notifications->notifyTaxpayer(
                        $application->taxpayer_id,
                        "Action Required: Corrections Requested ({$application->intake_ref})",
                        "Municipal Assessor {$user->full_name} returned your submitted documents for {$application->intake_ref}: {$reason}",
                        'registration_denied',
                        "/taxpayer/declarations/{$application->id}",
                    );
                }
            } else {
                $this->notifyClerk(
                    $application,
                    "Registration Returned for Correction ({$application->intake_ref})",
                    "Municipal Assessor {$user->full_name} returned {$application->intake_ref}: {$reason}",
                    'registration_denied',
                );

                if ($application->taxpayer_id && $application->submission_channel === 'taxpayer_portal') {
                    $this->notifications->notifyTaxpayer(
                        $application->taxpayer_id,
                        "Update: Clerk Updating Encoded Details ({$application->intake_ref})",
                        "The Municipal Assessor returned encoded details for {$application->intake_ref} to the Assessment Clerk for internal correction. No action is needed from you at this time.",
                        'info',
                        "/taxpayer/declarations/{$application->id}",
                    );
                }
            }

            return $application->fresh();
        });
    }

    public function reject(Application $application, User $user, string $reason): Application
    {
        return DB::transaction(function () use ($application, $user, $reason) {
            $fromStage1 = $application->status === ApplicationStatus::PendingAssessorReview;

            $application->remarks = $reason;
            $application->hold_reason = null;
            $application->return_target = null;
            $application->reviewed_by = $user->id;
            $application->reviewed_at = now();
            $application->rejected_at = now();
            if ($application->tax_exempt) {
                $application->exemption_claim_status = ExemptionClaimStatus::NotEstablished;
            }

            $this->transition(
                application: $application,
                to: ApplicationStatus::Rejected,
                user: $user,
                expectedFrom: [
                    ApplicationStatus::PendingAssessorReview,
                    ApplicationStatus::UnderReview,
                    ApplicationStatus::OnHold,
                ],
                remarks: $reason,
                updateAssessorAction: true,
                assessorAction: 'Rejected',
                actionLabel: 'Rejected',
            );

            if (! $fromStage1) {
                $assessment = $application->assessment;
                if ($assessment && in_array($assessment->status, ['UnderReview', 'Approved'], true)) {
                    $this->assessments->reject($assessment, $user, $reason, notifyClerk: false);
                }

                $this->notifyClerk(
                    $application,
                    "Registration Rejected ({$application->intake_ref})",
                    "Municipal Assessor {$user->full_name} rejected {$application->intake_ref}: {$reason}",
                    'registration_denied',
                );
            }

            $this->notices->generateRejectionNotice($application, $user, $reason);

            if ($application->taxpayer_id && ($fromStage1 || $application->submission_channel === 'taxpayer_portal')) {
                $this->notifications->notifyTaxpayer(
                    $application->taxpayer_id,
                    "Declaration Rejected ({$application->intake_ref})",
                    "Municipal Assessor {$user->full_name} rejected your declaration {$application->intake_ref}: {$reason}",
                    'registration_denied',
                    "/taxpayer/declarations/{$application->id}",
                );
            }

            return $application->fresh();
        });
    }

    /**
     * Validation gate for online taxpayer submission (Draft/Returned -> Pending_Intake).
     * Taxpayers select their declaration type, confirm applicant/declarant details, and
     * upload required supporting documents. Property details (title number, area, location,
     * boundaries, buildings, plants/trees) are encoded by the Assessment Clerk during intake.
     */
    private function assertReadyForTaxpayerSubmission(Application $application): void
    {
        $application->loadMissing(['taxpayer', 'propertyDetail', 'currentDocuments']);
        $errors = [];

        $tp = $application->taxpayer;
        $ownerType = $tp?->owner_type ?: 'Individual';
        if (! $tp) {
            $errors['taxpayer'] = ['Verified taxpayer profile is required.'];
        }

        $isOwnerDeclarant = (bool) ($application->is_owner_declarant ?? true);
        if ($ownerType !== 'Individual' && $isOwnerDeclarant) {
            $errors['isOwnerDeclarant'] = ["Non-individual owners ({$ownerType}) must file through an authorized natural-person declarant."];
        }
        if (! $isOwnerDeclarant) {
            if (trim((string) $application->declarant_name) === '') {
                $errors['declarantName'] = ['Representative / declarant full name is required.'];
            }
            if (trim((string) $application->declarant_address) === '') {
                $errors['declarantAddress'] = ['Representative / declarant address is required.'];
            }
            if (trim((string) $application->declarant_contact) === '') {
                $errors['declarantContact'] = ['Representative / declarant contact number is required.'];
            } elseif (! ValidPhilippineContact::isValid((string) $application->declarant_contact)) {
                $errors['declarantContact'] = ['Representative contact number must be a valid Philippine mobile or landline number (7–15 digits).'];
            }
        }

        $prop = $application->propertyDetail;
        $titleType = trim((string) ($prop?->title_type ?? ''));
        if ($titleType === '') {
            $errors['property.titleType'] = ['Please select an Ownership / Title Type (TCT, OCT, or Untitled).'];
        }
        if ($application->tax_exempt && trim((string) $application->exemption_notes) === '') {
            $errors['exemptionNotes'] = ['Please specify the basis for your tax exemption claim.'];
        }

        $missingDocs = $this->documents->missingRequired($application);
        if (count($missingDocs) > 0) {
            $errors['documents'] = ['Please upload (or replace returned) required documents: '.implode(', ', $missingDocs).'.'];
        }

        $rejectedDocs = $this->documents->rejectedDocuments($application);
        if (count($rejectedDocs) > 0) {
            $errors['documents'] = ['Please replace returned document(s) before submitting: '.implode(', ', $rejectedDocs).'.'];
        }

        if (count($errors) > 0) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Unified gate enforcing field completeness, declarant integrity, required documents
     * (rejecting Pending AND Rejected), and blocking duplicate property conflicts before Under_Review.
     */
    private function assertReadyForSubmission(Application $application): void
    {
        $application->loadMissing(['taxpayer', 'propertyDetail', 'location', 'technicalData', 'currentDocuments']);
        $errors = [];
        $checklistVersion = (int) ($application->checklist_version ?? 1);

        // 0. Pre-registration record search confirmation (BLGF v2 intake gate)
        if ($checklistVersion >= 2 && ! (bool) $application->prior_record_search_confirmed) {
            $errors['priorRecordSearchConfirmed'] = ['Please confirm that prior Property Registry and pending application records were checked before submitting.'];
        }

        // 1. Taxpayer completeness
        $tp = $application->taxpayer;
        $ownerType = 'Individual';
        if (! $tp) {
            $errors['taxpayer'] = ['Owner / taxpayer information is required before submission.'];
        } else {
            $ownerType = $tp->owner_type ?: 'Individual';
            if ($ownerType === 'Individual' && (trim((string) $tp->last_name) === '' || trim((string) $tp->first_name) === '')) {
                $errors['taxpayer.lastName'] = ['Owner first name and last name are required.'];
            } elseif ($ownerType !== 'Individual' && trim((string) $tp->corporate_name) === '') {
                $errors['taxpayer.corporateName'] = ['Organization / entity name is required.'];
            }
            if (trim((string) $tp->contact) === '') {
                $errors['taxpayer.contact'] = ['Owner contact number is required.'];
            } elseif ($checklistVersion >= 2 && ! ValidPhilippineContact::isValid((string) $tp->contact)) {
                $errors['taxpayer.contact'] = ['Owner contact number must be a valid Philippine mobile or landline number (7–15 digits).'];
            }
            if (trim((string) $tp->address) === '') {
                $errors['taxpayer.address'] = ['Owner address is required.'];
            }
        }

        // 1b. Declarant completeness when filing on behalf of owner (mandatory for non-individual owners)
        $isOwnerDeclarant = (bool) ($application->is_owner_declarant ?? true);
        if ($ownerType !== 'Individual' && $isOwnerDeclarant) {
            $errors['isOwnerDeclarant'] = ["Non-individual owners ({$ownerType}) must file through an authorized natural-person declarant."];
        }
        if (! $isOwnerDeclarant) {
            if (trim((string) $application->declarant_name) === '') {
                $errors['declarantName'] = ['Declarant / representative full name is required when not filed by the owner.'];
            }
            if (trim((string) $application->declarant_address) === '') {
                $errors['declarantAddress'] = ['Declarant / representative address is required when not filed by the owner.'];
            }
            if (trim((string) $application->declarant_contact) === '') {
                $errors['declarantContact'] = ['Declarant / representative contact number is required when not filed by the owner.'];
            } elseif ($checklistVersion >= 2 && ! ValidPhilippineContact::isValid((string) $application->declarant_contact)) {
                $errors['declarantContact'] = ['Declarant contact number must be a valid Philippine mobile or landline number (7–15 digits).'];
            }
        }

        // 2. Property completeness (Declared Actual Use is intentionally optional at registration)
        $prop = $application->propertyDetail;
        if (! $prop || (float) $prop->total_area <= 0) {
            $errors['property.totalArea'] = ['Total property area must be greater than zero.'];
        }
        if (! $prop || trim((string) $prop->land_classification) === '' || ! in_array($prop->land_classification, DocumentTypes::PROPERTY_TYPES, true)) {
            $errors['property.landClassification'] = ['A valid declared land classification is required.'];
        }
        $titleType = trim((string) ($prop?->title_type ?? ''));
        $isUntitled = strcasecmp($titleType, 'Untitled') === 0;
        if ($prop && $titleType !== '' && ! $isUntitled && trim((string) $prop->title_number) === '') {
            $errors['property.titleNumber'] = ["Title / Patent Number is required for {$titleType} properties."];
        }
        $pinValue = trim((string) ($prop?->pin ?? ''));
        if ($pinValue === '') {
            $errors['property.pin'] = ['Assign a BLGF Property Identification Number (PIN) before submitting to the Municipal Assessor.'];
        } elseif (! preg_match(ValidPinFormat::REGEX, $pinValue)) {
            $errors['property.pin'] = ['PIN must follow the numeric BLGF format (e.g., 026-20-0001-001-01 or 026-20-0001-01-01).'];
        }
        if ($prop && (bool) $prop->has_source_conflict && trim((string) $prop->source_conflict_notes) === '') {
            $errors['property.sourceConflictNotes'] = ['Provide discrepancy notes when a source-document conflict is flagged.'];
        }
        if ($application->tax_exempt && trim((string) $application->exemption_notes) === '') {
            $errors['exemptionNotes'] = ['Exemption claim legal basis and notes are required when claiming tax exemption.'];
        }

        // 3. Location completeness
        $loc = $application->location;
        $barangay = trim((string) ($loc?->barangay ?? $application->barangay));
        if ($barangay === '' || ! in_array($barangay, MagaraoBarangays::LIST, true)) {
            $errors['location.barangay'] = ['A valid Magarao barangay is required.'];
        }
        $hasStreetOrSitio = trim((string) ($loc?->street ?? '')) !== '' || trim((string) ($loc?->sitio_purok ?? '')) !== '';
        if (! $hasStreetOrSitio) {
            $errors['location.street'] = ['Provide either a Street Address or a Sitio / Purok.'];
        }

        // 3b. Adjoining boundaries completeness (BLGF FAAS requirement for v2 and all Untitled parcels)
        if ($checklistVersion >= 2 || $isUntitled) {
            $tech = $application->technicalData;
            $missingBoundaries = [];
            if (trim((string) ($tech?->north_boundary ?? '')) === '') {
                $missingBoundaries[] = 'North';
            }
            if (trim((string) ($tech?->south_boundary ?? '')) === '') {
                $missingBoundaries[] = 'South';
            }
            if (trim((string) ($tech?->east_boundary ?? '')) === '') {
                $missingBoundaries[] = 'East';
            }
            if (trim((string) ($tech?->west_boundary ?? '')) === '') {
                $missingBoundaries[] = 'West';
            }
            if (count($missingBoundaries) > 0) {
                $errors['technical.boundaries'] = ['Adjoining boundaries are required before submission. Missing: '.implode(', ', $missingBoundaries).'.'];
            }
        }

        // 3c. Tax Mapping & Ocular Inspection verification (BLGF v2 Clerk field verification gate)
        if ($checklistVersion >= 2) {
            $tech = $application->technicalData;
            if (trim((string) ($tech?->mapping_reference ?? '')) === '') {
                $errors['technical.mappingReference'] = ['Tax Map / TMCR Section Reference is required before submission.'];
            }
            if (! $tech?->ocular_inspection_date) {
                $errors['technical.ocularInspectionDate'] = ['Ocular Inspection Date is required before submission.'];
            }
            if (! (bool) ($tech?->boundaries_verified ?? false)) {
                $errors['technical.boundariesVerified'] = ['Please confirm that parcel boundaries, actual land use, and improvements were verified against the Tax Map / ocular inspection.'];
            }
        }

        // 4. Required documents uploaded AND Clerk-verified + zero rejected documents
        $missing = $this->documents->missingRequired($application);
        if (count($missing) > 0) {
            $errors['documents'] = ['Please upload (or replace rejected) required documents: '.implode(', ', $missing).'.'];
        }

        $rejectedDocs = $this->documents->rejectedDocuments($application);
        if (count($rejectedDocs) > 0 && count($missing) === 0) {
            $errors['documents'] = ['Please replace or remove rejected supporting document(s) before submitting: '.implode(', ', $rejectedDocs).'.'];
        }

        $unverified = $this->documents->unverifiedRequired($application);
        if (count($unverified) > 0 && count($missing) === 0 && count($rejectedDocs) === 0) {
            $errors['documents'] = ['Please verify all required documents during clerk intake before submitting: '.implode(', ', $unverified).'.'];
        }

        // 5. Blocking duplicate property check
        $dupCheck = $this->duplicates->checkApplication($application);
        if ($dupCheck['hasBlocking']) {
            $first = collect($dupCheck['matches'])->firstWhere('severity', 'blocking');
            $errors['duplicate'] = [$first['message'] ?? 'Duplicate property conflict detected.'];
        }

        // 6. Appraisal & Valuation draft completeness (Option B unified clerk pipeline)
        $assessment = $application->assessment()->with('items')->first();
        if (! $assessment || $assessment->items->isEmpty()) {
            $errors['assessment'] = ['Complete and save the Appraisal & Valuation draft (Step 4) before submitting the packet to the Municipal Assessor.'];
        } else {
            try {
                $this->assessments->validateReadyForSubmission($assessment);
            } catch (ValidationException $ve) {
                foreach ($ve->errors() as $key => $msgs) {
                    $errors["assessment.{$key}"] = $msgs;
                }
            }
        }

        if (count($errors) > 0) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<int, ApplicationStatus>|null  $expectedFrom
     */
    private function transition(
        Application $application,
        ApplicationStatus $to,
        User $user,
        ?array $expectedFrom = null,
        ?string $remarks = null,
        bool $updateAssessorAction = false,
        ?string $assessorAction = null,
        ?string $actionLabel = null,
    ): void {
        $from = $application->status;

        if ($expectedFrom !== null && ! in_array($from, $expectedFrom, true)) {
            throw ValidationException::withMessages([
                'status' => "Invalid transition from {$from->value} to {$to->value}.",
            ]);
        }

        $role = $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role;

        $application->status = $to;
        $application->last_action = $actionLabel ?? $this->defaultActionLabel($to);
        $application->last_actor_role = $role;

        if ($updateAssessorAction) {
            $application->last_assessor_action = $assessorAction ?? $this->defaultActionLabel($to);
        }

        if ($to !== ApplicationStatus::Draft && ! $application->submitted_at) {
            $application->submitted_at = now();
        }
        $application->save();

        ApplicationStatusHistory::create([
            'application_id' => $application->id,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'actor_id' => $user->id,
            'remarks' => $remarks,
            'created_at' => now(),
        ]);

        $this->audit->log(
            $user,
            $actionLabel ?? "Status changed to {$to->value}",
            "{$application->intake_ref}: {$from->value}",
            "{$application->intake_ref}: {$to->value}".($remarks ? " — {$remarks}" : ''),
            entityType: 'Application',
            entityId: $application->id,
            entityRef: $application->intake_ref,
            oldValues: ['status' => $from->value],
            newValues: ['status' => $to->value, 'remarks' => $remarks],
        );
    }

    private function notifyClerk(Application $application, string $title, string $message, string $type): void
    {
        $url = "/clerk/properties/{$application->id}";
        $application->loadMissing('creator');

        if (
            $application->created_by
            && $application->submission_channel !== 'taxpayer_portal'
            && $application->creator?->role === UserRole::AssessmentClerk
        ) {
            $this->notifications->notifyUser($application->created_by, $title, $message, $type, $url);
        } else {
            $this->notifications->notifyRole(UserRole::AssessmentClerk, $title, $message, $type, $url);
        }
    }

    private function defaultActionLabel(ApplicationStatus $status): string
    {
        return match ($status) {
            ApplicationStatus::Draft => 'Draft',
            ApplicationStatus::PendingAssessorReview => 'Pending Assessor Review',
            ApplicationStatus::PendingIntake => 'For Clerk Encoding',
            ApplicationStatus::UnderReview => 'Under Review',
            ApplicationStatus::OnHold => 'On Hold',
            ApplicationStatus::Returned => 'Returned',
            ApplicationStatus::Rejected => 'Rejected',
            ApplicationStatus::Active => 'Activated',
        };
    }
}
