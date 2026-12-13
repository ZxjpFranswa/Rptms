<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\BillingRateVersion;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingSettingsService
{
    private const KEY = 'billing';

    public function all(): array
    {
        $setting = Setting::query()->find(self::KEY);
        $config = array_merge($this->defaults(), $setting?->value ?? []);
        $versions = BillingRateVersion::query()
            ->with('changer:id,full_name')
            ->orderByDesc('effective_year')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        if ($versions->isNotEmpty()) {
            $config['changeHistory'] = $versions->map(fn (BillingRateVersion $version) => $this->toHistoryEntry($version))->all();
        }

        $config['effectiveTaxYear'] = (int) ($config['effectiveTaxYear'] ?? now()->year);

        return $config;
    }

    public function update(array $payload, ?User $user = null): array
    {
        $current = $this->all();
        $history = $current['changeHistory'] ?? [];
        $effectiveYear = (int) ($payload['effectiveTaxYear'] ?? $current['effectiveTaxYear'] ?? now()->year);

        if ($effectiveYear < now()->year) {
            throw ValidationException::withMessages([
                'effectiveTaxYear' => 'Billing rate changes can only take effect in the current or a future tax year.',
            ]);
        }

        $hasRateChange = (isset($payload['basicRatePct']) && (float) $payload['basicRatePct'] !== (float) ($current['basicRatePct'] ?? 0))
            || (isset($payload['sefRatePct']) && (float) $payload['sefRatePct'] !== (float) ($current['sefRatePct'] ?? 0))
            || (isset($payload['monthlyPenaltyPct']) && (float) $payload['monthlyPenaltyPct'] !== (float) ($current['monthlyPenaltyPct'] ?? 0))
            || (isset($payload['maxPenaltyMonths']) && (int) $payload['maxPenaltyMonths'] !== (int) ($current['maxPenaltyMonths'] ?? 0))
            || (isset($payload['advanceDiscountPct']) && (float) $payload['advanceDiscountPct'] !== (float) ($current['advanceDiscountPct'] ?? 0))
            || (isset($payload['promptDiscountPct']) && (float) $payload['promptDiscountPct'] !== (float) ($current['promptDiscountPct'] ?? 0))
            || ! empty($payload['billOrOrdinanceName'])
            || ! empty($payload['changeNote']);

        $changedAt = $payload['changedAt'] ?? now()->toDateString();
        $billName = ! empty($payload['billOrOrdinanceName']) ? $payload['billOrOrdinanceName'] : ($current['billOrOrdinanceName'] ?? 'Municipal Ordinance');
        $note = $payload['changeNote'] ?? ($current['changeNote'] ?? '');
        $changedBy = $user?->full_name ?? ($user?->username ?? 'Administrator');

        if ($hasRateChange) {
            array_unshift($history, [
                'billOrOrdinanceName' => $billName,
                'changeNote' => $note,
                'changedAt' => $changedAt,
                'changedBy' => $changedBy,
                'basicRatePct' => $payload['basicRatePct'] ?? ($current['basicRatePct'] ?? 1.0),
                'sefRatePct' => $payload['sefRatePct'] ?? ($current['sefRatePct'] ?? 1.0),
                'monthlyPenaltyPct' => $payload['monthlyPenaltyPct'] ?? ($current['monthlyPenaltyPct'] ?? 2.0),
                'maxPenaltyMonths' => $payload['maxPenaltyMonths'] ?? ($current['maxPenaltyMonths'] ?? 36),
                'advanceDiscountPct' => $payload['advanceDiscountPct'] ?? ($current['advanceDiscountPct'] ?? 20.0),
                'promptDiscountPct' => $payload['promptDiscountPct'] ?? ($current['promptDiscountPct'] ?? 10.0),
                'recordedAt' => now()->toIso8601String(),
            ]);

            $history = array_slice($history, 0, 20);
        }

        $payload['changeHistory'] = $history;
        $payload['billOrOrdinanceName'] = $billName;
        $payload['changeNote'] = $note;
        $payload['changedAt'] = $changedAt;
        $payload['changedBy'] = $changedBy;
        $payload['effectiveTaxYear'] = $effectiveYear;

        $merged = array_merge($current, $payload);
        DB::transaction(function () use ($merged, $effectiveYear, $hasRateChange, $user) {
            Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $merged]);

            if ($hasRateChange) {
                BillingRateVersion::query()->create([
                    'effective_year' => $effectiveYear,
                    'basic_rate_pct' => (float) $merged['basicRatePct'],
                    'sef_rate_pct' => (float) $merged['sefRatePct'],
                    'monthly_penalty_pct' => (float) $merged['monthlyPenaltyPct'],
                    'max_penalty_months' => (int) $merged['maxPenaltyMonths'],
                    'advance_discount_pct' => (float) $merged['advanceDiscountPct'],
                    'prompt_discount_pct' => (float) $merged['promptDiscountPct'],
                    'ordinance_name' => $merged['billOrOrdinanceName'] ?? null,
                    'change_note' => $merged['changeNote'] ?? null,
                    'status' => $effectiveYear > now()->year ? 'Scheduled' : 'Active',
                    'changed_by' => $user?->id,
                    'applied_at' => $effectiveYear <= now()->year ? now() : null,
                ]);
            }
        });

        $merged['changeHistory'] = BillingRateVersion::query()
            ->with('changer:id,full_name')
            ->orderByDesc('effective_year')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (BillingRateVersion $version) => $this->toHistoryEntry($version))
            ->all();

        return $merged;
    }

    public function forTaxYear(int $year): array
    {
        $version = $this->versionForTaxYear($year);

        if (! $version) {
            return $this->all();
        }

        return array_merge($this->all(), [
            'effectiveTaxYear' => (int) $version->effective_year,
            'basicRatePct' => (float) $version->basic_rate_pct,
            'sefRatePct' => (float) $version->sef_rate_pct,
            'monthlyPenaltyPct' => (float) $version->monthly_penalty_pct,
            'maxPenaltyMonths' => (int) $version->max_penalty_months,
            'advanceDiscountPct' => (float) $version->advance_discount_pct,
            'promptDiscountPct' => (float) $version->prompt_discount_pct,
            'billOrOrdinanceName' => $version->ordinance_name,
            'changeNote' => $version->change_note,
        ]);
    }

    /**
     * Resolve appraisal rates without ever borrowing a rate version from a later tax year.
     */
    public function forAppraisalTaxYear(int $year): array
    {
        $version = BillingRateVersion::query()
            ->where('effective_year', '<=', $year)
            ->orderByDesc('effective_year')
            ->orderByDesc('created_at')
            ->first();

        if (! $version) {
            $settings = $this->all();
            $firstVersionYear = BillingRateVersion::query()->min('effective_year');
            $firstConfiguredYear = (int) ($settings['effectiveTaxYear'] ?? now()->year);
            $earliestKnownYear = $firstVersionYear === null
                ? $firstConfiguredYear
                : min((int) $firstVersionYear, $firstConfiguredYear);

            if ($year < $earliestKnownYear) {
                throw ValidationException::withMessages([
                    'effective_year' => "No rate history is available for appraisal tax year {$year}. Add the applicable historical rate before calculating this appraisal.",
                ]);
            }

            return array_merge($settings, [
                'effectiveTaxYear' => $year,
                'rateVersionEffectiveYear' => null,
                'rateVersionStatus' => 'Configured default',
            ]);
        }

        return array_merge($this->all(), [
            'effectiveTaxYear' => $year,
            'rateVersionEffectiveYear' => (int) $version->effective_year,
            'rateVersionStatus' => (int) $version->effective_year < now()->year
                ? 'Historical'
                : ((int) $version->effective_year > now()->year ? 'Scheduled' : 'Active'),
            'basicRatePct' => (float) $version->basic_rate_pct,
            'sefRatePct' => (float) $version->sef_rate_pct,
            'monthlyPenaltyPct' => (float) $version->monthly_penalty_pct,
            'maxPenaltyMonths' => (int) $version->max_penalty_months,
            'advanceDiscountPct' => (float) $version->advance_discount_pct,
            'promptDiscountPct' => (float) $version->prompt_discount_pct,
            'billOrOrdinanceName' => $version->ordinance_name,
            'changeNote' => $version->change_note,
        ]);
    }

    public function versionForTaxYear(int $year): ?BillingRateVersion
    {
        $version = BillingRateVersion::query()
            ->where('effective_year', '<=', $year)
            ->orderByDesc('effective_year')
            ->orderByDesc('created_at')
            ->first();

        return $version ?? BillingRateVersion::query()
            ->orderBy('effective_year')
            ->orderBy('created_at')
            ->first();
    }

    private function toHistoryEntry(BillingRateVersion $version): array
    {
        $status = (int) $version->effective_year < now()->year
            ? 'Historical'
            : ((int) $version->effective_year > now()->year ? 'Scheduled' : 'Active');

        return [
            'effectiveTaxYear' => (int) $version->effective_year,
            'basicRatePct' => (float) $version->basic_rate_pct,
            'sefRatePct' => (float) $version->sef_rate_pct,
            'monthlyPenaltyPct' => (float) $version->monthly_penalty_pct,
            'maxPenaltyMonths' => (int) $version->max_penalty_months,
            'advanceDiscountPct' => (float) $version->advance_discount_pct,
            'promptDiscountPct' => (float) $version->prompt_discount_pct,
            'billOrOrdinanceName' => $version->ordinance_name,
            'changeNote' => $version->change_note,
            'status' => $status,
            'changedBy' => $version->changer?->full_name,
            'changedAt' => $version->created_at?->toDateString(),
        ];
    }

    public function defaults(): array
    {
        return [
            'basicRatePct' => 1.0,
            'sefRatePct' => 1.0,
            'monthlyPenaltyPct' => 2.0,
            'maxPenaltyMonths' => 36, // capped at 72%
            'advanceDiscountPct' => 20.0,
            'promptDiscountPct' => 10.0,
            'quarterDueDates' => [
                ['quarter' => 1, 'month' => 1, 'day' => 20],
                ['quarter' => 2, 'month' => 4, 'day' => 20],
                ['quarter' => 3, 'month' => 7, 'day' => 20],
                ['quarter' => 4, 'month' => 10, 'day' => 20],
            ],
            'orPrefix' => 'OR',
            'soaPrefix' => 'SOA',
            'billPrefix' => 'BILL',
            'partialMonthCountsFull' => true,
            'billOrOrdinanceName' => 'Local Government Code of 1991 (R.A. 7160)',
            'changeNote' => 'Statutory basic RPT & SEF rates established pursuant to RA 7160 Sections 233 and 235.',
            'changedAt' => '2026-01-01',
            'effectiveTaxYear' => (int) now()->year,
            'changedBy' => 'Municipal Assessor / Sangguniang Bayan',
            'changeHistory' => [],
        ];
    }

    public function getDueDate(int $year, int $quarter): string
    {
        $configs = Arr::get($this->all(), 'quarterDueDates', []);
        $found = collect($configs)->firstWhere('quarter', $quarter);
        $month = $found['month'] ?? ($quarter * 3);
        $day = $found['day'] ?? 20;

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
