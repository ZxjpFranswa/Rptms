<?php

namespace App\Services;

use App\Enums\BillStatus;
use App\Enums\SoaStatus;
use App\Models\BillingSequence;
use App\Models\BillingRateVersion;
use App\Models\DeclarationChange;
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

        $config = $this->settings->forTaxYear($taxableYear);
        $rateVersion = $this->settings->versionForTaxYear($taxableYear);
        $assessedValue = $this->assessedValueForTaxYear($td, $taxableYear);

        if ($existing) {
            $isCurrentOrFuture = $taxableYear >= now()->year;
            $ratesDiffer = (float) $existing->basic_rate_pct !== (float) $config['basicRatePct']
                || (float) $existing->sef_rate_pct !== (float) $config['sefRatePct'];
            $valueDiffers = (float) $existing->assessed_value !== (float) $assessedValue;
            $versionDiffers = $rateVersion && $existing->billing_rate_version_id !== $rateVersion->id;

            if ($existing->status === BillStatus::Unpaid
                && $isCurrentOrFuture
                && ($valueDiffers || $ratesDiffer || ($existing->billing_rate_version_id && $versionDiffers))) {
                return DB::transaction(function () use ($existing, $td, $taxableYear, $config, $rateVersion, $assessedValue) {
                    $basicRate = (float) $config['basicRatePct'];
                    $sefRate = (float) $config['sefRatePct'];

                    $computed = $this->calculator->computeAnnualTax(
                        $assessedValue,
                        $basicRate,
                        $sefRate
                    );

                    $existing->update([
                        'assessed_value' => $computed['assessed_value'],
                        'basic_rate_pct' => $computed['basic_rate_pct'],
                        'sef_rate_pct' => $computed['sef_rate_pct'],
                        'billing_rate_version_id' => $rateVersion?->id,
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

            if (! $existing->billing_rate_version_id && $rateVersion) {
                $existing->update(['billing_rate_version_id' => $rateVersion->id]);
            }

            return $existing->load('installments');
        }

        return DB::transaction(function () use ($td, $taxableYear, $user, $config, $rateVersion, $assessedValue) {
            $basicRate = (float) $config['basicRatePct'];
            $sefRate = (float) $config['sefRatePct'];

            $computed = $this->calculator->computeAnnualTax(
                $assessedValue,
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
                'billing_rate_version_id' => $rateVersion?->id,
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

    public function estimateAdvancePayment(
        TaxDeclaration $td,
        ?Carbon $asOf = null,
        ?int $targetYear = null,
        ?int $targetQuarter = null,
    ): array
    {
        $asOf ??= now();
        $currentYear = (int) $asOf->year;
        $targetYear ??= $currentYear + 3;
        $targetQuarter ??= 4;
        if ($targetYear < $currentYear || $targetYear > $currentYear + 3) {
            throw ValidationException::withMessages([
                'target_year' => 'Advance estimates can cover the current year through three future tax years.',
            ]);
        }
        if ($targetQuarter < 1 || $targetQuarter > 4
            || ($targetYear === $currentYear && $targetQuarter < (int) ceil($asOf->month / 3))) {
            throw ValidationException::withMessages([
                'target_quarter' => 'Choose a quarter from the current period through Q4.',
            ]);
        }

        $startYear = (int) ($td->assessment?->effective_year ?? ($td->effectivity_date ? Carbon::parse($td->effectivity_date)->year : Carbon::parse($td->created_at)->year));
        $td->loadMissing('taxBills.installments');
        $billsByYear = $td->taxBills->keyBy('taxable_year');
        $yearBreakdown = [];
        $overdueBalance = 0.0;
        $totalDiscount = 0.0;

        for ($year = $startYear; $year <= $currentYear + 3; $year++) {
            if ($year > $targetYear) {
                break;
            }
            $config = $this->settings->forTaxYear($year);
            $bill = $billsByYear->get($year);
            $maxQuarter = $year === $targetYear ? $targetQuarter : 4;
            $installments = [];

            if ($bill) {
                foreach ($bill->installments as $installment) {
                    if ($installment->quarter <= $maxQuarter && $installment->principal_balance > 0.001) {
                        $installments[] = [
                            'quarter' => (int) $installment->quarter,
                            'due_date' => Carbon::parse($installment->due_date),
                            'basic_balance' => (float) $installment->basic_balance,
                            'sef_balance' => (float) $installment->sef_balance,
                        ];
                    }
                }
            } elseif ($year >= $currentYear) {
                $annualTax = $this->calculator->computeAnnualTax(
                    $this->assessedValueForTaxYear($td, $year),
                    (float) $config['basicRatePct'],
                    (float) $config['sefRatePct']
                );
                $installments = array_values(array_map(fn (array $installment) => [
                    'quarter' => (int) $installment['quarter'],
                    'due_date' => Carbon::parse($installment['due_date']),
                    'basic_balance' => (float) $installment['basic_due'],
                    'sef_balance' => (float) $installment['sef_due'],
                ], array_filter($this->calculator->splitInstallments(
                    $annualTax['basic_tax'],
                    $annualTax['sef_tax'],
                    $year,
                    $this->settings
                ), fn (array $installment) => (int) $installment['quarter'] <= $maxQuarter)));
            }

            if ($installments === []) {
                continue;
            }

            $principal = 0.0;
            $penalty = 0.0;
            $discount = 0.0;
            $yearOverdue = 0.0;
            foreach ($installments as $installment) {
                $installmentPrincipal = round($installment['basic_balance'] + $installment['sef_balance'], 2);
                if ($installmentPrincipal <= 0.001) {
                    continue;
                }

                $monthsLate = $this->calculator->calculateMonthsLate(
                    $installment['due_date'],
                    $asOf->toDateString(),
                    (int) $config['maxPenaltyMonths']
                );
                $installmentPenalty = $this->calculator->calculatePenalty(
                    $installmentPrincipal,
                    $monthsLate,
                    (float) $config['monthlyPenaltyPct'],
                    (int) $config['maxPenaltyMonths']
                )['penalty_amount'];
                $principal += $installmentPrincipal;
                $penalty += $installmentPenalty;

                if ($installment['due_date']->lt($asOf->copy()->startOfDay())) {
                    $yearOverdue += $installmentPrincipal + $installmentPenalty;
                } elseif ($installmentPenalty <= 0.001) {
                    $discountInfo = $this->calculator->evaluateDiscount(
                        $year,
                        $installment['due_date'],
                        $installmentPrincipal,
                        $asOf,
                        (float) $config['advanceDiscountPct'],
                        (float) $config['promptDiscountPct']
                    );
                    $discount += (float) $discountInfo['discount_amount'];
                }
            }

            $gross = round($principal + $penalty, 2);
            $discount = min(round($discount, 2), $gross);
            $totalDiscount += $discount;
            $overdueBalance += $yearOverdue;
            $yearBreakdown[] = [
                'taxable_year' => $year,
                'status' => $year < $currentYear ? 'Overdue' : ($year === $currentYear ? 'Current' : 'Advance'),
                'through_quarter' => $maxQuarter,
                'principal' => round($principal, 2),
                'penalty' => round($penalty, 2),
                'discount' => $discount,
                'total' => round($gross - $discount, 2),
            ];
        }

        $grossTotal = round(array_sum(array_column($yearBreakdown, 'principal')) + array_sum(array_column($yearBreakdown, 'penalty')), 2);

        return [
            'tax_declaration_id' => $td->id,
            'td_number' => $td->td_number,
            'as_of_date' => $asOf->toDateString(),
            'current_year' => $currentYear,
            'target_year' => $targetYear,
            'target_quarter' => $targetQuarter,
            'advance_years' => $targetYear > $currentYear ? range($currentYear + 1, $targetYear) : [],
            'overdue_balance' => round($overdueBalance, 2),
            'gross_total' => $grossTotal,
            'discount_total' => round($totalDiscount, 2),
            'total_payable' => round($grossTotal - $totalDiscount, 2),
            'years' => $yearBreakdown,
        ];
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

        if ($advanceYear > $currentYear + 3) {
            throw ValidationException::withMessages([
                'target_year' => 'Advance payment can cover no more than the current year and the next three tax years.',
            ]);
        }
        if ($targetYear !== null && $advanceYear === $currentYear && $maxQuarter < $currentQuarter) {
            throw ValidationException::withMessages([
                'target_quarter' => 'The target quarter must be the current quarter or a later quarter.',
            ]);
        }
        if ($targetYear !== null && $advanceYear < $currentYear) {
            throw ValidationException::withMessages([
                'target_year' => 'Advance payment coverage must be within the current year or the next three tax years.',
            ]);
        }

        // Ensure bills exist up to max($currentYear, $advanceYear)
        $this->generateBillsForTaxDeclaration($td, $user, max($currentYear, $advanceYear));

        return DB::transaction(function () use ($td, $user, $options, $startYear, $asOfDate, $currentYear, $currentQuarter, $advanceYear, $maxQuarter) {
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
                $taxYearConfig = $this->settings->forTaxYear((int) $inst->taxBill->taxable_year);
                $basicBal = $inst->basic_balance;
                $sefBal = $inst->sef_balance;
                $princBal = $inst->principal_balance;

                if ($princBal <= 0) continue;

                $monthsLate = $this->calculator->calculateMonthsLate(
                    $inst->due_date,
                    $asOfDate,
                    (int) $taxYearConfig['maxPenaltyMonths']
                );

                $pen = $this->calculator->calculatePenalty(
                    $princBal,
                    $monthsLate,
                    (float) $taxYearConfig['monthlyPenaltyPct'],
                    (int) $taxYearConfig['maxPenaltyMonths']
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
                    'billing_rate_version_id' => $inst->taxBill->billing_rate_version_id,
                    'quarter' => $inst->quarter,
                    'due_date' => $inst->due_date,
                    'basic_balance' => $basicBal,
                    'sef_balance' => $sefBal,
                    'principal_balance' => $princBal,
                    'months_late' => $monthsLate,
                    'penalty_rate_pct' => $pen['penalty_rate_pct'],
                    'monthly_penalty_rate_pct' => (float) $taxYearConfig['monthlyPenaltyPct'],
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

            if ($user->role !== \App\Enums\UserRole::RevenueClerk) {
                $this->notifications->notifyRole(
                    \App\Enums\UserRole::RevenueClerk,
                    "New Statement of Account Generated ({$soa->soa_no})",
                    "Statement of Account {$soa->soa_no} was automatically generated for {$soa->owner_name} (TD {$soa->td_number}, Brgy. {$soa->barangay}). Total Due: PHP " . number_format((float) $soa->total_amount_due, 2),
                    'soa_generated',
                    '/revenue/soas'
                );
            }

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

    private function assessedValueForTaxYear(TaxDeclaration $td, int $year): float
    {
        $changes = DeclarationChange::query()
            ->where('tax_declaration_id', $td->id)
            ->whereIn('status', ['Approved', 'Scheduled', 'Applied'])
            ->orderBy('effective_year')
            ->orderBy('created_at')
            ->get();

        $effectiveChanges = $changes->where('effective_year', '<=', $year);
        if ($effectiveChanges->isNotEmpty()) {
            return (float) $effectiveChanges->last()->new_assessed_value;
        }

        $firstFutureChange = $changes->first();
        if ($firstFutureChange) {
            return (float) $firstFutureChange->previous_assessed_value;
        }

        return (float) $td->total_assessed_value;
    }
}
