<?php

namespace App\Http\Controllers\Api;

use App\Enums\SoaStatus;
use App\Http\Controllers\Controller;
use App\Models\TaxDeclaration;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TreasurerTaxpayerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = TaxDeclaration::query()
            ->where('status', 'Active')
            ->with([
                'assessment.application.taxpayer',
                'assessment.application.propertyDetail',
                'taxBills.installments',
                'statementsOfAccount' => fn ($q) => $q
                    ->whereIn('status', [SoaStatus::Issued->value, SoaStatus::PendingApproval->value])
                    ->latest(),
            ]);

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = "%{$search}%";
            $query->where(function ($builder) use ($like) {
                $builder->where('owner_name', 'like', $like)
                    ->orWhere('td_number', 'like', $like)
                    ->orWhere('barangay', 'like', $like)
                    ->orWhereHas('assessment', function ($assessment) use ($like) {
                        $assessment->where('pin', 'like', $like)
                            ->orWhereHas('application.propertyDetail', fn ($property) => $property
                                ->where('pin', 'like', $like)
                                ->orWhere('arp_number', 'like', $like))
                            ->orWhereHas('application.taxpayer', fn ($taxpayer) => $taxpayer
                                ->where('first_name', 'like', $like)
                                ->orWhere('middle_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like)
                                ->orWhere('corporate_name', 'like', $like)
                                ->orWhere('contact', 'like', $like)
                                ->orWhere('email', 'like', $like));
                    });
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $paginator = $query
            ->orderBy('owner_name')
            ->orderBy('td_number')
            ->paginate($perPage);

        $currentYear = (int) now()->year;

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (TaxDeclaration $td) => $this->summary($td, $currentYear))
                ->values(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(TaxDeclaration $taxDeclaration): JsonResponse
    {
        abort_unless($taxDeclaration->status === 'Active', 404);

        $taxDeclaration->load([
            'assessment.application.taxpayer',
            'assessment.application.propertyDetail',
            'taxBills.installments',
            'statementsOfAccount' => fn ($q) => $q->latest()->limit(5),
        ]);

        $payments = $taxDeclaration->payments()
            ->with('allocations')
            ->latest()
            ->limit(10)
            ->get();

        $app = $taxDeclaration->assessment?->application;
        $taxpayer = $app?->taxpayer;
        $startYear = $this->startYear($taxDeclaration);
        $currentYear = (int) now()->year;

        return response()->json([
            'property' => [
                'tax_declaration_id' => $taxDeclaration->id,
                'td_number' => $taxDeclaration->td_number,
                'owner_name' => $taxDeclaration->owner_name,
                'barangay' => $taxDeclaration->barangay,
                'pin' => $app?->propertyDetail?->pin ?? $taxDeclaration->assessment?->pin,
                'arp_number' => $app?->propertyDetail?->arp_number ?? $taxDeclaration->assessment?->arp_number,
                'total_assessed_value' => (float) $taxDeclaration->total_assessed_value,
                'taxpayer_name' => $taxpayer?->full_name ?? $taxDeclaration->owner_name,
                'taxpayer_contact' => $taxpayer?->contact,
                'taxpayer_email' => $taxpayer?->email,
            ],
            'bills' => $taxDeclaration->taxBills
                ->filter(fn ($bill) => $bill->taxable_year >= $startYear)
                ->sortBy('taxable_year')
                ->values()
                ->map(fn ($bill) => [
                    'bill_no' => $bill->bill_no,
                    'taxable_year' => (int) $bill->taxable_year,
                    'is_future_year' => $bill->taxable_year > $currentYear,
                    'total_tax' => (float) $bill->total_tax,
                    'status' => $bill->status->value,
                    'installments' => $bill->installments->map(fn ($installment) => [
                        'quarter' => (int) $installment->quarter,
                        'due_date' => $installment->due_date?->toDateString(),
                        'basic_due' => (float) $installment->basic_due,
                        'sef_due' => (float) $installment->sef_due,
                        'basic_paid' => (float) $installment->basic_paid,
                        'sef_paid' => (float) $installment->sef_paid,
                        'principal_balance' => (float) $installment->principal_balance,
                        'status' => $installment->status->value,
                    ])->values(),
                ]),
            'statements' => $taxDeclaration->statementsOfAccount->map(fn ($soa) => [
                'soa_no' => $soa->soa_no,
                'status' => $soa->status->value,
                'total_principal' => (float) $soa->total_principal,
                'total_penalty' => (float) $soa->total_penalty,
                'total_amount_due' => (float) $soa->total_amount_due,
                'created_at' => $soa->created_at?->toISOString(),
                'remarks' => $soa->remarks,
                'review_remarks' => $soa->review_remarks,
            ])->values(),
            'payments' => $payments->map(fn ($payment) => [
                'or_number' => $payment->or_number,
                'payment_date' => $payment->payment_date?->toISOString(),
                'amount_paid' => (float) $payment->amount_paid,
                'payment_method' => $payment->payment_method,
                'status' => $payment->status->value,
                'allocations' => $payment->allocations->map(fn ($allocation) => [
                    'taxable_year' => (int) $allocation->taxable_year,
                    'quarter' => (int) $allocation->quarter,
                    'total_amount' => (float) $allocation->total_amount,
                ])->values(),
            ])->values(),
        ]);
    }

    private function summary(TaxDeclaration $td, int $currentYear): array
    {
        $startYear = $this->startYear($td);
        $totalUnpaid = 0.0;
        $totalPaid = 0.0;
        $totalBilled = 0.0;

        foreach ($td->taxBills as $bill) {
            if ($bill->taxable_year < $startYear || $bill->taxable_year > $currentYear) {
                continue;
            }

            foreach ($bill->installments as $installment) {
                $totalUnpaid += (float) $installment->principal_balance;
                $totalPaid += (float) $installment->basic_paid
                    + (float) $installment->sef_paid
                    + (float) $installment->penalty_paid;
                $totalBilled += (float) $installment->basic_due + (float) $installment->sef_due;
            }
        }

        $paymentStatus = $totalBilled > 0 && $totalUnpaid <= 0.001
            ? 'Fully Paid'
            : ($totalPaid > 0.001 ? 'Partial' : 'Unpaid');
        $app = $td->assessment?->application;
        $taxpayer = $app?->taxpayer;
        $activeSoa = $td->statementsOfAccount->first();

        return [
            'tax_declaration_id' => $td->id,
            'taxpayer_name' => $taxpayer?->full_name ?? $td->owner_name,
            'taxpayer_contact' => $taxpayer?->contact,
            'td_number' => $td->td_number,
            'pin' => $app?->propertyDetail?->pin ?? $td->assessment?->pin,
            'arp_number' => $app?->propertyDetail?->arp_number ?? $td->assessment?->arp_number,
            'barangay' => $td->barangay,
            'total_assessed_value' => (float) $td->total_assessed_value,
            'outstanding_principal' => round($totalUnpaid, 2),
            'payment_status' => $paymentStatus,
            'active_soa' => $activeSoa ? [
                'soa_no' => $activeSoa->soa_no,
                'status' => $activeSoa->status->value,
                'total_amount_due' => (float) $activeSoa->total_amount_due,
            ] : null,
        ];
    }

    private function startYear(TaxDeclaration $td): int
    {
        return (int) ($td->assessment?->effective_year
            ?? ($td->effectivity_date
                ? Carbon::parse($td->effectivity_date)->year
                : Carbon::parse($td->created_at)->year));
    }
}
