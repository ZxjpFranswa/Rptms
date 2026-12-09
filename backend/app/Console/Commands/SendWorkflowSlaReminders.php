<?php

namespace App\Console\Commands;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\UserNotification;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendWorkflowSlaReminders extends Command
{
    protected $signature = 'workflow:send-sla-reminders
        {--intake-days=3 : Days before alerting Clerks about aging Pending_Intake filings}
        {--returned-days=5 : Days before reminding Taxpayers about uncorrected Returned filings}
        {--review-days=5 : Days before alerting Assessors about aging Under_Review filings}';

    protected $description = 'Send automated daily SLA aging reminders for Pending Intake, Returned, and Under Review property registrations';

    public function handle(NotificationService $notifications): int
    {
        $intakeDays = max(1, (int) $this->option('intake-days'));
        $returnedDays = max(1, (int) $this->option('returned-days'));
        $reviewDays = max(1, (int) $this->option('review-days'));

        $todayStart = now()->startOfDay();
        $counts = [
            'assessor_docs' => 0,
            'intake' => 0,
            'returned' => 0,
            'review' => 0,
        ];

        // 0. Aging Pending_Assessor_Review online submissions -> alert Municipal Assessors
        $agingAssessorDocs = Application::query()
            ->where('status', ApplicationStatus::PendingAssessorReview->value)
            ->where(function ($q) use ($intakeDays) {
                $cutoff = now()->subDays($intakeDays);
                $q->where('taxpayer_submitted_at', '<=', $cutoff)
                    ->orWhere(function ($sub) use ($cutoff) {
                        $sub->whereNull('taxpayer_submitted_at')->where('updated_at', '<=', $cutoff);
                    });
            })
            ->get();

        foreach ($agingAssessorDocs as $app) {
            $title = "SLA Reminder: Document Review Pending ({$app->intake_ref})";
            if ($this->alreadyNotifiedToday($title)) {
                continue;
            }

            $notifications->notifyRole(
                UserRole::MunicipalAssessor,
                $title,
                "Taxpayer declaration {$app->intake_ref} ({$app->taxpayer_name}) has been awaiting Municipal Assessor document review for over {$intakeDays} day(s).",
                'sla_reminder',
                "/assessor/review/{$app->id}",
            );
            $counts['assessor_docs']++;
        }

        // 1. Aging Pending_Intake (Assessor-approved, awaiting Clerk encoding) -> alert Assessment Clerks
        $agingIntake = Application::query()
            ->where('status', ApplicationStatus::PendingIntake->value)
            ->where(function ($q) use ($intakeDays) {
                $cutoff = now()->subDays($intakeDays);
                $q->where('docs_approved_at', '<=', $cutoff)
                    ->orWhere(function ($sub) use ($cutoff) {
                        $sub->whereNull('docs_approved_at')
                            ->where(function ($sub2) use ($cutoff) {
                                $sub2->where('taxpayer_submitted_at', '<=', $cutoff)
                                    ->orWhere(function ($sub3) use ($cutoff) {
                                        $sub3->whereNull('taxpayer_submitted_at')->where('updated_at', '<=', $cutoff);
                                    });
                            });
                    });
            })
            ->get();

        foreach ($agingIntake as $app) {
            $title = "SLA Reminder: Encoding Pending ({$app->intake_ref})";
            if ($this->alreadyNotifiedToday($title)) {
                continue;
            }

            $notifications->notifyRole(
                UserRole::AssessmentClerk,
                $title,
                "Assessor-approved declaration {$app->intake_ref} ({$app->taxpayer_name}) has been awaiting clerk encoding and appraisal for over {$intakeDays} day(s).",
                'sla_reminder',
                "/clerk/properties/{$app->id}",
            );
            $counts['intake']++;
        }

        // 2. Aging Returned declarations targeted at Taxpayer -> remind Taxpayer (in-app + email)
        $agingReturned = Application::query()
            ->where('status', ApplicationStatus::Returned->value)
            ->where(function ($q) {
                $q->whereNull('return_target')->orWhere('return_target', '!=', 'clerk');
            })
            ->where('updated_at', '<=', now()->subDays($returnedDays))
            ->whereNotNull('taxpayer_id')
            ->get();

        foreach ($agingReturned as $app) {
            $title = "Reminder: Corrections Still Pending ({$app->intake_ref})";
            if ($this->alreadyNotifiedToday($title)) {
                continue;
            }

            $notifications->notifyTaxpayer(
                $app->taxpayer_id,
                $title,
                "Your returned property declaration {$app->intake_ref} has been waiting for corrections for over {$returnedDays} day(s). Please upload any flagged documents and resubmit.",
                'sla_reminder',
                "/taxpayer/declarations/{$app->id}",
            );
            $counts['returned']++;
        }

        // 3. Aging Under_Review applications -> alert Municipal Assessors
        $agingReview = Application::query()
            ->where('status', ApplicationStatus::UnderReview->value)
            ->where('updated_at', '<=', now()->subDays($reviewDays))
            ->get();

        foreach ($agingReview as $app) {
            $title = "SLA Reminder: Review Pending ({$app->intake_ref})";
            if ($this->alreadyNotifiedToday($title)) {
                continue;
            }

            $notifications->notifyRole(
                UserRole::MunicipalAssessor,
                $title,
                "Property registration {$app->intake_ref} ({$app->taxpayer_name}, {$app->barangay}) has been under review for over {$reviewDays} day(s).",
                'sla_reminder',
                "/assessor/review/{$app->id}",
            );
            $counts['review']++;
        }

        $this->info(sprintf(
            'SLA reminders dispatched: %d pending-assessor-review, %d pending-intake, %d returned-taxpayer, %d under-review.',
            $counts['assessor_docs'],
            $counts['intake'],
            $counts['returned'],
            $counts['review'],
        ));

        return self::SUCCESS;
    }

    private function alreadyNotifiedToday(string $title): bool
    {
        return UserNotification::query()
            ->where('title', $title)
            ->where('created_at', '>=', now()->startOfDay())
            ->exists();
    }
}
