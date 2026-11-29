<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AssessmentLevelRule;
use App\Models\BuildingSmvRate;
use App\Models\PlantSmvRate;
use App\Models\SmvModifierRule;
use App\Models\SmvUnitValue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmvAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_manage_smv_master_data(): void
    {
        $clerk = User::factory()->create(['role' => UserRole::AssessmentClerk]);
        $admin = User::factory()->create(['role' => UserRole::Administrator]);

        $this->actingAs($clerk)->getJson('/api/admin/smv')->assertForbidden();
        $this->actingAs($clerk)->postJson('/api/admin/smv/land', [
            'barangay' => 'Poblacion',
            'classification' => 'Residential',
            'sub_classification' => '1st Class',
            'unit_value' => 1000,
            'revision_year' => 2026,
        ])->assertForbidden();

        $response = $this->actingAs($admin)->getJson('/api/admin/smv');
        $response->assertOk()
            ->assertJsonStructure(['land', 'buildings', 'plants', 'assessment_levels', 'modifiers']);

        $this->actingAs($admin)->postJson('/api/admin/smv/land', [
            'barangay' => 'Poblacion',
            'classification' => 'Residential',
            'sub_classification' => '1st Class',
            'unit_value' => 1250,
            'revision_year' => 2026,
        ])->assertCreated()
            ->assertJsonPath('unit_value', '1250.00');

        $this->actingAs($admin)->postJson('/api/admin/smv/land', [
            'barangay' => 'Poblacion',
            'classification' => 'Residential',
            'sub_classification' => 'Interior',
            'unit_value' => 850,
            'revision_year' => 2026,
        ])->assertCreated();

        $this->assertDatabaseHas('smv_unit_values', [
            'barangay' => 'Poblacion',
            'classification' => 'Residential',
            'sub_classification' => '1st Class',
            'revision_year' => 2026,
        ]);

        $calculation = $this->actingAs($clerk)->postJson('/api/assessments/calculate', [
            'is_taxable' => true,
            'barangay' => 'Poblacion',
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Residential',
                'actual_use' => 'Commercial',
                'area_sqm' => 100,
                'unit_value' => 0,
                'adjustment_factor_pct' => 0,
                'details' => ['sub_classification' => '1st Class'],
            ]],
        ]);
        $calculation->assertOk()
            ->assertJsonPath('items.0.unit_value', 1250)
            ->assertJsonPath('items.0.market_value', 125000);
    }

    public function test_modifier_key_is_generated_from_its_label(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);

        $response = $this->actingAs($admin)->postJson('/api/admin/smv/modifiers', [
            'label' => 'Flood Prone',
            'group_name' => 'Flooding & hazards',
            'min_pct' => -50,
            'max_pct' => -20,
            'default_pct' => -35,
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('key', 'flood_prone');
        $this->assertDatabaseHas('smv_modifier_rules', [
            'key' => 'flood_prone',
            'label' => 'Flood Prone',
        ]);
    }

    public function test_master_schedules_and_assessment_levels_drive_calculations(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $clerk = User::factory()->create(['role' => UserRole::AssessmentClerk]);

        $buildingRate = BuildingSmvRate::where('structural_type', 'Type II - Semi-Concrete')->firstOrFail();
        $this->actingAs($admin)->putJson("/api/admin/smv/buildings/{$buildingRate->id}", [
            'structural_type' => $buildingRate->structural_type,
            'unit_value' => 12000,
            'annual_depreciation_pct' => 2,
            'maximum_depreciation_pct' => 70,
        ])->assertOk();

        $this->actingAs($admin)->postJson('/api/admin/smv/plants', [
            'species' => 'Test Citrus',
            'description' => 'Test citrus tree',
            'unit' => 'tree',
            'min_age' => 0,
            'max_age' => 5,
            'bearing_status' => 'Non-bearing',
            'unit_value' => 999,
        ])->assertCreated();

        $assessmentRule = AssessmentLevelRule::where('item_type', 'Land')
            ->where('actual_use', 'Commercial')
            ->firstOrFail();
        $this->actingAs($admin)->putJson("/api/admin/smv/assessment-levels/{$assessmentRule->id}", [
            'item_type' => 'Land',
            'actual_use' => 'Commercial',
            'minimum_market_value' => null,
            'maximum_market_value' => null,
            'assessment_level_pct' => 60,
        ])->assertOk();

        $modifier = SmvModifierRule::where('key', 'urban_proximity')->firstOrFail();
        $this->actingAs($admin)->putJson("/api/admin/smv/modifiers/{$modifier->id}", [
            'key' => 'urban_proximity',
            'label' => 'Urban proximity',
            'group_name' => 'Location & access',
            'min_pct' => 25,
            'max_pct' => 45,
            'default_pct' => 30,
            'sort_order' => 0,
            'is_active' => true,
        ])->assertOk();

        $this->actingAs($clerk)->getJson('/api/assessments/building-schedule')
            ->assertOk()
            ->assertJsonFragment([
                'structural_type' => 'Type II - Semi-Concrete',
                'unit_value' => 12000,
                'annual_depreciation_pct' => 2,
                'maximum_depreciation_pct' => 70,
            ]);
        $this->actingAs($clerk)->getJson('/api/assessments/plants-schedule')
            ->assertOk()
            ->assertJsonFragment([
                'species' => 'Test Citrus',
                'unit_value' => 999,
            ]);
        $this->actingAs($clerk)->getJson('/api/assessments/modifier-schedule')
            ->assertOk()
            ->assertJsonFragment([
                'key' => 'urban_proximity',
                'min' => 25,
                'max' => 45,
                'percent' => 30,
            ]);

        $calculation = $this->actingAs($clerk)->postJson('/api/assessments/calculate', [
            'is_taxable' => true,
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Residential',
                'actual_use' => 'Commercial',
                'area_sqm' => 100,
                'unit_value' => 1000,
                'adjustment_factor_pct' => 0,
            ]],
        ]);
        $calculation->assertOk()
            ->assertJsonPath('items.0.assessment_level_pct', 60)
            ->assertJsonPath('items.0.assessed_value', 60000);
    }

    public function test_assessment_level_ranges_cannot_overlap_for_the_same_item_type_and_actual_use(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $baseRule = [
            'item_type' => 'Land',
            'actual_use' => 'Custom Use',
            'assessment_level_pct' => 20,
        ];

        $this->actingAs($admin)->postJson('/api/admin/smv/assessment-levels', [
            ...$baseRule,
            'minimum_market_value' => 100,
            'maximum_market_value' => 200,
        ])->assertCreated();

        $this->actingAs($admin)->postJson('/api/admin/smv/assessment-levels', [
            ...$baseRule,
            'minimum_market_value' => 200,
            'maximum_market_value' => 300,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('minimum_market_value');
    }

    public function test_plant_matrix_completeness_bearing_addon_and_duplicate_validation(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $clerk = User::factory()->create(['role' => UserRole::AssessmentClerk]);

        // Migration replaced legacy sample records with complete 19 species x 11 brackets = 209 entries
        $this->assertSame(209, PlantSmvRate::count());
        $this->assertSame(19, PlantSmvRate::distinct('species')->count('species'));

        // Configure fixed bearing price add-on
        $this->actingAs($admin)->putJson('/api/admin/smv/plants/bearing-addon', [
            'bearing_addon' => 250.00,
        ])->assertOk()->assertJsonPath('bearing_addon', 250);

        $this->actingAs($admin)->getJson('/api/admin/smv')
            ->assertOk()
            ->assertJsonPath('plant_bearing_addon', 250);

        // Edit an existing matrix entry
        $coconutCell = PlantSmvRate::where('species', 'Coconut')->where('min_age', 0)->where('max_age', 10)->firstOrFail();
        $this->actingAs($admin)->putJson("/api/admin/smv/plants/{$coconutCell->id}", [
            'species' => 'Coconut',
            'quantity' => 1,
            'min_age' => 0,
            'max_age' => 10,
            'bearing_status' => 'Non-bearing',
            'unit_value' => 400,
        ])->assertOk()->assertJsonPath('unit_value', '400.00');

        // Verify bearing adds 250 while non-bearing adds 0
        $this->actingAs($clerk)->postJson('/api/assessments/plants/lookup', [
            'species' => 'Coconut',
            'age' => 5,
            'bearing_status' => 'Non-bearing',
        ])->assertOk()->assertJsonPath('unit_value', 400);

        $this->actingAs($clerk)->postJson('/api/assessments/plants/lookup', [
            'species' => 'Coconut',
            'age' => 5,
            'bearing_status' => 'Bearing',
        ])->assertOk()->assertJsonPath('unit_value', 650);

        // Reject duplicate and overlapping age ranges for the same species
        $this->actingAs($admin)->postJson('/api/admin/smv/plants', [
            'species' => 'Coconut',
            'quantity' => 1,
            'min_age' => 0,
            'max_age' => 10,
            'bearing_status' => 'Bearing',
            'unit_value' => 999,
        ])->assertStatus(422)->assertJsonValidationErrors(['min_age']);

        $this->actingAs($admin)->postJson('/api/admin/smv/plants', [
            'species' => 'Coconut',
            'quantity' => 1,
            'min_age' => 5,
            'max_age' => 15,
            'bearing_status' => 'Non-bearing',
            'unit_value' => 999,
        ])->assertStatus(422)->assertJsonValidationErrors(['min_age']);
    }
}
