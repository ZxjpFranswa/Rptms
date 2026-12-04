<?php

namespace App\Http\Controllers\Api;

use App\Enums\BillStatus;
use App\Enums\CorrectionStatus;
use App\Enums\PaymentStatus;
use App\Enums\SoaStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentCorrectionRequest;
use App\Models\SoaRequest;
use App\Models\StatementOfAccount;
use App\Models\TaxBill;
use App\Models\TaxDeclaration;
use App\Models\Taxpayer;
use App\Services\AuditService;
use App\Services\BillingService;
use App\Services\BillingSettingsService;
use App\Services\CollectionReportService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billingService,
        private readonly PaymentService $paymentService,
        private readonly CollectionReportService $reports,
        private readonly BillingSettingsService $settingsService,
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Search taxpayers and properties for billing.
     */
    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('query', ''));

        $tds = TaxDeclaration::query()
            ->where('status', 'Active')
            ->with([
                'assessment.application.taxpayer',
                'taxBills.installments',
                'soaRequests' => fn ($q) => $q->where('status', 'Pending')->with('requester'),
            ])
            ->when($query, function ($q) use ($query) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('td_number', 'like', "%{$query}%")
                        ->orWhere('owner_name', 'like', "%{$query}%")
                        ->orWhere('barangay', 'like', "%{$query}%")
                        ->orWhereHas('assessment.application.propertyDetail', fn ($p) => $p->where('pin', 'like', "%{$query}%"));
                });
            })
            ->orderBy('owner_name', 'asc')
            ->limit((int) $request->query('limit', 200))
            ->get();

        $allowedStatuses = [SoaStatus::Issued->value, SoaStatus::PendingApproval->value];
        $currentYear = (int) now()->year;

        $results = $tds->map(function (TaxDeclaration $td) use ($allowedStatuses, $currentYear) {
            $app = $td->assessment?->application;
            $taxpayer = $app?->taxpayer;
            $startYear = (int) ($td->assessment?->effective_year ?? ($td->effectivity_date ? Carbon::parse($td->effectivity_date)->year : Carbon::parse($td->created_at)->year));

            $totalUnpaid = 0.0;
            $totalPaid = 0.0;
            $totalBilled = 0.0;
            foreach ($td->taxBills as $b) {
                if ($b->taxable_year < $startYear || $b->taxable_year > $currentYear) {
                    continue;
                }
                foreach ($b->installments as $i) {
                    $totalUnpaid += $i->principal_balance;
                    $totalPaid += ((float) $i->basic_paid + (float) $i->sef_paid + (float) $i->penalty_paid);
                    $totalBilled += ((float) $i->basic_due + (float) $i->sef_due);
                }
            }

            if ($totalBilled > 0 && $totalUnpaid <= 0.001) {
                $paymentStatus = 'Fully Paid';
            } elseif ($totalPaid > 0.001) {
                $paymentStatus = 'Partial';
            } else {
                $paymentStatus = 'Unpaid';
            }

            // Latest active SOA (for Cashier, only Issued SOAs are valid)
            $latestSoa = StatementOfAccount::query()
                ->where('tax_declaration_id', $td->id)
                ->whereIn('status', $allowedStatuses)
                ->latest()
                ->first();

            return [
                'tax_declaration_id' => $td->id,
                'td_number' => $td->td_number,
                'owner_name' => $td->owner_name,
                'barangay' => $td->barangay,
                'pin' => $app?->propertyDetail?->pin ?? $td->assessment?->pin,
                'arp_number' => $app?->propertyDetail?->arp_number ?? $td->assessment?->arp_number,
                'total_assessed_value' => (float) $td->total_assessed_value,
                'taxpayer_id' => $taxpayer?->id,
                'taxpayer_name' => $taxpayer?->full_name ?? $td->owner_name,
                'taxpayer_email' => $taxpayer?->email,
                'taxpayer_contact' => $taxpayer?->contact,
                'payment_status' => $paymentStatus,
                'total_paid' => round($totalPaid, 2),
                'total_billed' => round($totalBilled, 2),
                'has_outstanding_balance' => $totalUnpaid > 0.001,
                'outstanding_principal' => round($totalUnpaid, 2),
                'active_soa' => $latestSoa ? [
                    'id' => $latestSoa->id,
                    'soa_no' => $latestSoa->soa_no,
                    'status' => $latestSoa->status->value,
                    'total_amount_due' => (float) $latestSoa->total_amount_due,
                    'valid_until' => $latestSoa->valid_until,
                    'has_penalty' => $latestSoa->has_penalty,
                ] : null,
                'pending_soa_request' => $td->soaRequests->first(),
            ];
        });

        return response()->json($results);
    }

    /**
     * View detailed tax dues for a specific Tax Declaration.
     */
    public function propertyDues(Request $request, TaxDeclaration $taxDeclaration): JsonResponse
    {
        $taxDeclaration->load([
            'assessment.application.taxpayer',
            'assessment.application.propertyDetail',
            'taxBills.installments',
            'statementsOfAccount' => fn ($q) => $q->latest()->limit(5),
            'payments' => fn ($q) => $q->where('status', PaymentStatus::Posted)->latest()->limit(10),
            'soaRequests' => fn ($q) => $q->with('requester')->latest()->limit(5),
        ]);

        $app = $taxDeclaration->assessment?->application;
        $startYear = (int) ($taxDeclaration->assessment?->effective_year ?? ($taxDeclaration->effectivity_date ? Carbon::parse($taxDeclaration->effectivity_date)->year : Carbon::parse($taxDeclaration->created_at)->year));

        // Cashier also sees SOAs awaiting Treasurer approval (for status visibility only);
        // payment recording remains gated to Issued SOAs in PaymentService.
        $allowedStatuses = [SoaStatus::Issued, SoaStatus::PendingApproval];

        // Active SOA
        $activeSoa = $taxDeclaration->statementsOfAccount
            ->first(fn ($s) => in_array($s->status, $allowedStatuses));

        $totalUnpaid = 0.0;
        $totalPaid = 0.0;
        $totalBilled = 0.0;
        $currentYear = (int) now()->year;
        foreach ($taxDeclaration->taxBills as $b) {
            if ($b->taxable_year < $startYear || $b->taxable_year > $currentYear) {
                continue;
            }
            foreach ($b->installments as $i) {
                $totalUnpaid += $i->principal_balance;
                $totalPaid += ((float) $i->basic_paid + (float) $i->sef_paid + (float) $i->penalty_paid);
                $totalBilled += ((float) $i->basic_due + (float) $i->sef_due);
            }
        }
        if ($totalBilled > 0 && $totalUnpaid <= 0.001) {
            $propPaymentStatus = 'Fully Paid';
        } elseif ($totalPaid > 0.001) {
            $propPaymentStatus = 'Partial';
        } else {
            $propPaymentStatus = 'Unpaid';
        }

        return response()->json([
            'property' => [
                'tax_declaration_id' => $taxDeclaration->id,
                'td_number' => $taxDeclaration->td_number,
                'owner_name' => $taxDeclaration->owner_name,
                'barangay' => $taxDeclaration->barangay,
                'pin' => $app?->propertyDetail?->pin ?? $taxDeclaration->assessment?->pin,
                'arp_number' => $app?->propertyDetail?->arp_number ?? $taxDeclaration->assessment?->arp_number,
                'total_assessed_value' => (float) $taxDeclaration->total_assessed_value,
                'taxpayer' => $app?->taxpayer,
                'payment_status' => $propPaymentStatus,
                'total_paid' => round($totalPaid, 2),
                'total_billed' => round($totalBilled, 2),
                'outstanding_principal' => round($totalUnpaid, 2),
            ],
            'bills' => $taxDeclaration->taxBills->filter(fn (TaxBill $b) => $b->taxable_year >= $startYear)->values()->map(fn (TaxBill $b) => [
                'id' => $b->id,
                'bill_no' => $b->bill_no,
                'taxable_year' => $b->taxable_year,
                'assessed_value' => (float) $b->assessed_value,
                'basic_tax' => (float) $b->basic_tax,
                'sef_tax' => (float) $b->sef_tax,
                'total_tax' => (float) $b->total_tax,
                'status' => $b->status->value,
                'installments' => $b->installments->map(fn ($i) => [
                    'id' => $i->id,
                    'quarter' => $i->quarter,
                    'due_date' => $i->due_date,
                    'basic_due' => (float) $i->basic_due,
                    'sef_due' => (float) $i->sef_due,
                    'total_due' => (float) $i->total_due,
                    'basic_paid' => (float) $i->basic_paid,
                    'sef_paid' => (float) $i->sef_paid,
                    'penalty_paid' => (float) $i->penalty_paid,
                    'discount_granted' => (float) $i->discount_granted,
                    'basic_balance' => $i->basic_balance,
                    'sef_balance' => $i->sef_balance,
                    'principal_balance' => $i->principal_balance,
                    'status' => $i->status->value,
                ]),
            ]),
            'active_soa' => $activeSoa,
            'recent_payments' => $taxDeclaration->payments,
            'pending_soa_request' => $taxDeclaration->soaRequests->firstWhere('status', 'Pending'),
            'soa_requests' => $taxDeclaration->soaRequests,
        ]);
    }

    /**
     * List tax bills with filters.
     */
    public function listBills(Request $request): JsonResponse
    {
        $filterYear = $request->query('year') ? (int) $request->query('year') : null;
        $targetYear = $filterYear ?: (int) date('Y');

        // Only auto-generate bills for properties that were already active/effective on or before the target year
        $activeTdsWithoutBill = TaxDeclaration::query()
            ->where('status', 'Active')
            ->where(function ($q) use ($targetYear) {
                $q->whereYear('effectivity_date', '<=', $targetYear)
                  ->orWhere(function ($sub) use ($targetYear) {
                      $sub->whereNull('effectivity_date')
                          ->whereYear('created_at', '<=', $targetYear);
                  });
            })
            ->whereDoesntHave('taxBills', fn ($q) => $q->where('taxable_year', $targetYear))
            ->get();

        foreach ($activeTdsWithoutBill as $missingTd) {
            try {
                $this->billingService->generateBill($missingTd, $targetYear, $request->user());
            } catch (\Throwable) {}
        }

        $query = TaxBill::query()->with(['taxDeclaration', 'installments']);

        if ($year = $request->query('year')) {
            $query->where('taxable_year', (int) $year);
            // Show only properties that were active/effective during that filtered year
            $query->whereHas('taxDeclaration', function ($q) use ($year) {
                $q->where(function ($sub) use ($year) {
                    $sub->whereYear('effectivity_date', '<=', (int) $year)
                        ->orWhere(function ($inner) use ($year) {
                            $inner->whereNull('effectivity_date')
                                  ->whereYear('created_at', '<=', (int) $year);
                        });
                });
            });
        }
        if ($barangay = $request->query('barangay')) {
            $cleaned = trim(preg_replace('/^Barangay\s+/i', '', $barangay));
            $query->where(function ($sub) use ($barangay, $cleaned) {
                $sub->where('barangay', $barangay)
                    ->orWhere('barangay', $cleaned)
                    ->orWhere('barangay', 'like', "%{$cleaned}%");
            });
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('bill_no', 'like', "%{$search}%")
                    ->orWhere('td_number', 'like', "%{$search}%")
                    ->orWhere('owner_name', 'like', "%{$search}%");
            });
        }

        $bills = $query->orderByDesc('taxable_year')->orderByDesc('bill_no')->paginate((int) $request->query('per_page', 10));

        return response()->json($bills);
    }

    /**
     * Revenue Clerk generates tax bill for a specific TD.
     */
    public function generateBill(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tax_declaration_id' => ['required', 'uuid', 'exists:tax_declarations,id'],
            'taxable_year' => ['nullable', 'integer', 'min:2000', 'max:2099'],
        ]);

        $td = TaxDeclaration::findOrFail($data['tax_declaration_id']);
        $year = $data['taxable_year'] ?? (int) date('Y');

        $bill = $this->billingService->generateBill($td, $year, $request->user());

        return response()->json($bill, 201);
    }

    /**
     * List Statements of Account (filter by status, search, etc.).
     */
    public function listSoas(Request $request): JsonResponse
    {
        $query = StatementOfAccount::query()->with(['taxDeclaration', 'items', 'preparer', 'reviewer']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($barangay = $request->query('barangay')) {
            $query->where('barangay', $barangay);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('soa_no', 'like', "%{$search}%")
                    ->orWhere('td_number', 'like', "%{$search}%")
                    ->orWhere('owner_name', 'like', "%{$search}%");
            });
        }

        $soas = $query->orderByDesc('created_at')->paginate((int) $request->query('per_page', 10));

        return response()->json($soas);
    }

    /**
     * Generate an SOA (Revenue Clerk).
     */
    public function createSoa(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tax_declaration_id' => ['required', 'uuid', 'exists:tax_declarations,id'],
            'as_of_date' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string'],
            'adjustments' => ['nullable', 'array'],
            'pay_succeeding_quarters' => ['nullable', 'boolean'],
            'target_quarter' => ['nullable', 'integer', 'min:1', 'max:4'],
            'target_year' => ['nullable', 'integer', 'min:' . now()->year, 'max:' . (now()->year + 3)],
        ]);

        $td = TaxDeclaration::findOrFail($data['tax_declaration_id']);
        $soa = $this->billingService->generateStatementOfAccount($td, $request->user(), $data);

        return response()->json($soa, 201);
    }

    /**
     * View single SOA with full details.
     */
    public function showSoa(StatementOfAccount $soa): JsonResponse
    {
        $soa->load([
            'taxDeclaration.assessment.application',
            'taxpayer',
            'items.installment.taxBill',
            'preparer',
            'reviewer',
            'revisionOf',
        ]);

        $discountEstimate = $this->paymentService->estimateSoaDiscounts($soa);
        foreach ($soa->items as $item) {
            $itemEstimate = $discountEstimate['items'][$item->id] ?? [
                'type' => null,
                'amount' => 0.0,
            ];
            $item->setAttribute('estimated_discount_type', $itemEstimate['type']);
            $item->setAttribute('estimated_discount_amount', $itemEstimate['amount']);
        }

        $soa->setAttribute('discount_estimate_date', $discountEstimate['payment_date']);
        $soa->setAttribute('estimated_advance_discount_total', $discountEstimate['advance_discount_total']);
        $soa->setAttribute('estimated_prompt_discount_total', $discountEstimate['prompt_discount_total']);
        $soa->setAttribute('estimated_discount_total', $discountEstimate['total_discount']);
        $soa->setAttribute('estimated_amount_due', $discountEstimate['estimated_amount_due']);

        return response()->json($soa);
    }

    /**
     * Treasurer approves an SOA with penalties.
     */
    public function approveSoa(Request $request, StatementOfAccount $soa): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['nullable', 'string'],
        ]);

        $approved = $this->billingService->approveSoa($soa, $request->user(), $data['remarks'] ?? '');

        return response()->json($approved);
    }

    /**
     * Treasurer denies an SOA with penalties.
     */
    public function denySoa(Request $request, StatementOfAccount $soa): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string'],
        ]);

        $denied = $this->billingService->denySoa($soa, $request->user(), $data['reason']);

        return response()->json($denied);
    }

    /**
     * Revenue Clerk revises a denied SOA.
     */
    public function reviseSoa(Request $request, StatementOfAccount $soa): JsonResponse
    {
        $data = $request->validate([
            'adjustments' => ['nullable', 'array'],
            'remarks' => ['nullable', 'string'],
        ]);

        $revised = $this->billingService->reviseSoa(
            $soa,
            $request->user(),
            $data['adjustments'] ?? [],
            $data['remarks'] ?? ''
        );

        return response()->json($revised, 201);
    }

    /**
     * Cashier previews payment before posting.
     */
    public function previewPayment(Request $request, StatementOfAccount $soa): JsonResponse
    {
        $data = $request->validate([
            'amount_tendered' => ['required', 'numeric', 'min:0.01'],
            'payment_date' => ['nullable', 'date'],
        ]);

        $preview = $this->paymentService->previewPayment(
            $soa,
            (float) $data['amount_tendered'],
            $data['payment_date'] ?? null
        );

        return response()->json($preview);
    }

    /**
     * Cashier records onsite payment and issues Official Receipt.
     */
    public function recordPayment(Request $request, StatementOfAccount $soa): JsonResponse
    {
        $data = $request->validate([
            'payor_name' => ['nullable', 'string', 'max:255'],
            'amount_tendered' => ['required', 'numeric', 'min:0.01'],
            'payment_date' => ['nullable', 'date'],
            'payment_method' => ['nullable', 'string', 'in:Cash,Check'],
            'reference_no' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
        ]);

        $payment = $this->paymentService->recordPayment($soa, $request->user(), $data);

        return response()->json($payment, 201);
    }

    /**
     * View Official Receipt details.
     */
    public function showReceipt(Payment $payment): JsonResponse
    {
        $payment->load([
            'allocations.installment.taxBill',
            'taxDeclaration.assessment.application',
            'statementOfAccount',
            'cashier',
            'cancelledBy',
        ]);

        $td = $payment->taxDeclaration;
        if ($td) {
            $startYear = (int) ($td->assessment?->effective_year ?? ($td->effectivity_date ? Carbon::parse($td->effectivity_date)->year : Carbon::parse($td->created_at)->year));
            $currentYear = (int) now()->year;
            $unpaidPrincipal = 0.0;
            foreach ($td->taxBills as $b) {
                if ($b->taxable_year < $startYear || $b->taxable_year > $currentYear) continue;
                foreach ($b->installments as $i) {
                    $unpaidPrincipal += (float) $i->principal_balance;
                }
            }

            // If stored balance_after was 0.00 but property has unpaid installments, fix it
            if ((float) $payment->balance_after <= 0.001 && $unpaidPrincipal > 0.001) {
                $payment->balance_after = round($unpaidPrincipal, 2);
                $payment->saveQuietly();
            }
        }

        return response()->json($payment);
    }

    /**
     * Cashier requests correction / cancellation of a posted payment.
     */
    public function requestCorrection(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5'],
            'request_type' => ['nullable', 'string', 'in:Cancellation,Correction'],
        ]);

        $req = $this->paymentService->requestCorrection(
            $payment,
            $request->user(),
            $data['reason'],
            $data['request_type'] ?? 'Cancellation'
        );

        return response()->json($req, 201);
    }

    /**
     * List payment correction requests (for Treasurer).
     */
    public function listCorrections(Request $request): JsonResponse
    {
        $query = PaymentCorrectionRequest::query()
            ->with(['payment.cashier', 'payment.statementOfAccount', 'requester', 'reviewer']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->orderByDesc('created_at')->paginate((int) $request->query('per_page', 20)));
    }

    /**
     * Treasurer approves or denies a payment correction request.
     */
    public function reviewCorrection(
        Request $request,
        PaymentCorrectionRequest $correctionRequest
    ): JsonResponse {
        $data = $request->validate([
            'approved' => ['required', 'boolean'],
            'remarks' => ['nullable', 'string'],
        ]);

        $reviewed = $this->paymentService->reviewCorrection(
            $correctionRequest,
            $request->user(),
            (bool) $data['approved'],
            $data['remarks'] ?? ''
        );

        return response()->json($reviewed);
    }

    /**
     * List succeeding quarters SOA requests.
     */
    public function listSoaRequests(Request $request): JsonResponse
    {
        $query = SoaRequest::query()
            ->with([
                'taxDeclaration.assessment.application.propertyDetail',
                'requester:id,full_name,username',
                'processedBy:id,full_name,username',
                'statementOfAccount:id,soa_no,status,total_amount_due',
            ]);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($tdId = $request->query('tax_declaration_id')) {
            $query->where('tax_declaration_id', $tdId);
        }

        $requests = $query->orderByDesc('created_at')->get();

        return response()->json($requests);
    }

    /**
     * Cashier requests a new SOA for succeeding quarters from Revenue Clerk.
     */
    public function createSoaRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tax_declaration_id' => ['required', 'string', 'exists:tax_declarations,id'],
            'target_quarter' => ['required', 'integer', 'min:1', 'max:4'],
            'target_year' => ['nullable', 'integer', 'min:' . now()->year, 'max:' . (now()->year + 3)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $currQ = (int) ceil(now()->month / 3);
        $targetYear = !empty($data['target_year'])
            ? (int) $data['target_year']
            : ($currQ === 4 ? (int) now()->year + 1 : (int) now()->year);
        if ($targetYear === (int) now()->year && (int) $data['target_quarter'] < $currQ) {
            throw ValidationException::withMessages([
                'target_quarter' => 'The target quarter must be the current quarter or a later quarter.',
            ]);
        }

        $existingPending = SoaRequest::query()
            ->where('tax_declaration_id', $data['tax_declaration_id'])
            ->where('status', 'Pending')
            ->first();

        if ($existingPending) {
            $existingYear = $existingPending->target_year ?? $targetYear;
            throw ValidationException::withMessages([
                'tax_declaration_id' => "A pending SOA request already exists for this property (Year {$existingYear} covering up to Q{$existingPending->target_quarter}).",
            ]);
        }

        $td = TaxDeclaration::with('assessment.application.taxpayer')->findOrFail($data['tax_declaration_id']);
        $user = $request->user();

        $soaRequest = SoaRequest::create([
            'tax_declaration_id' => $td->id,
            'taxpayer_id' => $td->assessment?->application?->taxpayer_id,
            'requested_by' => $user->id,
            'target_quarter' => (int) $data['target_quarter'],
            'target_year' => $targetYear,
            'reason' => $data['reason'] ?: "Taxpayer requested advance payment for Year {$targetYear} up to Q{$data['target_quarter']}",
            'status' => 'Pending',
        ]);

        $this->notifications->notifyRole(
            UserRole::RevenueClerk,
            'New Succeeding Quarters SOA Request',
            "Cashier {$user->full_name} requested a new SOA for {$td->owner_name} ({$td->td_number}) to pay advance quarters for Year {$targetYear} up to Q{$data['target_quarter']}.",
            'soa_request',
            '/revenue/soas'
        );

        $this->audit->log($user, 'Requested Succeeding Quarters SOA', $td->td_number, "Requested advance SOA for Year {$targetYear} up to Q{$data['target_quarter']} for {$td->owner_name}");

        return response()->json($soaRequest->load(['taxDeclaration', 'requester']), 201);
    }

    /**
     * Revenue Clerk fulfills Cashier's SOA request and generates the new SOA.
     */
    public function fulfillSoaRequest(Request $request, SoaRequest $soaRequest): JsonResponse
    {
        if ($soaRequest->status !== 'Pending') {
            throw ValidationException::withMessages([
                'status' => "This request has already been processed (Status: {$soaRequest->status}).",
            ]);
        }

        $td = $soaRequest->taxDeclaration;
        $user = $request->user();
        $targetYear = $soaRequest->target_year ?: (int) date('Y');

        // Generate SOA including succeeding quarters up to target_quarter / target_year
        $soa = $this->billingService->generateStatementOfAccount($td, $user, [
            'pay_succeeding_quarters' => true,
            'target_year' => $soaRequest->target_year,
            'target_quarter' => $soaRequest->target_quarter,
            'remarks' => "Generated upon Cashier request (Tax Year {$targetYear} up to Q{$soaRequest->target_quarter}) - " . ($soaRequest->reason ?? 'Advance payment'),
        ]);

        $soaRequest->update([
            'status' => 'Fulfilled',
            'statement_of_account_id' => $soa->id,
            'processed_by' => $user->id,
            'processed_at' => now(),
            'clerk_remarks' => $request->input('remarks', 'Generated succeeding quarters SOA as requested'),
        ]);

        $this->notifications->notifyRole(
            UserRole::Cashier,
            'Succeeding Quarters SOA Generated',
            "Revenue Clerk {$user->full_name} generated SOA {$soa->soa_no} for {$td->owner_name} covering up to Q{$soaRequest->target_quarter}. Ready for collection.",
            'soa_fulfilled',
            '/cashier/desk'
        );

        $this->audit->log($user, 'Fulfilled Succeeding Quarters SOA Request', $soa->soa_no, "Generated {$soa->soa_no} for TD {$td->td_number} up to Q{$soaRequest->target_quarter}");

        return response()->json([
            'request' => $soaRequest->fresh(['taxDeclaration', 'statementOfAccount', 'requester', 'processedBy']),
            'statement_of_account' => $soa,
        ]);
    }

    /**
     * Revenue Clerk rejects Cashier's SOA request with a reason.
     */
    public function rejectSoaRequest(Request $request, SoaRequest $soaRequest): JsonResponse
    {
        if ($soaRequest->status !== 'Pending') {
            throw ValidationException::withMessages([
                'status' => "This request has already been processed (Status: {$soaRequest->status}).",
            ]);
        }

        $data = $request->validate([
            'remarks' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $user = $request->user();
        $td = $soaRequest->taxDeclaration;

        $soaRequest->update([
            'status' => 'Rejected',
            'processed_by' => $user->id,
            'processed_at' => now(),
            'clerk_remarks' => $data['remarks'],
        ]);

        $this->notifications->notifyRole(
            UserRole::Cashier,
            'SOA Request Declined',
            "Revenue Clerk {$user->full_name} declined the succeeding quarters SOA request for {$td?->owner_name}: {$data['remarks']}",
            'soa_rejected',
            '/cashier/desk'
        );

        $this->audit->log($user, 'Declined Succeeding Quarters SOA Request', $td?->td_number ?? 'N/A', "Declined request: {$data['remarks']}");

        return response()->json($soaRequest->fresh(['taxDeclaration', 'requester', 'processedBy']));
    }

    /**
     * Reports
     */
    public function dailyReport(Request $request): JsonResponse
    {
        $date = $request->query('date', now()->toDateString());
        $barangay = $request->query('barangay');

        return response()->json($this->reports->dailyReport($date, $barangay));
    }

    public function monthlyReport(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', date('Y'));
        $month = (int) $request->query('month', date('n'));
        $barangay = $request->query('barangay');

        return response()->json($this->reports->monthlyReport($year, $month, $barangay));
    }

    public function annualReport(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', date('Y'));
        $barangay = $request->query('barangay');

        return response()->json($this->reports->annualReport($year, $barangay));
    }

    public function collectionByBarangay(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', date('Y'));
        $barangay = $request->query('barangay');

        return response()->json($this->reports->collectionByBarangay($year, $barangay));
    }

    public function collectionByTaxYear(Request $request): JsonResponse
    {
        $year = (int) $request->query('year', date('Y'));

        return response()->json($this->reports->collectionByTaxYear($year));
    }

    public function delinquentAccounts(Request $request): JsonResponse
    {
        return response()->json($this->reports->delinquentAccounts($request->all()));
    }

    public function officialReceiptRegister(Request $request): JsonResponse
    {
        return response()->json($this->reports->officialReceiptRegister($request->all()));
    }

    /**
     * Billing Settings
     */
    public function getSettings(): JsonResponse
    {
        return response()->json($this->settingsService->all());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'effectiveTaxYear' => ['sometimes', 'integer', 'min:' . now()->year, 'max:2099'],
            'basicRatePct' => ['sometimes', 'numeric', 'min:0.1', 'max:10'],
            'sefRatePct' => ['sometimes', 'numeric', 'min:0.1', 'max:10'],
            'monthlyPenaltyPct' => ['sometimes', 'numeric', 'min:0', 'max:10'],
            'maxPenaltyMonths' => ['sometimes', 'integer', 'min:1', 'max:72'],
            'advanceDiscountPct' => ['sometimes', 'numeric', 'min:0', 'max:50'],
            'promptDiscountPct' => ['sometimes', 'numeric', 'min:0', 'max:50'],
            'quarterDueDates' => ['sometimes', 'array'],
            'orPrefix' => ['sometimes', 'string'],
            'soaPrefix' => ['sometimes', 'string'],
            'billPrefix' => ['sometimes', 'string'],
            'billOrOrdinanceName' => ['nullable', 'string', 'max:255'],
            'changeNote' => ['nullable', 'string', 'max:1000'],
            'changedAt' => ['nullable', 'date'],
        ]);

        $before = $this->settingsService->all();
        $updated = $this->settingsService->update($data, $request->user());
        $billDesc = $data['billOrOrdinanceName'] ?? 'Statutory Update';
        $noteDesc = $data['changeNote'] ?? 'Rates calibrated';
        $this->audit->log($request->user(), 'Updated Statutory Billing Settings', $billDesc, "Bill/Ordinance: {$billDesc} | Note: {$noteDesc}");

        $rateFields = ['basicRatePct', 'sefRatePct', 'monthlyPenaltyPct', 'maxPenaltyMonths', 'advanceDiscountPct', 'promptDiscountPct'];
        $rateChanged = collect($rateFields)->contains(
            fn (string $field) => isset($data[$field]) && (float) $data[$field] !== (float) ($before[$field] ?? 0)
        );
        if ($rateChanged) {
            $effectiveYear = (int) $updated['effectiveTaxYear'];
            foreach ([UserRole::Treasurer, UserRole::RevenueClerk] as $role) {
                $this->notifications->notifyRole(
                    $role,
                    "Billing rates changed for {$effectiveYear}",
                    "New real-property-tax rates are " . ($effectiveYear > now()->year ? 'scheduled' : 'effective') . " for tax year {$effectiveYear}. Previous tax-year rates remain unchanged.",
                    'billing_rates_changed',
                    '/admin/settings'
                );
            }
        }

        return response()->json($updated);
    }
}
