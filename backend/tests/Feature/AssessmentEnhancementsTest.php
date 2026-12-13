<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\ApplicationPropertyDetail;
use App\Models\Assessment;
use App\Models\AssessmentLevelRule;
use App\Models\BillingRateVersion;
use App\Models\Taxpayer;
use App\Models\User;
use App\Services\AppraisalCalculationService;
use App\Services\AssessmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssessmentEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;
    private User $assessor;
    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clerk = User::factory()->create([
            'role' => UserRole::AssessmentClerk,
            'full_name' => 'Clerk Maria Santos',
            'username' => 'clerk_maria',
        ]);

        $this->assessor = User::factory()->create([
            'role' => UserRole::MunicipalAssessor,
            'full_name' => 'Assessor Juan Dela Cruz',
            'username' => 'assessor_juan',
        ]);

        $taxpayer = Taxpayer::create([
            'first_name' => 'Pedro',
            'last_name' => 'Penduko',
            'tin' => '123-456-789-000',
            'address' => 'Barangay Poblacion',
            'contact' => '09171234567',
            'email' => 'pedro@example.com',
        ]);

        $this->application = Application::create([
            'intake_ref' => 'APP-2026-0001',
            'taxpayer_id' => $taxpayer->id,
            'taxpayer_name' => 'Pedro Penduko',
            'property_type' => 'Agricultural',
            'barangay' => 'Poblacion',
            'submission_date' => now()->toDateString(),
            'status' => ApplicationStatus::Active,
            'tax_exempt' => false,
            'created_by' => $this->clerk->id,
        ]);

        ApplicationPropertyDetail::create([
            'application_id' => $this->application->id,
            'pin' => '026-20-0001-001',
            'arp_number' => '026-20-0001',
            'land_classification' => 'Agricultural',
            'actual_use' => 'Agricultural',
            'total_area' => 5000.00,
        ]);
    }

    public function test_plants_and_trees_automatic_pricing_by_species_and_age(): void
    {
        $calculator = app(AppraisalCalculationService::class);

        // Unambiguous age boundaries: [0, 10), [10, 20), ..., [90, 100), [100, 65535]
        $coconutYoung = $calculator->getPlantUnitValue('Coconut', 0);
        $this->assertEquals(350.00, $coconutYoung['unit_value']);
        $this->assertSame('Non-bearing', $coconutYoung['bearing_status']);
        $this->assertSame('0-10 years', $coconutYoung['age_bracket']);

        $coconutAgeNine = $calculator->getPlantUnitValue('Coconut', 9.9);
        $this->assertSame('0-10 years', $coconutAgeNine['age_bracket']);

        $coconutAgeTen = $calculator->getPlantUnitValue('Coconut', 10);
        $this->assertSame('10-20 years', $coconutAgeTen['age_bracket']);
        $this->assertEquals(850.00, $coconutAgeTen['unit_value']);
        $this->assertSame('Bearing', $coconutAgeTen['bearing_status']);

        $mangoNinetyNine = $calculator->getPlantUnitValue('Mango', 99);
        $this->assertSame('90-100 years', $mangoNinetyNine['age_bracket']);

        $mangoHundred = $calculator->getPlantUnitValue('Mango', 100);
        $this->assertSame('100 years+', $mangoHundred['age_bracket']);
        $this->assertEquals(2200.00, $mangoHundred['unit_value']);

        // Bearing vs Non-bearing with configured fixed bearing price add-on
        AppraisalCalculationService::setPlantBearingAddon(500.00);

        $mangoBearing = $calculator->getPlantUnitValue('Mango', 20, 'Bearing');
        $this->assertEquals(5000.00, $mangoBearing['base_unit_value']);
        $this->assertEquals(500.00, $mangoBearing['bearing_addon']);
        $this->assertEquals(5500.00, $mangoBearing['unit_value']);
        $this->assertSame('Bearing', $mangoBearing['bearing_status']);

        $mangoNonBearing = $calculator->getPlantUnitValue('Mango', 20, 'Non-bearing');
        $this->assertEquals(5000.00, $mangoNonBearing['base_unit_value']);
        $this->assertEquals(0.00, $mangoNonBearing['bearing_addon']);
        $this->assertEquals(5000.00, $mangoNonBearing['unit_value']);
        $this->assertSame('Non-bearing', $mangoNonBearing['bearing_status']);

        $calamansiBearing = $calculator->getPlantUnitValue('Calamansi', 15, 'Bearing');
        $this->assertEquals(900.00, $calamansiBearing['base_unit_value']);
        $this->assertEquals(1400.00, $calamansiBearing['unit_value']);

        $timber = $calculator->getPlantUnitValue('Timber / Mahogany', 15, 'N/A');
        $this->assertSame('N/A', $timber['bearing_status']);
        $this->assertSame('10-20 years', $timber['age_bracket']);
        $this->assertEquals(0.00, $timber['bearing_addon']);
        $this->assertEquals(2200.00, $timber['unit_value']);

        // API endpoint for plants schedule
        $res = $this->actingAs($this->clerk)->getJson('/api/assessments/plants-schedule');
        $res->assertOk();
        $res->assertJsonCount(19);
        $res->assertJsonFragment(['species' => 'Coconut']);
        $res->assertJsonFragment(['species' => 'Mango']);

        // API lookup endpoint reflects configured bearing add-on
        $lookupRes = $this->actingAs($this->clerk)->postJson('/api/assessments/plants/lookup', [
            'species' => 'Coconut',
            'age' => 10,
            'bearing_status' => 'Bearing',
        ]);
        $lookupRes->assertOk();
        $lookupRes->assertJsonFragment([
            'base_unit_value' => 850,
            'bearing_addon' => 500,
            'unit_value' => 1350,
            'age_bracket' => '10-20 years',
        ]);
    }

    public function test_automatic_computation_valuation_summary_and_yearly_tax_increase(): void
    {
        $payload = [
            'barangay' => 'Poblacion',
            'is_taxable' => true,
            'annual_tax_increase_pct' => 5.0,
            'annual_tax_increase_enabled' => true,
            'effective_year' => 2026,
            'items' => [
                [
                    'item_type' => 'Land',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => 1000,
                    'unit_value' => 500.00,
                    'adjustment_factor_pct' => 0,
                    'assessment_level_pct' => 40,
                ],
                [
                    'item_type' => 'Plants/Trees',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => 100, // 100 trees
                    'unit_value' => 850.00, // 850/tree
                    'adjustment_factor_pct' => 0,
                    'assessment_level_pct' => 40,
                    'details' => [
                        'plant_kind' => 'Coconut',
                        'age_years' => 12,
                        'quantity_trees' => 100,
                    ],
                ],
            ],
        ];

        $res = $this->actingAs($this->clerk)->postJson('/api/assessments/calculate', $payload);
        $res->assertOk();

        // Land: 1000 * 500 = 500,000 MV -> 200,000 AV
        // Plants: 100 * 850 = 85,000 MV -> 34,000 AV
        // Total MV: 585,000. Total AV: 234,000
        $res->assertJsonFragment(['total_market_value' => 585000]);
        $res->assertJsonFragment(['total_assessed_value' => 234000]);

        // Check valuation summary breakdown
        $res->assertJsonPath('valuation_summary.breakdown.land.market_value', 500000);
        $res->assertJsonPath('valuation_summary.breakdown.plants_trees.market_value', 85000);
        $res->assertJsonPath('valuation_summary.breakdown.plants_trees.total_trees', 100);

        // Check tax summary (2% total annual tax = 4,680)
        $res->assertJsonPath('tax_summary.total_annual_tax', 4680);
        $res->assertJsonPath('tax_summary.basic_tax_amount', 2340);
        $res->assertJsonPath('tax_summary.sef_tax_amount', 2340);
        $res->assertJsonPath('tax_summary.quarterly_installment', 1170);

        // Check 5-year annual tax increase projections
        $res->assertJsonPath('annual_tax_increase.enabled', true);
        $this->assertEquals(5.0, (float) $res->json('annual_tax_increase.rate_pct'));
        $this->assertCount(5, $res->json('annual_tax_increase.projections'));
        $this->assertEquals(2026, $res->json('annual_tax_increase.projections.0.year'));
        $this->assertEquals(2027, $res->json('annual_tax_increase.projections.1.year'));
    }

    public function test_appraisal_tax_summary_uses_effective_rate_history_and_scheduled_rates(): void
    {
        $year = (int) now()->year;
        BillingRateVersion::query()->delete();

        BillingRateVersion::create([
            'effective_year' => $year,
            'basic_rate_pct' => 2.0,
            'sef_rate_pct' => 1.5,
            'monthly_penalty_pct' => 3.0,
            'max_penalty_months' => 36,
            'advance_discount_pct' => 20.0,
            'prompt_discount_pct' => 5.0,
            'ordinance_name' => 'Current Rates',
            'change_note' => 'Current rate schedule',
            'status' => 'Active',
        ]);
        BillingRateVersion::create([
            'effective_year' => $year + 1,
            'basic_rate_pct' => 2.5,
            'sef_rate_pct' => 2.5,
            'monthly_penalty_pct' => 2.0,
            'max_penalty_months' => 36,
            'advance_discount_pct' => 20.0,
            'prompt_discount_pct' => 10.0,
            'ordinance_name' => 'Scheduled Rates',
            'change_note' => 'Future rate schedule',
            'status' => 'Scheduled',
        ]);

        $response = $this->actingAs($this->clerk)->postJson('/api/assessments/calculate', [
            'effective_year' => $year,
            'is_taxable' => true,
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Agricultural',
                'actual_use' => 'Agricultural',
                'area_sqm' => 1000,
                'unit_value' => 500,
            ]],
        ])->assertOk();

        $assessedValue = (float) $response->json('total_assessed_value');
        $response->assertJsonPath('tax_summary.basic_tax_rate_pct', 2)
            ->assertJsonPath('tax_summary.sef_tax_rate_pct', 1.5)
            ->assertJsonPath('tax_summary.prompt_discount_pct', 5)
            ->assertJsonPath('tax_summary.rate_version.effective_year', $year);
        $this->assertEquals(
            round($assessedValue * 0.025, 2),
            $response->json('annual_tax_increase.projections.1.basic_tax'),
        );
        $this->assertEquals(
            round($assessedValue * 0.025, 2),
            $response->json('annual_tax_increase.projections.1.sef_tax'),
        );
    }

    public function test_exempt_appraisal_keeps_assessed_value_but_has_no_tax_due(): void
    {
        AssessmentLevelRule::query()
            ->where('item_type', 'Land')
            ->where('actual_use', 'Residential')
            ->delete();
        AssessmentLevelRule::create([
            'item_type' => 'Land',
            'actual_use' => 'Residential',
            'assessment_level_pct' => 20,
        ]);

        $response = $this->actingAs($this->clerk)->postJson('/api/assessments/calculate', [
            'effective_year' => now()->year,
            'is_taxable' => false,
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Residential',
                'actual_use' => 'Residential',
                'area_sqm' => 100,
                'unit_value' => 1000,
            ]],
        ])->assertOk()
            ->assertJsonPath('total_market_value', 100000)
            ->assertJsonPath('total_assessed_value', 20000)
            ->assertJsonPath('valuation_summary.total_assessed_value', 20000)
            ->assertJsonPath('tax_summary.is_taxable', false)
            ->assertJsonPath('tax_summary.total_annual_tax', 0)
            ->assertJsonPath('annual_tax_increase.projections.0.assessed_value', 20000)
            ->assertJsonPath('annual_tax_increase.projections.0.total_annual_tax', 0);

        $this->assertSame(0.0, (float) $response->json('tax_summary.basic_tax_amount'));
        $this->assertSame(0.0, (float) $response->json('tax_summary.sef_tax_amount'));
    }

    public function test_appraisal_rejects_tax_years_with_no_historical_rate_version(): void
    {
        BillingRateVersion::query()->delete();
        BillingRateVersion::create([
            'effective_year' => now()->year,
            'basic_rate_pct' => 1.0,
            'sef_rate_pct' => 1.0,
            'monthly_penalty_pct' => 2.0,
            'max_penalty_months' => 36,
            'advance_discount_pct' => 20.0,
            'prompt_discount_pct' => 10.0,
            'status' => 'Active',
        ]);

        $this->actingAs($this->clerk)->postJson('/api/assessments/calculate', [
            'effective_year' => now()->year - 1,
            'is_taxable' => true,
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Agricultural',
                'actual_use' => 'Agricultural',
                'area_sqm' => 1000,
                'unit_value' => 500,
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['effective_year']);
    }

    public function test_assessment_level_is_derived_from_actual_use_not_classification(): void
    {
        $response = $this->actingAs($this->clerk)->postJson('/api/assessments/calculate', [
            'is_taxable' => true,
            'items' => [
                [
                    'item_type' => 'Land',
                    'classification' => 'Residential',
                    'actual_use' => 'Commercial',
                    'area_sqm' => 100,
                    'unit_value' => 1000,
                    'assessment_level_pct' => 20,
                ],
                [
                    'item_type' => 'Land',
                    'classification' => 'Commercial',
                    'actual_use' => 'Residential',
                    'area_sqm' => 100,
                    'unit_value' => 1000,
                    'assessment_level_pct' => 50,
                ],
                [
                    'item_type' => 'Land',
                    'classification' => 'Residential',
                    'actual_use' => 'Special - Hospital',
                    'area_sqm' => 100,
                    'unit_value' => 1000,
                ],
                [
                    'item_type' => 'Land',
                    'classification' => 'Commercial',
                    'actual_use' => 'Special - Government / Religious (Exempt)',
                    'area_sqm' => 100,
                    'unit_value' => 1000,
                    'assessment_level_pct' => 50,
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('items.0.assessment_level_pct', 50)
            ->assertJsonPath('items.0.assessed_value', 50000)
            ->assertJsonPath('items.1.assessment_level_pct', 20)
            ->assertJsonPath('items.1.assessed_value', 20000)
            ->assertJsonPath('items.2.assessment_level_pct', 15)
            ->assertJsonPath('items.3.assessment_level_pct', 0)
            ->assertJsonPath('items.3.assessed_value', 0)
            ->assertJsonPath('total_assessed_value', 85000);
    }

    public function test_building_schedule_and_age_based_depreciation(): void
    {
        $scheduleResponse = $this->actingAs($this->clerk)->getJson('/api/assessments/building-schedule');
        $scheduleResponse->assertOk()
            ->assertJsonFragment([
                'structural_type' => 'Type I - Reinforced Concrete',
                'unit_value' => 15000,
                'annual_depreciation_pct' => 1,
                'maximum_depreciation_pct' => 80,
            ])
            ->assertJsonFragment([
                'structural_type' => 'Type IV - Light Materials / Nipa / Bamboo',
                'unit_value' => 3000,
                'annual_depreciation_pct' => 5,
                'maximum_depreciation_pct' => 80,
            ]);

        $yearBuilt = now()->year - 10;
        $response = $this->actingAs($this->clerk)->postJson('/api/assessments/calculate', [
            'is_taxable' => true,
            'items' => [
                [
                    'item_type' => 'Building',
                    'classification' => 'Residential',
                    'actual_use' => 'Residential',
                    'area_sqm' => 100,
                    'unit_value' => 1,
                    'adjustment_factor_pct' => 0,
                    'details' => [
                        'structural_type' => 'Type II - Semi-Concrete',
                        'number_of_storeys' => 2,
                        'year_built' => $yearBuilt,
                    ],
                ],
                [
                    'item_type' => 'Building',
                    'classification' => 'Residential',
                    'actual_use' => 'Residential',
                    'area_sqm' => 100,
                    'unit_value' => 4000,
                    'adjustment_factor_pct' => 0,
                    'details' => [
                        'structural_type' => 'Type III - Strong Wood',
                        'year_built' => now()->year - 100,
                        'manual_unit_value' => true,
                        'manual_depreciation' => true,
                        'depreciation_pct' => 10,
                    ],
                ],
                [
                    'item_type' => 'Building',
                    'classification' => 'Residential',
                    'actual_use' => 'Residential',
                    'area_sqm' => 250,
                    'unit_value' => 10000,
                    'adjustment_factor_pct' => 0,
                    'details' => [
                        'structural_type' => 'Type II - Semi-Concrete',
                        'number_of_storeys' => 3,
                        'year_built' => now()->year - 20,
                        'floor_valuations' => [
                            ['floor' => 1, 'area_sqm' => 100, 'unit_value' => 15000],
                            ['floor' => 2, 'area_sqm' => 80, 'unit_value' => 12000],
                            ['floor' => 3, 'area_sqm' => 70, 'unit_value' => 10000],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('items.0.unit_value', 10000)
            ->assertJsonPath('items.0.details.age_years', 10)
            ->assertJsonPath('items.0.details.depreciation_pct', 15)
            ->assertJsonPath('items.0.base_market_value', 1000000)
            ->assertJsonPath('items.0.market_value', 850000)
            ->assertJsonPath('items.1.unit_value', 4000)
            ->assertJsonPath('items.1.details.depreciation_pct', 10)
            ->assertJsonPath('items.1.market_value', 360000)
            ->assertJsonPath('items.2.base_market_value', 3160000)
            ->assertJsonPath('items.2.details.depreciation_pct', 30)
            ->assertJsonPath('items.2.market_value', 2212000);

        $capped = app(AppraisalCalculationService::class)->computeTotals([
            [
                'item_type' => 'Building',
                'classification' => 'Residential',
                'actual_use' => 'Residential',
                'area_sqm' => 10,
                'unit_value' => 3000,
                'adjustment_factor_pct' => 0,
                'details' => [
                    'structural_type' => 'Type IV - Light Materials / Nipa / Bamboo',
                    'year_built' => now()->year - 100,
                ],
            ],
        ], true);
        $this->assertEquals(80, $capped['items'][0]['details']['depreciation_pct']);
        $this->assertEquals(6000, $capped['items'][0]['market_value']);
    }

    public function test_building_submission_requires_faas_fields_and_assessor_can_update_pricing(): void
    {
        $workflow = app(AssessmentWorkflowService::class);
        $draft = $workflow->saveDraft($this->application, [
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [[
                'item_type' => 'Building',
                'classification' => 'Residential',
                'actual_use' => 'Residential',
                'area_sqm' => 100,
                'unit_value' => 15000,
                'adjustment_factor_pct' => 0,
                'details' => ['structural_type' => 'Type I - Reinforced Concrete'],
            ]],
        ], $this->clerk);

        $this->actingAs($this->clerk)
            ->postJson("/api/applications/{$this->application->id}/assessment/submit")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $draft = $workflow->saveDraft($this->application, [
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [[
                'item_type' => 'Building',
                'classification' => 'Residential',
                'actual_use' => 'Commercial',
                'area_sqm' => 100,
                'unit_value' => 15000,
                'adjustment_factor_pct' => 0,
                'details' => [
                    'structural_type' => 'Type I - Reinforced Concrete',
                    'number_of_storeys' => 2,
                    'year_built' => now()->year - 5,
                ],
            ]],
        ], $this->clerk);

        $this->actingAs($this->clerk)
            ->postJson("/api/applications/{$this->application->id}/assessment/submit")
            ->assertOk();

        $pricingResponse = $this->actingAs($this->assessor)->postJson(
            "/api/applications/{$this->application->id}/assessment/building-pricing",
            [
                'items' => [[
                    'id' => $draft->items->first()->id,
                    'area_sqm' => 100,
                    'unit_value' => 16800,
                    'depreciation_pct' => 12,
                    'floor_valuations' => [
                        ['floor' => 1, 'area_sqm' => 60, 'unit_value' => 18000],
                        ['floor' => 2, 'area_sqm' => 40, 'unit_value' => 15000],
                    ],
                ]],
            ],
        );

        $pricingResponse->assertOk()
            ->assertJsonPath('items.0.details.depreciation_pct', 12)
            ->assertJsonPath('items.0.details.manual_unit_value', true)
            ->assertJsonPath('items.0.details.manual_depreciation', true)
            ->assertJsonPath('items.0.details.unit_value_source', 'per_floor_valuation')
            ->assertJsonPath('items.0.details.floor_valuations.0.area_sqm', 60)
            ->assertJsonPath('items.0.details.floor_valuations.1.unit_value', 15000);
        $this->assertEquals(16800, (float) $pricingResponse->json('items.0.unit_value'));
        $this->assertEquals(1478400, (float) $pricingResponse->json('items.0.market_value'));
    }

    public function test_save_assessment_with_annual_tax_increase_and_plants(): void
    {
        $payload = [
            'pin' => '026-20-0001-001',
            'arp_number' => '026-20-0001',
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'annual_tax_increase_pct' => 3.5,
            'annual_tax_increase_enabled' => true,
            'items' => [
                [
                    'item_type' => 'Plants/Trees',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => 50,
                    'unit_value' => 5000.00, // 50 Mango trees at peak bearing
                    'assessment_level_pct' => 40,
                    'details' => [
                        'plant_kind' => 'Mango',
                        'age_years' => 20,
                        'quantity_trees' => 50,
                    ],
                ],
            ],
        ];

        $res = $this->actingAs($this->clerk)->postJson("/api/applications/{$this->application->id}/assessment", $payload);
        $res->assertOk();

        $assessment = Assessment::where('application_id', $this->application->id)->first();
        $this->assertNotNull($assessment);
        $this->assertEquals(3.5, (float) $assessment->annual_tax_increase_pct);
        $this->assertTrue((bool) $assessment->annual_tax_increase_enabled);

        // 50 * 5000 = 250,000 MV -> 100,000 AV
        $this->assertEquals(250000.00, (float) $assessment->total_market_value);
        $this->assertEquals(100000.00, (float) $assessment->total_assessed_value);

        // Check GET assessment includes valuation summary and annual increase
        $showRes = $this->actingAs($this->clerk)->getJson("/api/applications/{$this->application->id}/assessment");
        $showRes->assertOk();
        $showRes->assertJsonPath('annual_tax_increase.enabled', true);
        $showRes->assertJsonPath('valuation_summary.breakdown.plants_trees.total_trees', 50);
    }

    public function test_assessor_can_apply_land_price_modifiers_during_review(): void
    {
        $workflow = app(AssessmentWorkflowService::class);
        $assessment = $workflow->saveDraft($this->application, [
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [
                [
                    'item_type' => 'Land',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => 1000,
                    'unit_value' => 500,
                    'assessment_level_pct' => 40,
                ],
            ],
        ], $this->clerk);
        $workflow->submitForReview($assessment, $this->clerk);

        $response = $this->actingAs($this->assessor)->postJson(
            "/api/applications/{$this->application->id}/assessment/price-adjustments",
            [
                'items' => [
                    [
                        'id' => $assessment->items->first()->id,
                        'price_modifiers' => [
                            'urban_proximity' => 30,
                            'major_road_access' => 0,
                            'commercial_zone' => 0,
                            'remote_landlocked' => 0,
                            'regular_flooding' => -20,
                            'steep_slope' => 0,
                            'fault_line' => 0,
                            'flat_lot' => 10,
                            'regular_shape' => 0,
                            'elevated_lot' => 0,
                            'depressed_swampy' => 0,
                            'manual_adjustment' => 0,
                        ],
                    ],
                ],
            ],
        );

        $response->assertOk()->assertJsonPath('status', 'UnderReview');
        $this->assertEquals(20, (float) $response->json('items.0.adjustment_factor_pct'));
        $this->assertEquals(600000, (float) $response->json('items.0.market_value'));
        $this->assertEquals(240000, (float) $response->json('items.0.assessed_value'));
        $this->assertEquals(30, (float) $response->json('items.0.details.price_modifiers.urban_proximity'));

        $this->assertEquals(600000, (float) $assessment->fresh()->total_market_value);
        $this->assertEquals(240000, (float) $assessment->fresh()->total_assessed_value);
        $this->assertEquals(20, (float) $assessment->items()->first()->adjustment_factor_pct);

        $this->actingAs($this->assessor)->postJson(
            "/api/applications/{$this->application->id}/assessment/price-adjustments",
            [
                'items' => [
                    [
                        'id' => $assessment->items->first()->id,
                        'price_modifiers' => [
                            'urban_proximity' => 0,
                            'major_road_access' => 0,
                            'commercial_zone' => 0,
                            'remote_landlocked' => -50,
                            'regular_flooding' => -50,
                            'steep_slope' => -50,
                            'fault_line' => 0,
                            'flat_lot' => 0,
                            'regular_shape' => 0,
                            'elevated_lot' => 0,
                            'depressed_swampy' => 0,
                            'manual_adjustment' => 0,
                        ],
                    ],
                ],
            ],
        )->assertUnprocessable();

        $this->assertEquals(600000, (float) $assessment->fresh()->total_market_value);
    }

    public function test_administrator_is_forbidden_from_mutating_assessments_and_assessor_can_price_during_review(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $workflow = app(AssessmentWorkflowService::class);
        $assessment = $workflow->saveDraft($this->application, [
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [
                [
                    'item_type' => 'Land',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => 1000,
                    'unit_value' => 500,
                    'assessment_level_pct' => 40,
                ],
                [
                    'item_type' => 'Building',
                    'classification' => 'Residential',
                    'actual_use' => 'Residential',
                    'area_sqm' => 100,
                    'unit_value' => 10000,
                    'assessment_level_pct' => 20,
                    'details' => [
                        'structural_type' => 'Type I - Reinforced Concrete',
                        'number_of_storeys' => 1,
                        'year_built' => now()->year - 5,
                    ],
                ],
            ],
        ], $this->clerk);
        $workflow->submitForReview($assessment, $this->clerk);

        $items = $assessment->items->keyBy('item_type');
        $landPayload = [
            'items' => [[
                'id' => $items['Land']->id,
                'price_modifiers' => [
                    'urban_proximity' => 20,
                    'major_road_access' => 0,
                    'commercial_zone' => 0,
                    'remote_landlocked' => 0,
                    'regular_flooding' => 0,
                    'steep_slope' => 0,
                    'fault_line' => 0,
                    'flat_lot' => 0,
                    'regular_shape' => 0,
                    'elevated_lot' => 0,
                    'depressed_swampy' => 0,
                    'manual_adjustment' => 0,
                ],
            ]],
        ];
        $buildingPayload = [
            'items' => [[
                'id' => $items['Building']->id,
                'area_sqm' => 100,
                'unit_value' => 12000,
                'depreciation_pct' => 10,
                'floor_valuations' => [],
            ]],
        ];

        // Administrator is strictly forbidden from mutating operational appraisals
        $this->actingAs($admin)
            ->postJson("/api/applications/{$this->application->id}/assessment/price-adjustments", $landPayload)
            ->assertForbidden();
        $this->actingAs($admin)
            ->postJson("/api/applications/{$this->application->id}/assessment/building-pricing", $buildingPayload)
            ->assertForbidden();

        // Municipal Assessor applies land modifiers & building pricing during UnderReview
        $landResponse = $this->actingAs($this->assessor)->postJson(
            "/api/applications/{$this->application->id}/assessment/price-adjustments",
            $landPayload,
        )->assertOk();
        $landResult = collect($landResponse->json('items'))->firstWhere('item_type', 'Land');
        $this->assertEquals(20, (float) $landResult['adjustment_factor_pct']);
        $this->assertEquals(600000, (float) $landResult['market_value']);

        $buildingResponse = $this->actingAs($this->assessor)->postJson(
            "/api/applications/{$this->application->id}/assessment/building-pricing",
            $buildingPayload,
        )->assertOk();
        $buildingResult = collect($buildingResponse->json('items'))->firstWhere('item_type', 'Building');
        $this->assertEquals(12000, (float) $buildingResult['unit_value']);
        $this->assertEquals(10, (float) $buildingResult['details']['depreciation_pct']);
        $this->assertEquals(1080000, (float) $buildingResult['market_value']);
    }

    public function test_custom_plant_allows_clerk_submission_and_requires_assessor_pricing_before_approval(): void
    {
        $payload = [
            'pin' => '026-20-0001-001',
            'arp_number' => '026-20-0001',
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [
                [
                    'item_type' => 'Plants/Trees',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => 10,
                    'unit_value' => 999,
                    'assessment_level_pct' => 40,
                    'details' => [
                        'plant_kind' => 'Other',
                        'custom_plant_kind' => 'Native fruit tree',
                        'age_years' => 15,
                        'age_bracket' => '10-20 years',
                        'bearing_status' => 'Bearing',
                        'quantity_trees' => 10,
                    ],
                ],
            ],
        ];

        // Clerk save zeroes out custom ("Other") plant unit_value; Assessor prices it during review
        $draftRes = $this->actingAs($this->clerk)->postJson(
            "/api/applications/{$this->application->id}/assessment",
            $payload
        );
        $draftRes->assertOk();
        $plantItem = Assessment::first()->items()->first();
        $this->assertEquals(0, (float) $plantItem->unit_value);

        // Administrator cannot mutate assessment drafts
        $admin = User::factory()->create([
            'role' => UserRole::Administrator,
            'username' => 'pricing_admin',
        ]);
        $this->actingAs($admin)
            ->postJson("/api/applications/{$this->application->id}/assessment", $payload)
            ->assertForbidden();

        // Clerk can submit assessment with named "Other" plant for Municipal Assessor pricing
        $this->actingAs($this->clerk)
            ->postJson("/api/applications/{$this->application->id}/assessment/submit")
            ->assertOk();

        // Assessor cannot approve until custom plant has a positive unit value
        $this->actingAs($this->assessor)
            ->postJson("/api/applications/{$this->application->id}/assessment/approve", ['remarks' => 'Too early'])
            ->assertUnprocessable();

        // Assessor sets custom plant pricing during review, then approves cleanly
        $this->actingAs($this->assessor)
            ->postJson("/api/applications/{$this->application->id}/assessment/plant-pricing", [
                'items' => [[
                    'id' => $plantItem->id,
                    'unit_value' => 1250,
                    'custom_plant_kind' => 'Native fruit tree',
                ]],
            ])
            ->assertOk();
        $this->assertEquals(1250, (float) Assessment::first()->items()->first()->unit_value);

        $this->actingAs($this->assessor)
            ->postJson("/api/applications/{$this->application->id}/assessment/approve", ['remarks' => 'Priced and approved'])
            ->assertOk();
    }

    public function test_reassessment_for_price_increase_and_decrease(): void
    {
        // First create and authorize an assessment
        $workflow = app(AssessmentWorkflowService::class);
        $assessment = $workflow->saveDraft($this->application, [
            'pin' => '026-20-0001-001',
            'arp_number' => '026-20-0001',
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [
                [
                    'item_type' => 'Land',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => 1000,
                    'unit_value' => 1000.00, // MV 1,000,000, AV 400,000
                    'assessment_level_pct' => 40,
                ],
            ],
        ], $this->clerk);

        $workflow->submitForReview($assessment, $this->clerk);
        $workflow->approve($assessment, $this->assessor);
        $workflow->authorize($assessment, $this->assessor);

        $this->assertEquals(1000000.00, (float) $assessment->fresh()->total_market_value);

        // 1. Preview 10% price increase
        $previewRes = $this->actingAs($this->clerk)->postJson("/api/applications/{$this->application->id}/reassessments/preview", [
            'adjustment_pct' => 10.0,
            'reassessment_type' => 'Increase',
            'effective_year' => 2027,
        ]);
        $previewRes->assertOk();
        $previewRes->assertJsonPath('previous_market_value', 1000000);
        $previewRes->assertJsonPath('new_market_value', 1100000);
        $previewRes->assertJsonPath('difference_market_value', 100000);

        // 2. Submit reassessment request (Clerk)
        $storeRes = $this->actingAs($this->clerk)->postJson("/api/applications/{$this->application->id}/reassessments", [
            'adjustment_pct' => 10.0,
            'reassessment_type' => 'Increase',
            'reason' => 'Schedule of Market Values (SMV) General Revision',
            'effective_year' => 2027,
            'effective_quarter' => 1,
        ]);
        $storeRes->assertCreated();
        $reassessmentId = $storeRes->json('id');

        // 3. Assessor approves the reassessment
        $approveRes = $this->actingAs($this->assessor)->postJson("/api/reassessments/{$reassessmentId}/approve", [
            'remarks' => 'Approved pursuant to Municipal Ordinance 2026-05',
        ]);
        $approveRes->assertOk();
        $approveRes->assertJsonPath('status', 'Approved');

        // Verify assessment market value was updated to 1,100,000 and AV to 440,000
        $updatedAssessment = $assessment->fresh();
        $this->assertEquals(1100000.00, (float) $updatedAssessment->total_market_value);
        $this->assertEquals(440000.00, (float) $updatedAssessment->total_assessed_value);
        $this->assertEquals(1100000.00, (float) $updatedAssessment->taxDeclaration->total_market_value);

        // 4. Test price decrease reassessment (e.g. -15% due to calamity/erosion)
        $decreaseRes = $this->actingAs($this->clerk)->postJson("/api/applications/{$this->application->id}/reassessments", [
            'adjustment_pct' => -15.0,
            'reassessment_type' => 'Decrease',
            'reason' => 'Severe riverbank erosion damage',
            'effective_year' => 2028,
            'effective_quarter' => 1,
        ]);
        $decreaseRes->assertCreated();
        $decId = $decreaseRes->json('id');

        $this->actingAs($this->assessor)->postJson("/api/reassessments/{$decId}/approve");

        // 1,100,000 * 0.85 = 935,000 MV
        $this->assertEquals(935000.00, (float) $assessment->fresh()->total_market_value);
        $this->assertEquals(374000.00, (float) $assessment->fresh()->total_assessed_value);
    }

    public function test_land_photos_upload_stream_and_delete(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->create('lot_frontage.jpg', 100, 'image/jpeg');

        // 1. Upload land photo
        $uploadRes = $this->actingAs($this->clerk)->postJson("/api/applications/{$this->application->id}/land-photos", [
            'title' => 'Lot Frontage & Access Road',
            'category' => 'Frontage / Road Access',
            'caption' => 'Paved 2-lane municipal road frontage with concrete boundary posts',
            'file' => $file,
        ]);
        $uploadRes->assertCreated();
        $photoId = $uploadRes->json('id');

        // 2. List land photos
        $listRes = $this->actingAs($this->assessor)->getJson("/api/applications/{$this->application->id}/land-photos");
        $listRes->assertOk();
        $listRes->assertJsonCount(1);
        $listRes->assertJsonFragment(['title' => 'Lot Frontage & Access Road']);

        // 3. Stream photo
        $streamRes = $this->actingAs($this->assessor)->get("/api/applications/{$this->application->id}/land-photos/{$photoId}");
        $streamRes->assertOk();

        // 4. Delete photo
        $delRes = $this->actingAs($this->clerk)->deleteJson("/api/applications/{$this->application->id}/land-photos/{$photoId}");
        $delRes->assertOk();

        $this->assertDatabaseMissing('application_land_photos', ['id' => $photoId]);
    }

    public function test_assessment_workspace_shows_in_progress_for_clerk_and_excludes_rejected_applications(): void
    {
        // $this->application is Active from setUp()
        Application::create([
            'intake_ref' => 'APP-DRAFT-999',
            'taxpayer_name' => 'Draft Taxpayer',
            'property_type' => 'Residential',
            'barangay' => 'Poblacion',
            'submission_date' => now()->toDateString(),
            'status' => ApplicationStatus::Draft,
            'tax_exempt' => false,
            'created_by' => $this->clerk->id,
        ]);

        Application::create([
            'intake_ref' => 'APP-REJECTED-999',
            'taxpayer_name' => 'Rejected Taxpayer',
            'property_type' => 'Residential',
            'barangay' => 'Poblacion',
            'submission_date' => now()->toDateString(),
            'status' => ApplicationStatus::Rejected,
            'tax_exempt' => false,
            'created_by' => $this->clerk->id,
        ]);

        $res = $this->actingAs($this->clerk)->getJson('/api/assessments')->assertOk();
        $refs = collect($res->json('data'))->pluck('intake_ref');

        $this->assertTrue($refs->contains('APP-2026-0001'));
        $this->assertTrue($refs->contains('APP-DRAFT-999'));
        $this->assertFalse($refs->contains('APP-REJECTED-999'));

        // Assessor only sees applications that have a submitted/approved/authorized assessment
        $assessorRes = $this->actingAs($this->assessor)->getJson('/api/assessments')->assertOk();
        $assessorRefs = collect($assessorRes->json('data'))->pluck('intake_ref');
        $this->assertFalse($assessorRefs->contains('APP-DRAFT-999'));
    }
}
