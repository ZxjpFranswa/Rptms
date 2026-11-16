<?php

namespace App\Services;

use App\Enums\BillStatus;
use App\Enums\SoaStatus;
use App\Models\BillingSequence;
use App\Models\StatementOfAccount;
use App\Models\TaxBill;
use App\Models\TaxBillInstallment;
use App\Models\TaxDeclaration;
use App\Models\TaxpayerNotification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function __construct(
        private readonly BillingSettingsService $settings,
        private readonly TaxComputationService $calculator,
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Generate an annual tax bill with 4 installments for a given Tax Declaration.
     */
    public function generateBill(TaxDeclaration $td, int $taxableYear, ?User $user): TaxBill
    {
        $startYear = (int) ($td->assessment?->effective_year ?? ($td->effectivity_date ? Carbon::parse($td->effectivity_date)->year : Carbon::parse($td->created_at)->year));
        if ($taxableYear < $startYear) {
            throw ValidationException::withMessages([
                'taxable_year' => "Cannot generate tax bill for Year {$taxableYear}. Property with Tax Declaration {$td->td_number} only became effective in Year {$startYear}.",
            ]);
        }

        $existing = TaxBill::query()
            ->where('tax_declaration_id', $td->id)
            ->where('taxable_year', $taxableYear)
            ->first();

        if ($existing) {
            if ($existing->status === BillStatus::Unpaid && (float) $existing->assessed_value !== (float) $td->total_assessed_value) {
                return DB::transaction(function () use ($existing, $td, $taxableYear) {
                    $config = $this->settings->all();
                    $basicRate = (float) $config['basicRatePct'];
                    $sefRate = (float) $config['sefRatePct'];

                    $computed = $this->calculator->computeAnnualTax(
                        (float) $td->total_assessed_value,
                        $basicRate,
                        $sefRate
                    );

                    $existing->update([
                        'assessed_value' => $computed['assessed_value'],
                        'basic_rate_pct' => $computed['basic_rate_pct'],
                        'sef_rate_pct' => $computed['sef_rate_pct'],
                        'basic_tax' => $computed['basic_tax'],
                        'sef_tax' => $computed['sef_tax'],
                        'total_tax' => $computed['total_tax'],
                    ]);

                    $installments = $this->calculator->splitInstallments(
                        $computed['basic_tax'],
                        $computed['sef_tax'],
                        $taxableYear,
                        $this->settings
                    );

                    foreach ($installments as $inst) {
                        $existing->installments()
                            ->where('quarter', $inst['quarter'])
                            ->update([
                                'due_date' => $inst['due_date'],
                                'basic_due' => $inst['basic_due'],
                                'sef_due' => $inst['sef_due'],
                                'total_due' => $inst['total_due'],
                            ]);
                    }

                    return $existing->fresh(['installments']);
                });
            }

            return $existing->load('installments');
        }

        return DB::transaction(function () use ($td, $taxableYear, $user) {
            $config = $this->settings->all();
            $basicRate = (float) $config['basicRatePct'];
            $sefRate = (float) $config['sefRatePct'];

            $computed = $this->calculator->computeAnnualTax(
                (float) $td->total_assessed_value,
                $basicRate,
                $sefRate
            );

            $billKey = sprintf('BILL-%d', $taxableYear);
            $billNo = BillingSequence::nextNumber($billKey, '%s-%05d');

            $app = $td->assessment?->application;
            $taxpayer = $app?->taxpayer;

            /** @var TaxBill $bill */
            $bill = TaxBill::create([
                'bill_no' => $billNo,
                'tax_declaration_id' => $td->id,
                'assessment_id' => $td->assessment_id,
                'taxpayer_id' => $taxpayer?->id,
                'owner_name' => $td->owner_name,
                'pin' => $app?->propertyDetail?->pin ?? $td->assessment?->pin,
                'arp_number' => $app?->propertyDetail?->arp_number ?? $td->assessment?->arp_number,
                'td_number' => $td->td_number,
                'barangay' => $td->barangay,
                'taxable_year' => $taxableYear,
                'assessed_value' => $computed['assessed_value'],
                'basic_rate_pct' => $computed['basic_rate_pct'],
                'sef_rate_pct' => $computed['sef_rate_pct'],
                'basic_tax' => $computed['basic_tax'],
                'sef_tax' => $computed['sef_tax'],
                'total_tax' => $computed['total_tax'],
                'status' => BillStatus::Unpaid,
                'generated_by' => $user?->id,
            ]);

            // Create 4 installments
            $installments = $this->calculator->splitInstallments(
                $computed['basic_tax'],
                $computed['sef_tax'],
                $taxableYear,
                $this->settings
            );

            foreach ($installments as $inst) {
                $bill->installments()->create([
                    'quarter' => $inst['quarter'],
                    'due_date' => $inst['due_date'],
                    'basic_due' => $inst['basic_due'],
                    'sef_due' => $inst['sef_due'],
                    'total_due' => $inst['total_due'],
                    'status' => BillStatus::Unpaid,
                ]);
            }

            $this->audit->log($user, 'Generated Tax Bill', '-', $bill->bill_no);

            // Notify Taxpayer of newly generated annual bill
            $this->notifications->notifyTaxpayer(
                $taxpayer?->id,
                "New Property Tax Bill Generated ({$taxableYear})",
                "Annual real property tax bill {$bill->bill_no} for Year {$taxableYear} on TD {$td->td_number} has been assessed. Total annual tax: PHP " . number_format($computed['total_tax'], 2),
                'bill_generated',
                '/taxpayer/portal'
            );

            // Notify Revenue Clerks of newly generated annual bill
            $this->notifications->notifyRole(
                \App\Enums\UserRole::RevenueClerk,
                "New Annual Tax Bill Generated ({$taxableYear})",
                "Tax Bill {$bill->bill_no} automatically generated for {$td->owner_name} (TD {$td->td_number}, Brgy. {$td->barangay}). Assessed Tax: PHP " . number_format($computed['total_tax'], 2),
                'bill_generated',
                '/revenue/bills'
            );

            return $bill->fresh(['installments']);
        });
    }

    /**
     * Generate bills for all effective years up to the current year.
     */
    public function generateBillsForTaxDeclaration(TaxDeclaration $td, User $user, ?int $upToYear = null): array
    {
        $startYear = (int) ($td->assessment?->effective_year ?? ($td->effectivity_date ? Carbon::parse($td->effectivity_date)->year : Carbon::parse($td->created_at)->year));
        $endYear = $upToYear ?? (int) date('Y');

        if ($endYear < $startYear) {
            return [];
        }

        $bills = [];
        for ($y = $startYear; $y <= $endYear; $y++) {
            $bills[] = $this->generateBill($td, $y, $user);
        }

        return $bills;
    }

    public function previewQuarterlySoaBatch(Carbon $asOfDate): array
    {
        return $this->quarterlySoaBatchPlan($asOfDate)['summary'];
    }

    public function generateQuarterlySoaBatch(User $user, Carbon $asOfDate): array
    {
        $plan = $this->quarterlySoaBatchPlan($asOfDate);
        $summary = $plan['summary'] + [
            'generated_count' => 0,
            'pending_approval_count' => 0,
        ];

        foreach ($plan['eligible'] as $td) {
            $result = $this->generateQuarterlySoaForDeclaration(
                $td,
                $user,
                $asOfDate,
                $summary['taxable_year'],
                $summary['quarter'],
            );

            if ($result['status'] === 'active_soa') {
                $summary['skipped_active_soa_count']++;

                continue;
            }

            if ($result['status'] === 'already_generated') {
                $summary['skipped_already_generated_count']++;

                continue;
            }

            $summary['generated_count']++;
            if ($result['soa']->status === SoaStatus::PendingApproval) {
                $summary['pending_approval_count']++;
            }
        }

        return $summary;
    }

    private function quarterlySoaBatchPlan(Carbon $asOfDate): array
    {
        $taxableYear = (int) $asOfDate->year;
        $quarter = (int) ceil($asOfDate->month / 3);
        $summary = [
            'as_of_date' => $asOfDate->toDateString(),
            'taxable_year' => $taxableYear,
            'quarter' => $quarter,
            'eligible_count' => 0,
            'missing_bill_count' => 0,
            'skipped_active_soa_count' => 0,
            'skipped_already_generated_count' => 0,
            'skipped_no_balance_count' => 0,
        ];
        $eligible = [];

        $declarations = TaxDeclaration::query()
            ->where('status', 'Active')
            ->where('total_assessed_value', '>', 0)
            ->whereHas('assessment', fn ($query) => $query->where('taxability_status', '!=', 'Exempt'))
            ->with([
                'assessment',
                'taxBills.installments',
                'statementsOfAccount' => fn ($query) => $query
                    ->select('id', 'tax_declaration_id', 'status', 'batch_tax_year', 'batch_quarter')
                    ->where(fn ($query) => $query
                        ->where(fn ($query) => $query
                            ->where('batch_tax_year', $taxableYear)
                            ->where('batch_quarter', $quarter))
                        ->orWhereIn('status', [SoaStatus::Issued->value, SoaStatus::PendingApproval->value])),
            ])
            ->get();

        foreach ($declarations as $td) {
            $hasBatchSoa = $td->statementsOfAccount->contains(
                fn (StatementOfAccount $soa) => $soa->batch_tax_year === $taxableYear
                    && $soa->batch_quarter === $quarter,
            );
            if ($hasBatchSoa) {
                $summary['skipped_already_generated_count']++;

                continue;
            }

            $hasActiveSoa = $td->statementsOfAccount->contains(
                fn (StatementOfAccount $soa) => in_array(
                    $soa->status,
                    [SoaStatus::Issued, SoaStatus::PendingApproval],
                    true,
                ),
            );
            if ($hasActiveSoa) {
                $summary['skipped_active_soa_count']++;

                continue;
            }

            $startYear = (int) ($td->assessment?->effective_year
                ?? ($td->effectivity_date ? Carbon::parse($td->effectivity_date)->year : Carbon::parse($td->created_at)->year));
            $billsByYear = $td->taxBills->keyBy(fn (TaxBill $bill) => (int) $bill->taxable_year);
            $hasMissingBills = false;

            for ($year = $startYear; $year <= $taxableYear; $year++) {
                if (! $billsByYear->has($year)) {
                    $hasMissingBills = true;
                    break;
                }
            }

            $hasOutstandingBalance = false;
            foreach ($td->taxBills as $bill) {
                $billYear = (int) $bill->taxable_year;
                if ($billYear < $startYear || $billYear > $taxableYear) {
                    continue;
                }

                foreach ($bill->installments as $installment) {
                    if ($billYear === $taxableYear && (int) $installment->quarter > $quarter) {
                        continue;
                    }
                    if (
                        in_array($installment->status, [BillStatus::Unpaid, BillStatus::Partial], true)
                        && $installment->principal_balance > 0.001
                    ) {
                        $hasOutstandingBalance = true;
                        break 2;
                    }
                }
            }

            if (! $hasMissingBills && ! $hasOutstandingBalance) {
                $summary['skipped_no_balance_count']++;

                continue;
            }

            $eligible[] = $td;
            $summary['eligible_count']++;
            if ($hasMissingBills) {
                $summary['missing_bill_count']++;
            }
        }

        return ['summary' => $summary, 'eligible' => $eligible];
    }

    private function generateQuarterlySoaForDeclaration(
        TaxDeclaration $td,
        User $user,
        Carbon $asOfDate,
        int $taxableYear,
        int $quarter,
    ): array {
        return DB::transaction(function () use ($td, $user, $asOfDate, $taxableYear, $quarter) {
            $lockedTd = TaxDeclaration::query()->lockForUpdate()->findOrFail($td->id);

            $existingBatchSoa = $lockedTd->statementsOfAccount()
                ->where('batch_tax_year', $taxableYear)
                ->where('batch_quarter', $quarter)
                ->first();
            if ($existingBatchSoa) {
                return ['status' => 'already_generated'];
            }

            $activeSoa = $lockedTd->statementsOfAccount()
                ->whereIn('status', [SoaStatus::PendingApproval->value, SoaStatus::Issued->value])
                ->first();
            if ($activeSoa) {
                return ['status' => 'active_soa'];
            }

            $soa = $this->generateStatementOfAccount($lockedTd, $user, [
                'as_of_date' => $asOfDate->toDateString(),
                'valid_until' => $asOfDate->copy()->endOfQuarter()->toDateString(),
                'remarks' => "Quarterly billing batch for {$taxableYear} Q{$quarter}",
                'batch_tax_year' => $taxableYear,
                'batch_quarter' => $quarter,
            ]);

            return ['status' => 'generated', 'soa' => $soa];
        });
    }

    /**
     * Generate a Statement of Account (SOA) for a property.
     * If there are overdue penalties, status is PendingApproval for Treasurer review.
     * Otherwise, status is Issued directly.
     * Only charges for years the taxpayer has not paid and prevents charging for years prior to entry into system.
     */
    public function generateStatementOfAccount(
        TaxDeclaration $td,
        User $user,
        array $options = []
    ): StatementOfAccount {
        $startYear = (int) ($td->assessment?->effective_year ?? ($td->effectivity_date ? Carbon::parse($td->effectivity_date)->year : Carbon::parse($td->created_at)->year));

        $asOfDate = Arr::get($options, 'as_of_date', now()->toDateString());
        $asOfCarbon = Carbon::parse($asOfDate);
        $currentYear = (int) $asOfCarbon->year;
        $currentQuarter = (int) ceil($asOfCarbon->month / 3);

        $paySucceeding = (bool) Arr::get($options, 'pay_succeeding_quarters', false);
        $targetQuarter = Arr::get($options, 'target_quarter');
        $targetYear = Arr::get($options, 'target_year');

        if ($targetYear !== null) {
            $advanceYear = (int) $targetYear;
        } elseif ($paySucceeding) {
            // When in Q4 (the last quarter of the year), succeeding coverage advances to next year
            $advanceYear = ($currentQuarter === 4) ? ($currentYear + 1) : $currentYear;
        } else {
            $advanceYear = $currentYear;
        }

        if ($targetQuarter !== null) {
            $maxQuarter = max(1, min(4, (int) $targetQuarter));
        } elseif ($paySucceeding) {
            $maxQuarter = 4;
        } else {
            $maxQuarter = $currentQuarter;
        }

        // Ensure bills exist up to max($currentYear, $advanceYear)
        $this->generateBillsForTaxDeclaration($td, $user, max($currentYear, $advanceYear));

        return DB::transaction(function () use ($td, $user, $options, $startYear, $asOfDate, $currentYear, $currentQuarter, $advanceYear, $maxQuarter) {
            $td = TaxDeclaration::query()->lockForUpdate()->findOrFail($td->id);

            // The validity date should always be the end of the current quarter
            $validUntil = Arr::get($options, 'valid_until', Carbon::parse($asOfDate)->endOfQuarter()->toDateString());
            $remarks = Arr::get($options, 'remarks', 'Statement of Account generated');
            if ($advanceYear > $currentYear) {
                $remarks .= " (Advance payment for Taxable Year {$advanceYear} up to Q{$maxQuarter})";
            } elseif ($maxQuarter > $currentQuarter) {
                $remarks .= " (Includes succeeding quarters up to Q{$maxQuarter})";
            }
            $customAdjustments = Arr::get($options, 'adjustments', []);

            // Supersede any existing pending/issued SOA for this TD so there is only one active
            StatementOfAccount::query()
                ->where('tax_declaration_id', $td->id)
                ->whereIn('status', [SoaStatus::PendingApproval->value, SoaStatus::Issued->value])
                ->update(['status' => SoaStatus::Superseded->value]);

            $config = $this->settings->all();
            $monthlyRate = (float) $config['monthlyPenaltyPct'];
            $maxPenaltyMonths = (int) $config['maxPenaltyMonths'];

            // Fetch only unpaid/partial installments across years they haven't paid, strictly from the year they entered the system ($startYear)
            // Filter according to allowed quarters (current quarter only vs including succeeding quarters / advance next year)
            $installments = TaxBillInstallment::query()
                ->whereHas('taxBill', fn ($q) => $q->where('tax_declaration_id', $td->id)->where('taxable_year', '>=', $startYear))
                ->whereIn('status', [BillStatus::Unpaid->value, BillStatus::Partial->value])
                ->with('taxBill')
                ->orderBy('due_date')
                ->get()
                ->filter(function (TaxBillInstallment $inst) use ($currentYear, $advanceYear, $maxQuarter) {
                    if ($inst->principal_balance <= 0.001) {
                        return false;
                    }
                    $billYear = (int) $inst->taxBill->taxable_year;

                    // Prior overdue years: always included
                    if ($billYear < $currentYear) {
                        return true;
                    }

                    // Current taxable year:
                    if ($billYear === $currentYear) {
                        if ($advanceYear > $currentYear) {
                            return true; // Must clear or include unpaid current year when paying for advance year
                        }
                        return (int) $inst->quarter <= $maxQuarter;
                    }

                    // Any intermediary years between currentYear and advanceYear
                    if ($billYear > $currentYear && $billYear < $advanceYear) {
                        return true;
                    }

                    // Target advance taxable year: include up to maxQuarter
                    if ($billYear === $advanceYear) {
                        return (int) $inst->quarter <= $maxQuarter;
                    }

                    return false;
                })
                ->values();

            if ($installments->isEmpty()) {
                throw ValidationException::withMessages([
                    'property' => 'This property has no unpaid or outstanding balances.',
                ]);
            }

            $yearStr = date('Y');
            $soaNo = BillingSequence::nextNumber(sprintf('SOA-%s', $yearStr), '%s-%05d');

            $app = $td->assessment?->application;
            $taxpayer = $app?->taxpayer;

            $itemsData = [];
            $totalBasic = 0.0;
            $totalSef = 0.0;
            $totalPrincipal = 0.0;
            $computedPenaltyTotal = 0.0;
            $adjustedPenaltyTotal = 0.0;
            $hasPenalty = false;

            foreach ($installments as $inst) {
                $basicBal = $inst->basic_balance;
                $sefBal = $inst->sef_balance;
                $princBal = $inst->principal_balance;

                if ($princBal <= 0) continue;

                $monthsLate = $this->calculator->calculateMonthsLate(
                    $inst->due_date,
                    $asOfDate,
                    $maxPenaltyMonths
                );

                $pen = $this->calculator->calculatePenalty(
                    $princBal,
                    $monthsLate,
                    $monthlyRate,
                    $maxPenaltyMonths
                );

                $compPenalty = $pen['penalty_amount'];
                $adjPenalty = $compPenalty;
                $adjReason = null;

                // Check if user provided manual adjustments for this installment
                if (isset($customAdjustments[$inst->id])) {
                    $adj = $customAdjustments[$inst->id];
                    if (isset($adj['penalty_amount'])) {
                        $adjPenalty = max(0.0, round((float) $adj['penalty_amount'], 2));
                        $adjReason = $adj['reason'] ?? 'Clerk adjusted';
                    }
                }

                if ($compPenalty > 0 || $adjPenalty > 0) {
                    $hasPenalty = true;
                }

                $totalBasic += $basicBal;
                $totalSef += $sefBal;
                $totalPrincipal += $princBal;
                $computedPenaltyTotal += $compPenalty;
                $adjustedPenaltyTotal += $adjPenalty;

                $itemsData[] = [
                    'tax_bill_installment_id' => $inst->id,
                    'taxable_year' => $inst->taxBill->taxable_year,
                    'quarter' => $inst->quarter,
                    'due_date' => $inst->due_date,
                    'basic_balance' => $basicBal,
                    'sef_balance' => $sefBal,
                    'principal_balance' => $princBal,
                    'months_late' => $monthsLate,
                    'penalty_rate_pct' => $pen['penalty_rate_pct'],
                    'computed_penalty' => $compPenalty,
                    'penalty_amount' => $adjPenalty,
                    'adjustment_reason' => $adjReason,
                ];
            }

            $totalAmountDue = round($totalPrincipal + $adjustedPenaltyTotal, 2);
            $initialStatus = $hasPenalty ? SoaStatus::PendingApproval : SoaStatus::Issued;

            /** @var StatementOfAccount $soa */
            $soa = StatementOfAccount::create([
                'soa_no' => $soaNo,
                'tax_declaration_id' => $td->id,
                'taxpayer_id' => $taxpayer?->id,
                'revision_of_id' => Arr::get($options, 'revision_of_id'),
                'owner_name' => $td->owner_name,
                'pin' => $app?->propertyDetail?->pin ?? $td->assessment?->pin,
                'td_number' => $td->td_number,
                'barangay' => $td->barangay,
                'as_of_date' => $asOfDate,
                'valid_until' => $validUntil,
                'batch_tax_year' => Arr::get($options, 'batch_tax_year'),
                'batch_quarter' => Arr::get($options, 'batch_quarter'),
                'total_basic' => round($totalBasic, 2),
                'total_sef' => round($totalSef, 2),
                'total_principal' => round($totalPrincipal, 2),
                'computed_penalty' => round($computedPenaltyTotal, 2),
                'total_penalty' => round($adjustedPenaltyTotal, 2),
                'total_amount_due' => $totalAmountDue,
                'has_penalty' => $hasPenalty,
                'status' => $initialStatus,
                'remarks' => $remarks,
                'prepared_by' => $user->id,
                'issued_at' => $initialStatus === SoaStatus::Issued ? now() : null,
            ]);

            foreach ($itemsData as $item) {
                $soa->items()->create($item);
            }

            $this->audit->log($user, 'Generated Statement of Account', '-', $soa->soa_no);

            // Always send notification and payment reminder to the taxpayer that the SOA was generated
            $formattedValid = Carbon::parse($soa->valid_until)->format('F d, Y');
            $this->notifications->notifyTaxpayer(
                $taxpayer?->id,
                "Statement of Account Generated: {$soa->soa_no}",
                "Statement of Account {$soa->soa_no} for TD {$soa->td_number} has been generated. Total Amount Due: PHP " . number_format((float) $soa->total_amount_due, 2) . ". Payment reminder: This statement is valid until {$formattedValid} (End of Quarter). Please settle your property tax dues at the Collection Desk.",
                'soa_generated',
                '/taxpayer/portal'
            );

            // Notify Revenue Clerk confirmation
            $this->notifications->notifyUser(
                $user->id,
                "SOA {$soa->soa_no} Generated",
                "Statement of Account {$soa->soa_no} for {$soa->owner_name} (TD {$soa->td_number}) generated. Validity: {$formattedValid}. Taxpayer reminder sent.",
                'soa_generated',
                '/revenue/soas'
            );

            if ($soa->status === SoaStatus::Issued) {
                $this->notifyTaxpayer($soa);
            } else {
                // Notify Treasurer when an SOA has penalties and needs review
                $this->notifications->notifyRole(
                    \App\Enums\UserRole::Treasurer,
                    'New SOA Pending Approval',
                    "Revenue Clerk {$user->full_name} generated SOA {$soaNo} for {$td->owner_name} with overdue penalties totaling PHP " . number_format($adjustedPenaltyTotal, 2) . ". Approval required before collection.",
                    'soa_pending',
                    '/treasurer/penalty-approvals'
                );
            }

            return $soa->fresh(['items', 'taxpayer', 'taxDeclaration']);
        });
    }

    /**
     * Treasurer approves an SOA with penalties.
     */
    public function approveSoa(StatementOfAccount $soa, User $treasurer, string $remarks = ''): StatementOfAccount
    {
        if ($soa->status !== SoaStatus::PendingApproval) {
            throw ValidationException::withMessages([
                'status' => 'Only SOAs awaiting approval can be approved.',
            ]);
        }

        return DB::transaction(function () use ($soa, $treasurer, $remarks) {
            $soa->status = SoaStatus::Issued;
            $soa->reviewed_by = $treasurer->id;
            $soa->reviewed_at = now();
            $soa->issued_at = now();
            $soa->review_remarks = $remarks ?: 'Approved by Municipal Treasurer';
            $soa->save();

            $this->audit->log($treasurer, 'Approved SOA Penalties', $soa->soa_no, 'Issued');
            $this->notifyTaxpayer($soa);

            // Notify the Revenue Clerk who prepared this SOA
            $this->notifications->notifyUser(
                $soa->prepared_by,
                'SOA Approved by Treasurer',
                "Treasurer approved Statement of Account {$soa->soa_no} for {$soa->owner_name}. It is now officially issued for payment.",
                'soa_approved',
                '/revenue/soas'
            );

            return $soa->fresh(['items', 'taxpayer', 'reviewer']);
        });
    }

    /**
     * Treasurer denies an SOA with penalties and returns it to Clerk.
     */
    public function denySoa(StatementOfAccount $soa, User $treasurer, string $reason): StatementOfAccount
    {
        if ($soa->status !== SoaStatus::PendingApproval) {
            throw ValidationException::withMessages([
                'status' => 'Only SOAs awaiting approval can be denied.',
            ]);
        }

        return DB::transaction(function () use ($soa, $treasurer, $reason) {
            $soa->status = SoaStatus::Denied;
            $soa->reviewed_by = $treasurer->id;
            $soa->reviewed_at = now();
            $soa->review_remarks = $reason;
            $soa->save();

            $this->audit->log($treasurer, 'Denied SOA Penalties', $soa->soa_no, "Denied: {$reason}");

            // Notify the Revenue Clerk who prepared this SOA
            $this->notifications->notifyUser(
                $soa->prepared_by,
                'SOA Denied by Treasurer',
                "Treasurer denied Statement of Account {$soa->soa_no} for {$soa->owner_name}. Reason: {$reason}",
                'soa_denied',
                '/revenue/soas'
            );

            return $soa->fresh(['items', 'taxpayer', 'reviewer']);
        });
    }

    /**
     * Clerk revises a denied SOA and generates a new version.
     */
    public function reviseSoa(
        StatementOfAccount $deniedSoa,
        User $clerk,
        array $adjustments = [],
        string $remarks = ''
    ): StatementOfAccount {
        if ($deniedSoa->status !== SoaStatus::Denied) {
            throw ValidationException::withMessages([
                'status' => 'Only denied SOAs can be revised.',
            ]);
        }

        return DB::transaction(function () use ($deniedSoa, $clerk, $adjustments, $remarks) {
            $deniedSoa->status = SoaStatus::Superseded;
            $deniedSoa->save();

            return $this->generateStatementOfAccount(
                $deniedSoa->taxDeclaration,
                $clerk,
                [
                    'revision_of_id' => $deniedSoa->id,
                    'adjustments' => $adjustments,
                    'remarks' => $remarks ?: "Revised SOA after Treasurer feedback: {$deniedSoa->review_remarks}",
                ]
            );
        });
    }

    /**
     * Send in-app and email notifications to the taxpayer regarding an issued SOA.
     */
    public function notifyTaxpayer(StatementOfAccount $soa): void
    {
        $taxpayer = $soa->taxpayer;
        $recipientEmail = $taxpayer?->email;

        $subject = "Real Property Tax Statement of Account: {$soa->soa_no} ({$soa->td_number})";
        $message = sprintf(
            "Dear %s,\n\nA Statement of Account (SOA No: %s) has been issued for your property with Tax Declaration %s in Barangay %s.\n\nTotal Amount Due: PHP %s\nValid Until: %s\n\nPlease proceed to the Municipal Treasurer's Office (Cashier) to settle your account.\n\nThank you,\nMunicipality of Magarao",
            $soa->owner_name,
            $soa->soa_no,
            $soa->td_number,
            $soa->barangay,
            number_format((float) $soa->total_amount_due, 2),
            $soa->valid_until ? Carbon::parse($soa->valid_until)->format('F d, Y') : 'N/A'
        );

        TaxpayerNotification::create([
            'taxpayer_id' => $taxpayer?->id,
            'tax_declaration_id' => $soa->tax_declaration_id,
            'statement_of_account_id' => $soa->id,
            'channel' => 'in-app/email',
            'recipient_email' => $recipientEmail,
            'subject' => $subject,
            'message' => $message,
        ]);

        $this->notifications->notifyTaxpayer(
            $taxpayer?->id,
            "Statement of Account Issued: {$soa->soa_no}",
            "SOA {$soa->soa_no} issued for TD {$soa->td_number} (Brgy. {$soa->barangay}). Total Amount Due: PHP " . number_format((float) $soa->total_amount_due, 2),
            'soa_issued',
            '/taxpayer/portal'
        );

        $soa->update(['notified_at' => now()]);

        if ($recipientEmail) {
            try {
                Mail::raw($message, function ($mail) use ($recipientEmail, $subject) {
                    $mail->to($recipientEmail)->subject($subject);
                });
            } catch (\Throwable $e) {
                Log::warning("Failed to send SOA email notification: {$e->getMessage()}");
            }
        }
    }
}
