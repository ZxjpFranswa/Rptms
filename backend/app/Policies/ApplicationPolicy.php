<?php

namespace App\Policies;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    public function view(User $user, Application $application): bool
    {
        if ($user->role === UserRole::Taxpayer) {
            return (bool) $user->taxpayer_id && $application->taxpayer_id === $user->taxpayer_id;
        }

        if ($application->isUnsubmittedTaxpayerDraft()) {
            return false;
        }

        return in_array($user->role, [
            UserRole::AssessmentClerk,
            UserRole::MunicipalAssessor,
            UserRole::Administrator,
        ], true);
    }

    public function update(User $user, Application $application): bool
    {
        if ($user->role !== UserRole::AssessmentClerk || $application->isUnsubmittedTaxpayerDraft()) {
            return false;
        }

        if ($application->status === ApplicationStatus::Returned) {
            return $application->return_target !== 'taxpayer';
        }

        return in_array($application->status, [
            ApplicationStatus::Draft,
            ApplicationStatus::PendingIntake,
        ], true);
    }

    public function updateAsTaxpayer(User $user, Application $application): bool
    {
        if (
            $user->role !== UserRole::Taxpayer
            || ! $user->taxpayer_id
            || $application->taxpayer_id !== $user->taxpayer_id
        ) {
            return false;
        }

        if ($application->status === ApplicationStatus::Draft) {
            return true;
        }

        if ($application->status === ApplicationStatus::Returned) {
            return $application->return_target !== 'clerk';
        }

        return false;
    }

    public function delete(User $user, Application $application): bool
    {
        return $user->role === UserRole::AssessmentClerk
            && $application->status === ApplicationStatus::Draft
            && ! $application->isUnsubmittedTaxpayerDraft();
    }

    public function deleteAsTaxpayer(User $user, Application $application): bool
    {
        return $user->role === UserRole::Taxpayer
            && (bool) $user->taxpayer_id
            && $application->taxpayer_id === $user->taxpayer_id
            && $application->status === ApplicationStatus::Draft
            && ($application->submission_channel === 'taxpayer_portal');
    }

    public function review(User $user): bool
    {
        return $user->role === UserRole::MunicipalAssessor;
    }

    public function verifyDocument(User $user, Application $application): bool
    {
        if ($application->isUnsubmittedTaxpayerDraft()) {
            return false;
        }

        if ($user->role === UserRole::AssessmentClerk) {
            if ($application->status === ApplicationStatus::Returned) {
                return $application->return_target !== 'taxpayer';
            }

            return in_array($application->status, [
                ApplicationStatus::Draft,
                ApplicationStatus::PendingIntake,
            ], true);
        }

        if ($user->role === UserRole::MunicipalAssessor) {
            return in_array($application->status, [
                ApplicationStatus::PendingAssessorReview,
                ApplicationStatus::UnderReview,
                ApplicationStatus::OnHold,
            ], true);
        }

        return false;
    }

    public function flagDocumentDuringIntake(User $user, Application $application): bool
    {
        return $this->verifyDocument($user, $application);
    }
}
