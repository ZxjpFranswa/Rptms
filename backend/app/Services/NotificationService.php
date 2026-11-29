<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Mail\RptmsNotificationMail;
use App\Models\Setting;
use App\Models\Taxpayer;
use App\Models\TaxpayerNotification;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public function isEmailEnabled(): bool
    {
        try {
            $setting = Setting::query()->find('rptms');
            if ($setting && is_array($setting->value) && array_key_exists('emailNotifications', $setting->value)) {
                return (bool) $setting->value['emailNotifications'];
            }
        } catch (\Throwable $e) {
            Log::debug("Unable to read emailNotifications setting: {$e->getMessage()}");
        }

        return true;
    }

    /**
     * Dispatch a branded RPTMS email directly when email notifications are enabled.
     */
    public function notifyEmailDirect(?string $email, string $title, string $message, ?string $actionUrl = null): bool
    {
        $recipient = trim((string) $email);
        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (! $this->isEmailEnabled()) {
            return false;
        }

        try {
            $officeLabel = "Municipal Assessor's Office — Municipality of Magarao";
            $setting = Setting::query()->find('rptms');
            if ($setting && is_array($setting->value)) {
                $office = trim((string) ($setting->value['officeName'] ?? ''));
                $muni = trim((string) ($setting->value['municipalityName'] ?? ''));
                if ($office !== '' && $muni !== '') {
                    $officeLabel = "{$office} — {$muni}";
                }
            }

            Mail::to($recipient)->send(new RptmsNotificationMail(
                headline: $title,
                bodyMessage: $message,
                actionUrl: $actionUrl,
                officeName: $officeLabel,
            ));

            return true;
        } catch (\Throwable $e) {
            Log::warning("Failed to dispatch RPTMS email to {$recipient}: {$e->getMessage()}");

            return false;
        }
    }
    /**
     * Send a notification to a specific user by ID or User model.
     */
    public function notifyUser(User|string|null $user, string $title, string $message, string $type = 'info', ?string $actionUrl = null): ?UserNotification
    {
        if (! $user) {
            return null;
        }

        $userId = $user instanceof User ? $user->id : $user;

        try {
            return UserNotification::create([
                'user_id' => $userId,
                'title' => $title,
                'message' => $message,
                'type' => $type,
                'action_url' => $actionUrl,
                'is_read' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Failed to create user notification for user {$userId}: {$e->getMessage()}");

            return null;
        }
    }

    /**
     * Send a notification to all active users with a specific role.
     */
    public function notifyRole(UserRole|string $role, string $title, string $message, string $type = 'info', ?string $actionUrl = null): array
    {
        $roleValue = $role instanceof UserRole ? $role->value : (string) $role;

        $users = User::query()
            ->where('role', $roleValue)
            ->where('status', UserStatus::Active->value)
            ->get();

        $created = [];
        foreach ($users as $user) {
            $notif = $this->notifyUser($user, $title, $message, $type, $actionUrl);
            if ($notif) {
                $created[] = $notif;
            }
        }

        return $created;
    }

    /**
     * Send a notification to a taxpayer (in-app + automated email when enabled),
     * and to the taxpayer's linked portal user account if active.
     */
    public function notifyTaxpayer(?string $taxpayerId, string $title, string $message, string $type = 'info', ?string $actionUrl = null): void
    {
        if (! $taxpayerId) {
            return;
        }

        $taxpayer = Taxpayer::find($taxpayerId);
        $user = User::query()
            ->where('taxpayer_id', $taxpayerId)
            ->where('status', UserStatus::Active->value)
            ->first();

        $recipientEmail = trim((string) ($taxpayer?->email ?: $user?->email ?: ''));
        $emailSent = $this->notifyEmailDirect(
            $recipientEmail !== '' ? $recipientEmail : null,
            $title,
            $message,
            $actionUrl ?? '/taxpayer/portal',
        );

        try {
            TaxpayerNotification::create([
                'taxpayer_id' => $taxpayerId,
                'channel' => $emailSent ? 'in-app+email' : 'in-app',
                'recipient_email' => $recipientEmail !== '' ? $recipientEmail : null,
                'subject' => $title,
                'message' => $message,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Failed to create TaxpayerNotification: {$e->getMessage()}");
        }

        if ($user) {
            $this->notifyUser($user, $title, $message, $type, $actionUrl ?? '/taxpayer/portal');
        }
    }

    /**
     * Preserved for backward compatibility with NotificationController without injecting fake demo records.
     */
    public function seedContextualAlerts(User $user): void
    {
        // Intentionally disabled: notifications are generated from real system workflow events.
    }
}
