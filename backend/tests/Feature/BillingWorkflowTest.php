<?php

namespace Tests\Feature;

use App\Enums\BillStatus;
use App\Enums\CorrectionStatus;
use App\Enums\PaymentStatus;
use App\Enums\SoaStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\DeclarationChange;
use App\Models\SoaRequest;
use App\Models\StatementOfAccount;
use App\Models\TaxBill;
use App\Models\TaxDeclaration;
use App\Models\Taxpayer;
use App\Models\User;
use App\Services\BillingService;
use App\Services\BillingSettingsService;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BillingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;
    private User $treasurer;
    private User $cashier;
    private User $taxpayerUser;
    private Taxpayer $taxpayer;
    private TaxDeclaration $td;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taxpayer = Taxpayer::create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'email' => 'maria@test.com',
            'address' => 'San Isidro, Magarao',
            'contact' => '09123456789',
        ]);

        $this->taxpayerUser = User::factory()->create([
            'username' => 'taxpayer_user',
            'email' => 'maria@test.com',
            'role' => UserRole::Taxpayer,
            'taxpayer_id' => $this->taxpayer->id,
            'password' => Hash::make('demo'),
        ]);

        $this->clerk = User::factory()->create([
            'username' => 'rev_clerk',
            'role' => UserRole::RevenueClerk,
            'password' => Hash::make('demo'),
        ]);

        $this->treasurer = User::factory()->create([
            'username' => 'treasurer_user',
            'role' => UserRole::Treasurer,
            'password' => Hash::make('demo'),
        ]);

        $this->cashier = User::factory()->create([
            'username' => 'cashier_user',
            'role' => UserRole::Cashier,
            'password' => Hash::make('demo'),
        ]);

        $app = \App\Models\Application::create([
            'intake_ref' => 'APP-2024-0001',
            'taxpayer_id' => $this->taxpayer->id,
            'taxpayer_name' => 'Maria Santos',
            'property_type' => 'Residential',
            'barangay' => 'San Isidro',
            'submission_date' => '2024-01-01',
            'status' => \App\Enums\ApplicationStatus::Active,
        ]);

        $assessment = \App\Models\Assessment::create([
            'application_id' => $app->id,
            'pin' => '026-20-0001-000-00',
            'arp_number' => '026-20-0001',
            'total_market_value' => 1000000.00,
            'total_assessed_value' => 500000.00,
            'taxability_status' => 'Taxable',
            'effective_year' => 2024,
            'effective_quarter' => 1,
            'status' => 'Authorized',
        ]);

        $this->td = TaxDeclaration::create([
            'assessment_id' => $assessment->id,
            'td_number' => 'TD-2024-0001',
            'owner_name' => 'Maria Santos',
            'barangay' => 'San Isidro',
            'total_market_value' => 1000000.00,
            'total_assessed_value' => 500000.00,
            'effectivity_date' => '2024-01-01',
            'status' => 'Active',
        ]);
    }

    public function test_can_generate_tax_bill_with_installments(): void
    {
        Sanctum::actingAs($this->clerk);

        $response = $this->postJson('/api/billing/bills/generate', [
            'tax_declaration_id' => $this->td->id,
            'taxable_year' => 2024,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('tax_bills', [
            'tax_declaration_id' => $this->td->id,
            'taxable_year' => 2024,
            'assessed_value' => 500000.00,
            'basic_tax' => 5000.00,
            'sef_tax' => 5000.00,
            'total_tax' => 10000.00,
            'status' => BillStatus::Unpaid->value,
        ]);

        $bill = TaxBill::first();
        $this->assertCount(4, $bill->installments);
    }

    public function test_soa_with_penalties_requires_treasurer_approval(): void
    {
        Sanctum::actingAs($this->clerk);

        // Generate bill for 2024 (which is past due as of 2026)
        $this->postJson('/api/billing/bills/generate', [
            'tax_declaration_id' => $this->td->id,
            'taxable_year' => 2024,
        ]);

        $response = $this->postJson('/api/billing/soas', [
            'tax_declaration_id' => $this->td->id,
            'as_of_date' => '2026-10-04',
        ]);

        $response->assertCreated();
        $soaId = $response->json('id');

        $soa = StatementOfAccount::find($soaId);
        $this->assertTrue($soa->has_penalty);
        $this->assertEquals(SoaStatus::PendingApproval, $soa->status);

        // Treasurer approves
        Sanctum::actingAs($this->treasurer);
        $approveRes = $this->postJson("/api/billing/soas/{$soaId}/approve", [
            'remarks' => 'Approved by treasurer',
        ]);

        $approveRes->assertOk();
        $this->assertEquals(SoaStatus::Issued->value, $approveRes->json('status'));
    }

    public function test_treasurer_can_deny_soa_and_clerk_can_revise(): void
    {
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2024, $this->clerk);
        $soa = $billingService->generateStatementOfAccount($this->td, $this->clerk, ['as_of_date' => '2026-10-04']);

        Sanctum::actingAs($this->treasurer);
        $denyRes = $this->postJson("/api/billing/soas/{$soa->id}/deny", [
            'reason' => 'Penalty waived for amnesty period',
        ]);
        $denyRes->assertOk();
        $this->assertEquals(SoaStatus::Denied->value, $denyRes->json('status'));

        // Clerk revises
        Sanctum::actingAs($this->clerk);
        $reviseRes = $this->postJson("/api/billing/soas/{$soa->id}/revise", [
            'remarks' => 'Revised with adjusted penalties',
        ]);
        $reviseRes->assertCreated();
        $this->assertEquals(SoaStatus::Superseded, $soa->fresh()->status);
    }

    public function test_cashier_can_preview_and_record_payment(): void
    {
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2024, $this->clerk);
        $soa = $billingService->generateStatementOfAccount($this->td, $this->clerk, ['as_of_date' => '2026-10-04']);
        $billingService->approveSoa($soa, $this->treasurer);

        Sanctum::actingAs($this->cashier);

        // Preview partial payment
        $previewRes = $this->postJson("/api/billing/soas/{$soa->id}/preview-payment", [
            'amount_tendered' => 6000.00,
        ]);
        $previewRes->assertOk();
        $this->assertEquals(6000, (float) $previewRes->json('amount_paid'));

        // Record partial payment
        $payRes = $this->postJson("/api/billing/soas/{$soa->id}/pay", [
            'amount_tendered' => 6000.00,
            'payment_method' => 'Cash',
        ]);
        $payRes->assertCreated();
        $this->assertDatabaseHas('payments', [
            'statement_of_account_id' => $soa->id,
            'amount_paid' => 6000.00,
            'status' => PaymentStatus::Posted->value,
        ]);

        $bill = TaxBill::first();
        $this->assertEquals(BillStatus::Partial, $bill->fresh()->status);
    }

    public function test_payment_correction_request_and_treasurer_approval(): void
    {
        $billingService = app(BillingService::class);
        $paymentService = app(PaymentService::class);

        $billingService->generateBill($this->td, 2024, $this->clerk);
        $soa = $billingService->generateStatementOfAccount($this->td, $this->clerk, ['as_of_date' => '2026-10-04']);
        $billingService->approveSoa($soa, $this->treasurer);
        $payment = $paymentService->recordPayment($soa->fresh(), $this->cashier, [
            'amount_tendered' => 5000.00,
        ]);

        // Cashier requests correction
        Sanctum::actingAs($this->cashier);
        $reqRes = $this->postJson("/api/billing/payments/{$payment->id}/correct", [
            'reason' => 'Wrong receipt issued by mistake',
        ]);
        $reqRes->assertCreated();
        $reqId = $reqRes->json('id');

        // Treasurer reviews and approves cancellation
        Sanctum::actingAs($this->treasurer);
        $reviewRes = $this->postJson("/api/billing/corrections/{$reqId}/review", [
            'approved' => true,
            'remarks' => 'Cancellation approved and reversed',
        ]);
        $reviewRes->assertOk()
            ->assertJsonPath('status', CorrectionStatus::Approved->value);

        // Verify payment is marked Cancelled (never deleted)
        $this->assertEquals(PaymentStatus::Cancelled, $payment->fresh()->status);
    }

    public function test_taxpayer_portal_access_is_restricted_to_own_records(): void
    {
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2024, $this->clerk);

        // Generate first SOA (superseded later)
        $soa1 = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => '2026-02-15',
        ]);

        // Generate second SOA (supersedes the first SOA)
        $soa2 = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => '2026-03-15',
        ]);

        $this->assertEquals(SoaStatus::Superseded, $soa1->fresh()->status);

        Sanctum::actingAs($this->taxpayerUser);

        $duesRes = $this->getJson('/api/portal/dues');
        $duesRes->assertOk()
            ->assertJsonPath('taxpayer.name', 'Maria Santos');

        // Verify superseded SOA is NOT returned to taxpayer
        $soasRes = $this->getJson('/api/portal/soas');
        $soasRes->assertOk();
        $this->assertCount(1, $soasRes->json());
        $this->assertEquals($soa2->id, $soasRes->json('0.id'));
        $this->assertNotEquals('Superseded', $soasRes->json('0.status'));
    }

    public function test_appraisal_authorization_automatically_generates_tax_bill(): void
    {
        $assessor = User::factory()->create([
            'username' => 'assessor_tester',
            'role' => UserRole::MunicipalAssessor,
            'password' => Hash::make('demo'),
        ]);

        $app = \App\Models\Application::create([
            'intake_ref' => 'APP-2026-9999',
            'taxpayer_id' => $this->taxpayer->id,
            'taxpayer_name' => 'Maria Santos',
            'property_type' => 'Residential',
            'barangay' => 'San Isidro',
            'submission_date' => '2026-01-01',
            'status' => \App\Enums\ApplicationStatus::UnderReview,
        ]);

        $assessment = \App\Models\Assessment::create([
            'application_id' => $app->id,
            'pin' => '026-20-9999-000-00',
            'arp_number' => '026-20-9999',
            'total_market_value' => 800000.00,
            'total_assessed_value' => 400000.00,
            'taxability_status' => 'Taxable',
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'status' => 'Approved',
        ]);

        $assessment->items()->create([
            'item_type' => 'Land',
            'classification' => 'Residential',
            'actual_use' => 'Residential',
            'area_sqm' => 400,
            'unit_value' => 2000,
            'base_market_value' => 800000,
            'adjustment_factor_pct' => 0,
            'market_value' => 800000,
            'assessment_level_pct' => 50,
            'assessed_value' => 400000,
            'details' => [],
        ]);

        $workflow = app(\App\Services\AssessmentWorkflowService::class);
        $td = $workflow->authorize($assessment, $assessor);

        $this->assertNotNull($td);
        $this->assertDatabaseHas('tax_bills', [
            'tax_declaration_id' => $td->id,
            'taxable_year' => 2026,
            'assessed_value' => 400000.00,
        ]);
        $this->assertDatabaseHas('tax_bill_installments', [
            'quarter' => 1,
        ]);
    }

    public function test_soa_validity_date_is_always_end_of_current_quarter(): void
    {
        Sanctum::actingAs($this->clerk);
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2024, $this->clerk);

        // Generate with as_of_date in Q1 (Feb 15) -> end of quarter should be Mar 31
        $resQ1 = $this->postJson('/api/billing/soas', [
            'tax_declaration_id' => $this->td->id,
            'as_of_date' => '2026-02-15',
        ]);
        $resQ1->assertCreated();
        $this->assertEquals('2026-03-31', $resQ1->json('valid_until'));

        // Generate with as_of_date in Q4 (Oct 9) -> end of quarter should be Dec 31
        $resQ4 = $this->postJson('/api/billing/soas', [
            'tax_declaration_id' => $this->td->id,
            'as_of_date' => '2026-10-09',
        ]);
        $resQ4->assertCreated();
        $this->assertEquals('2026-12-31', $resQ4->json('valid_until'));
    }

    public function test_tax_bills_filtered_by_prior_year_exclude_properties_created_later(): void
    {
        Sanctum::actingAs($this->clerk);

        // Create a 2026 property
        $app2026 = \App\Models\Application::create([
            'intake_ref' => 'APP-2026-8888',
            'taxpayer_id' => $this->taxpayer->id,
            'taxpayer_name' => 'Maria Santos',
            'property_type' => 'Commercial',
            'barangay' => 'San Isidro',
            'submission_date' => '2026-06-01',
            'status' => \App\Enums\ApplicationStatus::Active,
        ]);
        $assessment2026 = \App\Models\Assessment::create([
            'application_id' => $app2026->id,
            'pin' => '026-20-8888-000-00',
            'arp_number' => '026-20-8888',
            'total_market_value' => 2000000.00,
            'total_assessed_value' => 1000000.00,
            'taxability_status' => 'Taxable',
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'status' => 'Authorized',
        ]);
        $td2026 = TaxDeclaration::create([
            'assessment_id' => $assessment2026->id,
            'td_number' => 'TD-2026-8888',
            'owner_name' => 'Maria Santos',
            'barangay' => 'San Isidro',
            'total_market_value' => 2000000.00,
            'total_assessed_value' => 1000000.00,
            'effectivity_date' => '2026-01-01',
            'status' => 'Active',
        ]);

        // Attempting to generate a bill for 2024 on 2026 property should be rejected
        $genRes = $this->postJson('/api/billing/bills/generate', [
            'tax_declaration_id' => $td2026->id,
            'taxable_year' => 2024,
        ]);
        $genRes->assertStatus(422);

        // Filter listBills by 2024: Should NOT show TD-2026-8888
        $list2024 = $this->getJson('/api/billing/bills?year=2024');
        $list2024->assertOk();
        $billTdNumbers2024 = collect($list2024->json('data'))->pluck('tax_declaration.td_number');
        $this->assertFalse($billTdNumbers2024->contains('TD-2026-8888'));

        // Generate bill for 2026 on 2026 property
        $gen2026 = $this->postJson('/api/billing/bills/generate', [
            'tax_declaration_id' => $td2026->id,
            'taxable_year' => 2026,
        ]);
        $gen2026->assertCreated();

        // Filter listBills by 2026: Should show TD-2026-8888
        $list2026 = $this->getJson('/api/billing/bills?year=2026');
        $list2026->assertOk();
        $billTdNumbers2026 = collect($list2026->json('data'))->pluck('tax_declaration.td_number');
        $this->assertTrue($billTdNumbers2026->contains('TD-2026-8888'));
    }

    public function test_generating_soa_sends_notification_and_payment_reminder(): void
    {
        Sanctum::actingAs($this->clerk);
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2024, $this->clerk);

        $res = $this->postJson('/api/billing/soas', [
            'tax_declaration_id' => $this->td->id,
            'as_of_date' => '2026-10-09',
        ]);
        $res->assertCreated();
        $soaId = $res->json('id');
        $soa = StatementOfAccount::findOrFail($soaId);

        // Verify notification exists for taxpayer in taxpayer_notifications
        $this->assertDatabaseHas('taxpayer_notifications', [
            'taxpayer_id' => $this->taxpayer->id,
            'subject' => "Statement of Account Generated: {$soa->soa_no}",
        ]);

        // Verify notification exists for clerk in user_notifications
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $this->clerk->id,
            'type' => 'soa_generated',
        ]);
    }

    public function test_soa_only_generates_for_unpaid_years_and_does_not_charge_years_before_entry_in_system(): void
    {
        Sanctum::actingAs($this->clerk);

        // Property entered the system in 2026
        $app2026 = \App\Models\Application::create([
            'intake_ref' => 'APP-2026-7777',
            'taxpayer_id' => $this->taxpayer->id,
            'taxpayer_name' => 'Maria Santos',
            'property_type' => 'Residential',
            'barangay' => 'San Isidro',
            'submission_date' => '2026-01-15',
            'status' => \App\Enums\ApplicationStatus::Active,
        ]);
        $assessment2026 = \App\Models\Assessment::create([
            'application_id' => $app2026->id,
            'pin' => '026-20-7777-000-00',
            'arp_number' => '026-20-7777',
            'total_market_value' => 1000000.00,
            'total_assessed_value' => 500000.00,
            'taxability_status' => 'Taxable',
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'status' => 'Authorized',
        ]);
        $td2026 = TaxDeclaration::create([
            'assessment_id' => $assessment2026->id,
            'td_number' => 'TD-2026-7777',
            'owner_name' => 'Maria Santos',
            'barangay' => 'San Isidro',
            'total_market_value' => 1000000.00,
            'total_assessed_value' => 500000.00,
            'effectivity_date' => '2026-01-01',
            'status' => 'Active',
        ]);

        // Generate SOA as of 2026-10-09
        $res = $this->postJson('/api/billing/soas', [
            'tax_declaration_id' => $td2026->id,
            'as_of_date' => '2026-10-09',
        ]);
        $res->assertCreated();
        $soa = StatementOfAccount::with('items')->find($res->json('id'));

        // Ensure ALL items in SOA are strictly for Year 2026 (never 2024 or 2025)
        $yearsBilled = $soa->items->pluck('taxable_year')->unique()->values();
        $this->assertEquals([2026], $yearsBilled->all());

        // Ensure no tax bills for years before 2026 exist for this property
        $billsPrior = TaxBill::where('tax_declaration_id', $td2026->id)
            ->where('taxable_year', '<', 2026)
            ->count();
        $this->assertEquals(0, $billsPrior);
    }

    public function test_soa_can_include_or_exclude_succeeding_quarters(): void
    {
        Sanctum::actingAs($this->clerk);
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2026, $this->clerk);

        // 1. By default in Q1 (Feb 15) without succeeding quarters -> only Q1 is billed
        $resCurrent = $this->postJson('/api/billing/soas', [
            'tax_declaration_id' => $this->td->id,
            'as_of_date' => '2026-02-15',
            'pay_succeeding_quarters' => false,
        ]);
        $resCurrent->assertCreated();
        $soaCurrent = StatementOfAccount::with('items')->find($resCurrent->json('id'));
        $quartersCurrent = $soaCurrent->items->where('taxable_year', 2026)->pluck('quarter')->values();
        $this->assertEquals([1], $quartersCurrent->all());

        // 2. When taxpayer wants to pay for succeeding quarters (e.g. Full Year Q4) -> Q1..Q4 are billed
        $resSucceeding = $this->postJson('/api/billing/soas', [
            'tax_declaration_id' => $this->td->id,
            'as_of_date' => '2026-02-15',
            'pay_succeeding_quarters' => true,
            'target_quarter' => 4,
        ]);
        $resSucceeding->assertCreated();
        $soaSucceeding = StatementOfAccount::with('items')->find($resSucceeding->json('id'));
        $quartersSucceeding = $soaSucceeding->items->where('taxable_year', 2026)->pluck('quarter')->values();
        $this->assertEquals([1, 2, 3, 4], $quartersSucceeding->all());
    }

    public function test_revenue_clerk_cannot_pay_and_only_cashier_can_record_payment(): void
    {
        Sanctum::actingAs($this->clerk);
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2026, $this->clerk);

        // Generate SOA for all 4 quarters
        $soa = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => '2026-01-15',
            'pay_succeeding_quarters' => true,
            'target_quarter' => 4,
        ]);

        if ($soa->has_penalty) {
            $billingService->approveSoa($soa, $this->treasurer, 'Approved by Treasurer');
        }

        // Revenue Clerk attempts preview payment -> 403 Forbidden
        $previewRes = $this->postJson("/api/billing/soas/{$soa->id}/preview-payment", [
            'amount_tendered' => 50000,
            'payment_date' => '2026-01-15',
        ]);
        $previewRes->assertForbidden();

        // Revenue Clerk attempts record payment -> 403 Forbidden
        $payRes = $this->postJson("/api/billing/soas/{$soa->id}/pay", [
            'amount_tendered' => 50000,
            'payment_method' => 'Cash',
            'payment_date' => '2026-01-15',
        ]);
        $payRes->assertForbidden();

        // Cashier has exclusive access to money collection
        Sanctum::actingAs($this->cashier);

        $cashierPreview = $this->postJson("/api/billing/soas/{$soa->id}/preview-payment", [
            'amount_tendered' => 50000,
            'payment_date' => '2026-01-15',
        ]);
        $cashierPreview->assertOk();

        $cashierPay = $this->postJson("/api/billing/soas/{$soa->id}/pay", [
            'amount_tendered' => 50000,
            'payment_method' => 'Cash',
            'payment_date' => '2026-01-15',
        ]);
        $cashierPay->assertCreated();
        $this->assertNotEmpty($cashierPay->json('or_number'));
        $this->assertEquals('Posted', $cashierPay->json('status'));
    }

    public function test_delinquent_accounts_only_includes_unpaid_in_a_year_or_more(): void
    {
        Sanctum::actingAs($this->clerk);
        $billingService = app(BillingService::class);

        // Case 1: Tax bill for current year (2026). Overdue by < 12 months (e.g. Q1 due in March, checked in October 2026 = ~7 months late).
        $billingService->generateBill($this->td, 2026, $this->clerk);

        $reportRes = $this->getJson('/api/billing/reports/delinquents?as_of_date=2026-10-09');
        $reportRes->assertOk();
        // Since it's only 2026 (same year, < 12 months late), it must NOT be counted as delinquent
        $this->assertEquals(0, $reportRes->json('total_delinquent_properties'));
        $this->assertCount(0, $reportRes->json('properties'));

        // Case 2: Now add a prior year bill (2025) which is unpaid for a year or more
        $this->td->update(['created_at' => '2025-01-01']);
        $billingService->generateBill($this->td, 2025, $this->clerk);

        $reportRes2 = $this->getJson('/api/billing/reports/delinquents?as_of_date=2026-10-09');
        $reportRes2->assertOk();
        // Now it has unpaid dues from prior year / >= 12 months, so it is delinquent
        $this->assertEquals(1, $reportRes2->json('total_delinquent_properties'));
        $this->assertCount(1, $reportRes2->json('properties'));
    }

    public function test_cashier_search_and_property_dues_does_not_show_pending_approval_soa(): void
    {
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2024, $this->clerk);

        // Generate SOA with penalty so status is PendingApproval
        $soa = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => '2026-10-09',
        ]);
        $this->assertEquals(SoaStatus::PendingApproval, $soa->status);

        // Revenue Clerk sees active_soa with PendingApproval
        Sanctum::actingAs($this->clerk);
        $clerkSearch = $this->getJson('/api/billing/search');
        $clerkSearch->assertOk();
        $clerkProp = collect($clerkSearch->json())->firstWhere('tax_declaration_id', $this->td->id);
        $this->assertNotNull($clerkProp['active_soa']);
        $this->assertEquals('PendingApproval', $clerkProp['active_soa']['status']);

        // Cashier MUST NOT see PendingApproval as active_soa
        Sanctum::actingAs($this->cashier);
        $cashierSearch = $this->getJson('/api/billing/search');
        $cashierSearch->assertOk();
        $this->assertNotEmpty($cashierSearch->json());
        $cashierProp = collect($cashierSearch->json())->firstWhere('tax_declaration_id', $this->td->id);
        $this->assertNull($cashierProp['active_soa']);

        $cashierDues = $this->getJson("/api/billing/properties/{$this->td->id}/dues");
        $cashierDues->assertOk();
        $this->assertNull($cashierDues->json('active_soa'));

        // Once Treasurer approves it to Issued:
        $billingService->approveSoa($soa, $this->treasurer, 'Approved');
        $this->assertEquals(SoaStatus::Issued, $soa->fresh()->status);

        // Now Cashier sees it as Issued
        $cashierSearchAfter = $this->getJson('/api/billing/search');
        $cashierSearchAfter->assertOk();
        $cashierPropAfter = collect($cashierSearchAfter->json())->firstWhere('tax_declaration_id', $this->td->id);
        $this->assertNotNull($cashierPropAfter['active_soa']);
        $this->assertEquals('Issued', $cashierPropAfter['active_soa']['status']);
    }

    public function test_future_year_bill_does_not_inflate_current_outstanding_balance(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00'));

        try {
            $billingService = app(BillingService::class);
            $billingService->generateBill($this->td, 2026, $this->clerk);
            $billingService->generateBill($this->td, 2027, $this->clerk);

            $soa = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
                'as_of_date' => '2026-12-01',
            ]);
            if ($soa->status === SoaStatus::PendingApproval) {
                $billingService->approveSoa($soa, $this->treasurer);
                $soa = $soa->fresh();
            }

            $payment = app(PaymentService::class)->recordPayment($soa, $this->cashier, [
                'amount_tendered' => (float) $soa->total_amount_due,
                'payment_method' => 'Cash',
                'payment_date' => '2026-12-01',
            ]);

            $this->assertEquals(0, (float) $payment->balance_after);

            Sanctum::actingAs($this->cashier);

            $searchRes = $this->getJson('/api/billing/search')->assertOk();
            $property = collect($searchRes->json())->firstWhere('tax_declaration_id', $this->td->id);
            $this->assertEquals('Fully Paid', $property['payment_status']);
            $this->assertEquals(0, $property['outstanding_principal']);

            $duesRes = $this->getJson("/api/billing/properties/{$this->td->id}/dues")->assertOk();
            $this->assertEquals('Fully Paid', $duesRes->json('property.payment_status'));
            $this->assertEquals(0, $duesRes->json('property.outstanding_principal'));

            $receiptRes = $this->getJson("/api/billing/receipts/{$payment->id}")->assertOk();
            $this->assertEquals(0, $receiptRes->json('balance_after'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_treasurer_can_search_and_view_taxpayer_property_register(): void
    {
        $secondApplication = \App\Models\Application::create([
            'intake_ref' => 'APP-2024-0002',
            'taxpayer_id' => $this->taxpayer->id,
            'taxpayer_name' => 'Maria Santos',
            'property_type' => 'Residential',
            'barangay' => 'San Isidro',
            'submission_date' => '2024-01-02',
            'status' => \App\Enums\ApplicationStatus::Active,
        ]);
        $secondAssessment = \App\Models\Assessment::create([
            'application_id' => $secondApplication->id,
            'pin' => '026-20-0002-000-00',
            'arp_number' => '026-20-0002',
            'total_market_value' => 750000.00,
            'total_assessed_value' => 375000.00,
            'taxability_status' => 'Taxable',
            'effective_year' => 2024,
            'effective_quarter' => 1,
            'status' => 'Authorized',
        ]);
        $secondTd = TaxDeclaration::create([
            'assessment_id' => $secondAssessment->id,
            'td_number' => 'TD-2024-0002',
            'owner_name' => 'Maria Santos',
            'barangay' => 'San Isidro',
            'total_market_value' => 750000.00,
            'total_assessed_value' => 375000.00,
            'effectivity_date' => '2024-01-01',
            'status' => 'Active',
        ]);

        $currentYear = (int) now()->year;
        $billingService = app(BillingService::class);
        $currentBill = $billingService->generateBill($this->td, $currentYear, $this->clerk);
        $billingService->generateBill($this->td, $currentYear + 1, $this->clerk);

        Sanctum::actingAs($this->treasurer);
        $pageOne = $this->getJson('/api/treasurer/taxpayers?q=Maria&per_page=1')->assertOk();
        $pageOne->assertJsonPath('total', 2);
        $pageOne->assertJsonPath('last_page', 2);
        $row = $pageOne->json('data.0');
        $this->assertEquals($currentBill->total_tax, $row['outstanding_principal']);

        $pageTwo = $this->getJson('/api/treasurer/taxpayers?q=Maria&per_page=1&page=2')->assertOk();
        $this->assertNotEquals($row['tax_declaration_id'], $pageTwo->json('data.0.tax_declaration_id'));

        $details = $this->getJson("/api/treasurer/taxpayers/{$this->td->id}")->assertOk();
        $details->assertJsonPath('property.td_number', $this->td->td_number);
        $this->assertTrue(collect($details->json('bills'))->contains('is_future_year', true));

        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/treasurer/taxpayers')->assertForbidden();
    }

    public function test_taxpayer_soa_detail_shows_advance_payment_discount_estimate(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00'));

        try {
            $soa = app(BillingService::class)->generateStatementOfAccount($this->td, $this->clerk, [
                'as_of_date' => '2026-12-01',
                'pay_succeeding_quarters' => true,
                'target_year' => 2027,
                'target_quarter' => 4,
            ]);

            Sanctum::actingAs($this->taxpayerUser);
            $response = $this->getJson("/api/billing/soas/{$soa->id}")->assertOk();
            $advanceItem = collect($response->json('items'))->firstWhere('taxable_year', 2027);

            $this->assertNotNull($advanceItem);
            $this->assertEquals('Advance', $advanceItem['estimated_discount_type']);
            $this->assertGreaterThan(0, $advanceItem['estimated_discount_amount']);
            $this->assertGreaterThan(0, $response->json('estimated_advance_discount_total'));
            $this->assertEquals(
                round((float) $response->json('total_amount_due') - (float) $response->json('estimated_discount_total'), 2),
                (float) $response->json('estimated_amount_due')
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_taxpayer_portal_total_to_pay_includes_active_soa_discounts(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00'));

        try {
            $soa = app(BillingService::class)->generateStatementOfAccount($this->td, $this->clerk, [
                'as_of_date' => '2026-12-01',
                'pay_succeeding_quarters' => true,
                'target_year' => 2027,
                'target_quarter' => 4,
            ]);

            Sanctum::actingAs($this->taxpayerUser);
            $response = $this->getJson('/api/portal/dues')->assertOk();
            $property = collect($response->json('properties'))->firstWhere('tax_declaration_id', $this->td->id);

            $this->assertNotNull($property);
            $this->assertEquals($soa->id, $property['active_soa']['id']);
            $this->assertGreaterThan(0, $property['estimated_discount_total']);
            $this->assertEquals(
                round($property['total_due_before_discounts'] - $property['estimated_discount_total'], 2),
                $property['total_due']
            );
            $this->assertEquals($property['total_due'], $response->json('total_outstanding'));
            $this->assertEquals(
                round(
                    $response->json('total_outstanding_before_discounts')
                    - $response->json('estimated_discount_total'),
                    2
                ),
                $response->json('total_outstanding')
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_taxpayer_portal_total_to_pay_applies_current_bill_discounts_without_active_soa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 10:00:00'));

        try {
            app(BillingService::class)->generateBill($this->td, 2026, $this->clerk);

            Sanctum::actingAs($this->taxpayerUser);
            $response = $this->getJson('/api/portal/dues')->assertOk();
            $property = collect($response->json('properties'))->firstWhere('tax_declaration_id', $this->td->id);

            $this->assertNotNull($property);
            $this->assertNull($property['active_soa']);
            $this->assertGreaterThan(0, $property['estimated_discount_total']);
            $this->assertEquals(
                round($property['total_due_before_discounts'] - $property['estimated_discount_total'], 2),
                $property['total_due']
            );
            $this->assertEquals($property['total_due'], $response->json('total_outstanding'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_billing_search_and_property_dues_return_correct_payment_status(): void
    {
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, 2026, $this->clerk);

        Sanctum::actingAs($this->cashier);

        // 1. Initially all installments are unpaid -> "Unpaid"
        $searchRes = $this->getJson('/api/billing/search');
        $searchRes->assertOk();
        $prop = collect($searchRes->json())->firstWhere('tax_declaration_id', $this->td->id);
        $this->assertEquals('Unpaid', $prop['payment_status']);

        $duesRes = $this->getJson("/api/billing/properties/{$this->td->id}/dues");
        $duesRes->assertOk();
        $this->assertEquals('Unpaid', $duesRes->json('property.payment_status'));

        // 2. Pay one installment (Q1) -> "Partial"
        $soa = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => '2026-01-15',
        ]);
        if ($soa->status === SoaStatus::PendingApproval) {
            $billingService->approveSoa($soa, $this->treasurer);
            $soa = $soa->fresh();
        }
        $this->assertEquals(SoaStatus::Issued, $soa->status);

        $paymentService = app(PaymentService::class);

        // Record partial payment (for example 500)
        $paymentService->recordPayment($soa, $this->cashier, [
            'amount_tendered' => 500,
            'payment_method' => 'Cash',
            'payment_date' => '2026-01-15',
        ]);

        $searchResPartial = $this->getJson('/api/billing/search');
        $searchResPartial->assertOk();
        $propPartial = collect($searchResPartial->json())->firstWhere('tax_declaration_id', $this->td->id);
        $this->assertEquals('Partial', $propPartial['payment_status']);

        $duesResPartial = $this->getJson("/api/billing/properties/{$this->td->id}/dues");
        $duesResPartial->assertOk();
        $this->assertEquals('Partial', $duesResPartial->json('property.payment_status'));

        // 3. Settle remaining balance including succeeding quarters -> "Fully Paid"
        $soaRemaining = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => '2026-01-15',
            'pay_succeeding_quarters' => true,
        ]);
        if ($soaRemaining->status === SoaStatus::PendingApproval) {
            $billingService->approveSoa($soaRemaining, $this->treasurer);
            $soaRemaining = $soaRemaining->fresh();
        }
        $paymentService->recordPayment($soaRemaining, $this->cashier, [
            'amount_tendered' => (float) $soaRemaining->total_amount_due,
            'payment_method' => 'Cash',
            'payment_date' => '2026-01-15',
        ]);

        $searchResFull = $this->getJson('/api/billing/search');
        $searchResFull->assertOk();
        $propFull = collect($searchResFull->json())->firstWhere('tax_declaration_id', $this->td->id);
        $this->assertEquals('Fully Paid', $propFull['payment_status']);

        $duesResFull = $this->getJson("/api/billing/properties/{$this->td->id}/dues");
        $duesResFull->assertOk();
        $this->assertEquals('Fully Paid', $duesResFull->json('property.payment_status'));
    }

    public function test_cashier_can_request_succeeding_quarters_soa_and_clerk_fulfills_it(): void
    {
        // 1. Cashier logs in and requests a succeeding quarters SOA covering up to Q4
        Sanctum::actingAs($this->cashier);

        $createRes = $this->postJson('/api/billing/soa-requests', [
            'tax_declaration_id' => $this->td->id,
            'target_quarter' => 4,
            'reason' => 'Taxpayer requests advance payment for full year 2026',
        ]);

        $createRes->assertCreated();
        $this->assertEquals('Pending', $createRes->json('status'));
        $this->assertEquals(4, $createRes->json('target_quarter'));
        $requestId = $createRes->json('id');

        // Cannot create duplicate pending request for same property
        $duplicateRes = $this->postJson('/api/billing/soa-requests', [
            'tax_declaration_id' => $this->td->id,
            'target_quarter' => 4,
            'reason' => 'Another request',
        ]);
        $duplicateRes->assertStatus(422);

        // Cashier sees pending SOA request in property dues
        $duesRes = $this->getJson("/api/billing/properties/{$this->td->id}/dues");
        $duesRes->assertOk();
        $this->assertNotNull($duesRes->json('pending_soa_request'));
        $this->assertEquals($requestId, $duesRes->json('pending_soa_request.id'));

        // 2. Revenue clerk views request list
        Sanctum::actingAs($this->clerk);

        $listRes = $this->getJson('/api/billing/soa-requests?status=Pending');
        $listRes->assertOk();
        $this->assertNotEmpty($listRes->json());
        $matching = collect($listRes->json())->firstWhere('id', $requestId);
        $this->assertNotNull($matching);

        // 3. Revenue clerk fulfills the request
        $fulfillRes = $this->postJson("/api/billing/soa-requests/{$requestId}/fulfill", [
            'remarks' => 'Approved full year advance payment request',
        ]);

        $fulfillRes->assertOk();
        $this->assertEquals('Fulfilled', $fulfillRes->json('request.status'));
        $newSoaId = $fulfillRes->json('statement_of_account.id');
        $this->assertNotNull($newSoaId);

        // 4. If the property has overdue penalties from prior years, Treasurer approves the SOA
        if ($fulfillRes->json('statement_of_account.status') === SoaStatus::PendingApproval->value) {
            $soaModel = StatementOfAccount::findOrFail($newSoaId);
            app(BillingService::class)->approveSoa($soaModel, $this->treasurer);
        }

        // Cashier re-checks property dues: no longer pending, and new active SOA is ready
        Sanctum::actingAs($this->cashier);

        $duesAfter = $this->getJson("/api/billing/properties/{$this->td->id}/dues");
        $duesAfter->assertOk();
        $this->assertNull($duesAfter->json('pending_soa_request'));
        $this->assertEquals($newSoaId, $duesAfter->json('active_soa.id'));
        $this->assertEquals(SoaStatus::Issued->value, $duesAfter->json('active_soa.status'));

        // 5. Cashier can immediately collect payment against the fulfilled succeeding quarters SOA
        $payRes = $this->postJson("/api/billing/soas/{$newSoaId}/pay", [
            'payor_name' => 'Maria Santos',
            'amount_tendered' => (float) $duesAfter->json('active_soa.total_amount_due'),
            'payment_method' => 'Cash',
            'payment_date' => '2026-01-15',
        ]);
        $payRes->assertCreated();
        $this->assertNotNull($payRes->json('or_number'));
    }

    public function test_advance_payment_in_q4_bills_next_year_with_advance_discount(): void
    {
        $billingService = app(BillingService::class);
        // Ensure 2026 bill is paid first so property has settled current year
        $billingService->generateBill($this->td, 2026, $this->clerk);
        $soa2026 = $billingService->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => '2026-10-10',
            'pay_succeeding_quarters' => false,
        ]);
        if ($soa2026->has_penalty) {
            $billingService->approveSoa($soa2026, $this->treasurer);
        }

        // Cashier pays 2026 dues
        Sanctum::actingAs($this->cashier);
        $this->postJson("/api/billing/soas/{$soa2026->id}/pay", [
            'amount_tendered' => 60000,
            'payment_method' => 'Cash',
            'payment_date' => '2026-10-10',
        ])->assertCreated();

        // Now in Q4 (October 2026), taxpayer wants to pay in advance for NEXT YEAR (2027) Full Year
        $requestRes = $this->postJson('/api/billing/soa-requests', [
            'tax_declaration_id' => $this->td->id,
            'target_year' => 2027,
            'target_quarter' => 4,
            'reason' => 'Advance full-year payment for Tax Year 2027',
        ]);
        $requestRes->assertCreated();
        $this->assertEquals(2027, $requestRes->json('target_year'));
        $this->assertEquals(4, $requestRes->json('target_quarter'));
        $requestId = $requestRes->json('id');

        // Revenue Clerk fulfills the advance request
        Sanctum::actingAs($this->clerk);
        $fulfillRes = $this->postJson("/api/billing/soa-requests/{$requestId}/fulfill");
        $fulfillRes->assertOk();
        $advanceSoaId = $fulfillRes->json('statement_of_account.id');

        $advanceSoa = StatementOfAccount::with('items')->find($advanceSoaId);
        $this->assertNotNull($advanceSoa);
        // All items in the advance SOA belong to Taxable Year 2027!
        $this->assertTrue($advanceSoa->items->every(fn ($i) => $i->taxable_year === 2027));
        $this->assertEquals([1, 2, 3, 4], $advanceSoa->items->pluck('quarter')->all());

        // Cashier previews payment on 2026-10-10 (before Jan 1, 2027)
        Sanctum::actingAs($this->cashier);
        $previewRes = $this->postJson("/api/billing/soas/{$advanceSoaId}/preview-payment", [
            'amount_tendered' => 50000,
            'payment_date' => '2026-10-10',
        ]);
        $previewRes->assertOk();

        // 20% Statutory Advance Discount is applied!
        $this->assertGreaterThan(0, $previewRes->json('total_discount'));
        $allocations = $previewRes->json('allocations');
        $this->assertEquals(4, count($allocations));
        foreach ($allocations as $alloc) {
            $this->assertEquals(2027, $alloc['taxable_year']);
            $this->assertEquals('Advance', $alloc['discount_type']);
        }

        // Cashier records payment for advance 2027 SOA
        $payRes = $this->postJson("/api/billing/soas/{$advanceSoaId}/pay", [
            'amount_tendered' => 50000,
            'payment_method' => 'Cash',
            'payment_date' => '2026-10-10',
        ]);
        $payRes->assertCreated();
        $this->assertEquals('Posted', $payRes->json('status'));
        $this->assertNotEmpty($payRes->json('or_number'));
    }

    public function test_future_rate_version_does_not_change_existing_or_prior_year_bills(): void
    {
        $year = (int) now()->year;
        $billingService = app(BillingService::class);
        $currentBill = $billingService->generateBill($this->td, $year, $this->clerk);

        app(BillingSettingsService::class)->update([
            'effectiveTaxYear' => $year + 1,
            'basicRatePct' => 2.0,
            'sefRatePct' => 1.5,
            'changeNote' => 'Future-year rate revision',
        ], $this->clerk);

        $futureBill = $billingService->generateBill($this->td, $year + 1, $this->clerk);
        $this->assertEquals(10000.00, (float) $currentBill->fresh()->total_tax);
        $this->assertEquals(17500.00, (float) $futureBill->total_tax);
        $this->assertNotNull($futureBill->billing_rate_version_id);
    }

    public function test_declaration_change_only_affects_bills_from_its_effective_year(): void
    {
        $year = (int) now()->year;
        $billingService = app(BillingService::class);
        $currentBill = $billingService->generateBill($this->td, $year, $this->clerk);
        $assessment = $this->td->assessment;

        DeclarationChange::query()->create([
            'tax_declaration_id' => $this->td->id,
            'effective_year' => $year + 1,
            'effective_quarter' => 1,
            'change_type' => 'Increase',
            'status' => 'Scheduled',
            'reason' => 'Scheduled reassessment',
            'previous_market_value' => 1000000,
            'new_market_value' => 1500000,
            'previous_assessed_value' => 500000,
            'new_assessed_value' => 750000,
        ]);
        $assessment->update(['total_market_value' => 1500000, 'total_assessed_value' => 750000]);
        $this->td->update(['total_market_value' => 1500000, 'total_assessed_value' => 750000]);

        $futureBill = $billingService->generateBill($this->td->fresh(), $year + 1, $this->clerk);

        $this->assertEquals(10000.00, (float) $currentBill->fresh()->total_tax);
        $this->assertEquals(500000.00, (float) $currentBill->fresh()->assessed_value);
        $this->assertEquals(15000.00, (float) $futureBill->total_tax);
        $this->assertEquals(750000.00, (float) $futureBill->assessed_value);
    }

    public function test_reassessment_creates_and_advances_declaration_change_status(): void
    {
        $assessor = User::factory()->create([
            'username' => 'municipal_assessor',
            'role' => UserRole::MunicipalAssessor,
        ]);
        Sanctum::actingAs($assessor);
        $response = $this->postJson("/api/applications/{$this->td->assessment->application_id}/reassessments", [
            'adjustment_pct' => 10,
            'reassessment_type' => 'Increase',
            'reason' => 'Scheduled valuation change',
            'effective_year' => now()->year + 1,
            'effective_quarter' => 1,
        ]);
        $response->assertCreated();
        $reassessmentId = $response->json('id');

        $this->assertDatabaseHas('declaration_changes', [
            'reassessment_id' => $reassessmentId,
            'status' => 'Pending',
            'effective_year' => now()->year + 1,
        ]);

        $this->postJson("/api/reassessments/{$reassessmentId}/approve", [
            'remarks' => 'Approved for next tax year',
        ])->assertOk();

        $this->assertDatabaseHas('declaration_changes', [
            'reassessment_id' => $reassessmentId,
            'status' => 'Scheduled',
        ]);
        $this->assertEquals(2024, $this->td->assessment->fresh()->effective_year);
    }

    public function test_advance_estimate_includes_overdue_current_and_three_future_full_years(): void
    {
        $year = (int) now()->year;
        $billingService = app(BillingService::class);
        $billingService->generateBill($this->td, $year - 2, $this->clerk);

        $estimate = $billingService->estimateAdvancePayment($this->td, Carbon::create($year, 10, 10));
        $years = collect($estimate['years'])->pluck('taxable_year')->all();

        $this->assertContains($year - 2, $years);
        $this->assertContains($year, $years);
        $this->assertContains($year + 1, $years);
        $this->assertContains($year + 2, $years);
        $this->assertContains($year + 3, $years);
        $this->assertGreaterThan(0, $estimate['overdue_balance']);
        $this->assertGreaterThan(0, $estimate['total_payable']);
    }

    public function test_advance_estimate_stops_at_selected_tax_year_and_quarter(): void
    {
        $year = (int) now()->year;
        $estimate = app(BillingService::class)->estimateAdvancePayment(
            $this->td,
            Carbon::create($year, 10, 10),
            $year + 1,
            2,
        );
        $selectedYear = collect($estimate['years'])->firstWhere('taxable_year', $year + 1);

        $this->assertEquals($year + 1, $estimate['target_year']);
        $this->assertEquals(2, $estimate['target_quarter']);
        $this->assertEquals(2, $selectedYear['through_quarter']);
        $this->assertEquals(5000.00, $selectedYear['principal']);
        $this->assertFalse(collect($estimate['years'])->contains('taxable_year', $year + 2));
    }

    public function test_advance_soa_cannot_exceed_three_full_future_years(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(BillingService::class)->generateStatementOfAccount($this->td, $this->clerk, [
            'as_of_date' => now()->toDateString(),
            'target_year' => now()->year + 4,
            'target_quarter' => 4,
        ]);
    }

    public function test_annual_tax_bill_command_generates_missing_bill_without_issuing_soa(): void
    {
        $year = now()->year;
        $arguments = ['--year' => $year];

        $this->artisan('billing:generate-annual-bills', $arguments)->assertSuccessful();

        $this->assertDatabaseHas('tax_bills', [
            'tax_declaration_id' => $this->td->id,
            'taxable_year' => $year,
            'generated_by' => null,
            'status' => BillStatus::Unpaid->value,
        ]);
        $this->assertDatabaseCount('tax_bills', 1);
        $this->assertDatabaseCount('tax_bill_installments', 4);
        $this->assertDatabaseCount('statements_of_account', 0);

        $this->artisan('billing:generate-annual-bills', $arguments)->assertSuccessful();

        $this->assertDatabaseCount('tax_bills', 1);
    }
}
