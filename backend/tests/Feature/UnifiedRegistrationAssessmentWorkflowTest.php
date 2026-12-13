<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\ExemptionClaimStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\Taxpayer;
use App\Models\User;
use App\Services\AssessmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UnifiedRegistrationAssessmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    private User $assessor;

    private User $cashier;

    private User $taxpayerUser;

    private Taxpayer $taxpayer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->clerk = User::factory()->create([
            'username' => 'unified_clerk',
            'role' => UserRole::AssessmentClerk,
            'password' => Hash::make('demo'),
        ]);

        $this->assessor = User::factory()->create([
            'username' => 'unified_assessor',
            'role' => UserRole::MunicipalAssessor,
            'password' => Hash::make('demo'),
        ]);

        $this->cashier = User::factory()->create([
            'username' => 'unified_cashier',
            'role' => UserRole::Cashier,
            'password' => Hash::make('demo'),
        ]);

        $this->taxpayer = Taxpayer::create([
            'owner_type' => 'Individual',
            'last_name' => 'Bautista',
            'first_name' => 'Nora',
            'address' => 'Bell (Poblacion), Magarao, Camarines Sur',
            'contact' => '09171239999',
            'email' => 'nora.bautista@example.test',
        ]);

        $this->taxpayerUser = User::factory()->create([
            'username' => 'unified_taxpayer',
            'role' => UserRole::Taxpayer,
            'status' => UserStatus::Active,
            'taxpayer_id' => $this->taxpayer->id,
            'password' => Hash::make('demo'),
        ]);
    }

    public function test_unified_multi_building_workflow_auto_verifies_clerk_uploads_and_issues_td_in_one_step(): void
    {
        Sanctum::actingAs($this->clerk);

        // 1. Create Draft with 2 buildings + 1 standard plant + valid BLGF PIN
        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'priorRecordSearchConfirmed' => true,
            'taxpayerId' => $this->taxpayer->id,
            'propertyType' => 'Residential',
            'property' => [
                'pin' => '026-20-0002-001-41',
                'arpNumber' => '026-20-0002-0041',
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-2026-4100',
                'propertyKind' => 'Land with Improvements',
                'landClassification' => 'Residential',
                'actualUse' => 'Residential',
                'totalArea' => 400,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Rizal Avenue',
                'barangay' => 'Bell (Poblacion)',
                'municipality' => 'Magarao',
                'province' => 'Camarines Sur',
                'zip' => '4403',
            ],
            'technical' => [
                'northBoundary' => 'Rizal Avenue',
                'southBoundary' => 'Lot 42',
                'eastBoundary' => 'Lot 43',
                'westBoundary' => 'Lot 40',
                'mappingReference' => 'TMCR-0002-SEC-001',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
                'buildings' => [
                    [
                        'classification' => 'Residential',
                        'actualUse' => 'Residential',
                        'structuralType' => 'Type I - Reinforced Concrete',
                        'floors' => 2,
                        'buildingArea' => 160,
                        'yearBuilt' => 2020,
                    ],
                    [
                        'classification' => 'Commercial',
                        'actualUse' => 'Commercial',
                        'structuralType' => 'Type II - Semi-Concrete',
                        'floors' => 1,
                        'buildingArea' => 60,
                        'yearBuilt' => 2022,
                    ],
                ],
                'plantsTrees' => [
                    [
                        'plantKind' => 'Coconut',
                        'ageBracket' => '10-20 years',
                        'bearingStatus' => 'Bearing',
                        'quantity' => 20,
                    ],
                ],
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');

        // 2. Clerk counter uploads auto-default to Verified
        $requiredDocs = $draftRes->json('requiredDocuments');
        foreach ($requiredDocs as $docType) {
            $this->post("/api/applications/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create('counter_doc.pdf', 110, 'application/pdf'),
            ])->assertCreated()
                ->assertJsonPath('uploadStatus', 'Verified');
        }

        // Also test slash-containing conditional doc metadata update (regression check for where('type', '.*'))
        $this->post("/api/applications/{$appId}/documents", [
            'type' => 'Agricultural / Crop Certification',
            'file' => UploadedFile::fake()->create('crop_cert.pdf', 90, 'application/pdf'),
        ])->assertCreated()
            ->assertJsonPath('uploadStatus', 'Verified');

        $this->patchJson(
            "/api/applications/{$appId}/documents/".rawurlencode('Agricultural / Crop Certification').'/meta',
            ['documentRefNo' => 'MAO-2026-019', 'isCertifiedTrueCopy' => true],
        )->assertOk()
            ->assertJsonPath('documentRefNo', 'MAO-2026-019');

        // 3. Submit without appraisal draft -> blocked with 422
        $this->postJson("/api/applications/{$appId}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['assessment']);

        // 4. Sync appraisal from registration -> carries Land + BOTH Buildings + Coconut trees (4 items!)
        $syncRes = $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")
            ->assertOk();
        $items = collect($syncRes->json('items'));
        $this->assertCount(4, $items);
        $this->assertSame(1, $items->where('item_type', 'Land')->count());
        $this->assertSame(2, $items->where('item_type', 'Building')->count());
        $this->assertSame(1, $items->where('item_type', 'Plants/Trees')->count());

        // 5. Submit complete packet -> both Application & Assessment move to Under_Review / UnderReview
        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value)
            ->assertJsonPath('assessmentSummary.status', 'UnderReview');

        // 6. Municipal Assessor approves in ONE STEP (review-by-exception: no re-verifying docs, no PIN re-entry)
        Sanctum::actingAs($this->assessor);
        $approveRes = $this->postJson("/api/applications/{$appId}/approve", [
            'remarks' => 'Reviewed by exception and approved.',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value)
            ->assertJsonPath('propertyRecord.pin', '026-20-0002-001-41')
            ->assertJsonPath('assessmentSummary.status', 'Authorized');

        $tdNumber = $approveRes->json('assessmentSummary.tdNumber');
        $this->assertNotEmpty($tdNumber);
        $this->assertDatabaseHas('tax_declarations', [
            'td_number' => $tdNumber,
            'status' => 'Active',
        ]);
        $this->assertDatabaseHas('tax_bills', [
            'tax_declaration_id' => Assessment::where('application_id', $appId)->first()->taxDeclaration->id,
        ]);
    }

    public function test_assessor_prices_custom_plant_and_grants_tax_exemption_during_review(): void
    {
        Sanctum::actingAs($this->clerk);

        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'priorRecordSearchConfirmed' => true,
            'taxpayerId' => $this->taxpayer->id,
            'propertyType' => 'Agricultural',
            'taxExempt' => true,
            'exemptionNotes' => 'Registered Charitable School Farm (RA 7160 Sec. 234-b)',
            'property' => [
                'pin' => '026-20-0002-001-42',
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-2026-4200',
                'propertyKind' => 'Land',
                'landClassification' => 'Agricultural',
                'actualUse' => 'Agricultural',
                'totalArea' => 500,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Poblacion Rd',
                'barangay' => 'Bell (Poblacion)',
            ],
            'technical' => [
                'northBoundary' => 'N',
                'southBoundary' => 'S',
                'eastBoundary' => 'E',
                'westBoundary' => 'W',
                'mappingReference' => 'TMCR-0002-SEC-002',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
                'plantsTrees' => [
                    [
                        'plantKind' => 'Other',
                        'customPlantKind' => 'Calamansi Dwarf Hybrid',
                        'ageBracket' => '10-20 years',
                        'bearingStatus' => 'Bearing',
                        'quantity' => 30,
                    ],
                ],
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');

        foreach ($draftRes->json('requiredDocuments') as $docType) {
            $this->post("/api/applications/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
            ])->assertCreated();
        }

        $syncRes = $this->postJson("/api/applications/{$appId}/assessment/sync-from-registration")->assertOk();
        $plantItem = collect($syncRes->json('items'))->firstWhere('item_type', 'Plants/Trees');
        $this->assertNotNull($plantItem);
        $this->assertEquals(0, (float) $plantItem['unit_value']);

        // Clerk can submit even though custom "Other" plant has unit_value = 0
        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('assessmentSummary.unpricedCustomPlantsCount', 1);

        // Assessor cannot approve while custom plant unit_value is 0
        Sanctum::actingAs($this->assessor);
        $this->postJson("/api/applications/{$appId}/approve", ['remarks' => 'Attempt before pricing'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        // Assessor prices the custom plant AND grants Exempt taxability during UnderReview
        $this->postJson("/api/applications/{$appId}/assessment/plant-pricing", [
            'items' => [[
                'id' => $plantItem['id'],
                'unit_value' => 450,
                'custom_plant_kind' => 'Calamansi Dwarf Hybrid',
            ]],
        ])->assertOk();

        $this->postJson("/api/applications/{$appId}/assessment/taxability", [
            'is_taxable' => false,
            'exemption_reason' => 'RA 7160 Sec. 234(b) — Charitable Educational Use Verified',
        ])->assertOk()
            ->assertJsonPath('taxability_status', 'Exempt');

        // Approval now succeeds, issues Exempt TD, marks Verified_Claim, and does NOT create a tax bill
        $approved = $this->postJson("/api/applications/{$appId}/approve", [
            'remarks' => 'Priced custom plant and verified statutory exemption.',
        ])->assertOk()
            ->assertJsonPath('propertyRecord.taxabilityStatus', 'Exempt')
            ->assertJsonPath('propertyRecord.exemptionClaimStatus', ExemptionClaimStatus::VerifiedClaim->value)
            ->assertJsonPath('assessmentSummary.taxabilityStatus', 'Exempt');

        $exemptAssessment = Assessment::where('application_id', $appId)->firstOrFail();
        $this->assertGreaterThan(0, (float) $exemptAssessment->total_assessed_value);
        $this->assertEquals(
            (float) $exemptAssessment->total_assessed_value,
            (float) $exemptAssessment->taxDeclaration->total_assessed_value,
        );
        $tdId = $exemptAssessment->taxDeclaration->id;
        $this->assertDatabaseMissing('tax_bills', ['tax_declaration_id' => $tdId]);
        $this->assertNotEmpty($approved->json('assessmentSummary.tdNumber'));
    }

    public function test_rbac_blocks_taxpayer_and_cashier_from_assessment_endpoints_and_reassessment_rules_hold(): void
    {
        $app = Application::factory()->create([
            'taxpayer_id' => $this->taxpayer->id,
            'taxpayer_name' => $this->taxpayer->display_name,
            'barangay' => 'Bell (Poblacion)',
            'status' => ApplicationStatus::Active,
            'created_by' => $this->clerk->id,
        ]);

        $workflow = app(AssessmentWorkflowService::class);
        $assessment = $workflow->saveDraft($app, [
            'pin' => '026-20-0002-001-90',
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Residential',
                'actual_use' => 'Residential',
                'area_sqm' => 200,
                'unit_value' => 1000,
                'adjustment_factor_pct' => 0,
            ]],
        ], $this->clerk);

        // 1. Taxpayer and Cashier get 403 on internal assessment & reassessment routes
        foreach ([$this->taxpayerUser, $this->cashier] as $unauthorized) {
            Sanctum::actingAs($unauthorized);
            $this->getJson("/api/applications/{$app->id}/assessment")->assertForbidden();
            $this->getJson("/api/applications/{$app->id}/reassessments")->assertForbidden();
            $this->getJson('/api/assessments/smv')->assertForbidden();
            $this->postJson('/api/assessments/calculate', ['items' => []])->assertForbidden();
        }

        // 2. Reassessment blocked on Draft (non-Authorized) assessment
        Sanctum::actingAs($this->clerk);
        $this->postJson("/api/applications/{$app->id}/reassessments", [
            'adjustment_pct' => 10,
            'reassessment_type' => 'Increase',
            'reason' => 'Attempt before authorization',
        ])->assertStatus(422);

        // 3. Rejecting legacy Active assessment can be reopened back to Draft
        $workflow->submitForReview($assessment, $this->clerk);
        $workflow->reject($assessment->fresh(), $this->assessor, 'Needs updated measurements');

        $this->postJson("/api/applications/{$app->id}/assessment/reopen")
            ->assertOk()
            ->assertJsonPath('status', 'Draft');

        // 4. Authorize assessment, then verify Assessor cannot self-approve own reassessment
        $assessment = $assessment->fresh();
        $workflow->submitForReview($assessment, $this->clerk);
        $workflow->approveAndAuthorize($assessment->fresh(), $this->assessor, 'Authorized');

        Sanctum::actingAs($this->assessor);
        $selfReassess = $this->postJson("/api/applications/{$app->id}/reassessments", [
            'adjustment_pct' => 5,
            'reassessment_type' => 'Increase',
            'reason' => 'Self-initiated adjustment',
            'effective_year' => 2027,
            'effective_quarter' => 1,
        ])->assertCreated();

        $this->postJson('/api/reassessments/'.$selfReassess->json('id').'/approve', [
            'remarks' => 'Attempting self-approval',
        ])->assertStatus(422);
    }

    public function test_appraisal_encodes_property_identifiers_classification_and_area_and_syncs_to_application(): void
    {
        Sanctum::actingAs($this->clerk);

        // 1. Create Draft without PIN, ARP, Classification, Actual Use, or Total Area (now authored in Appraisal)
        $draftRes = $this->postJson('/api/applications', [
            'asDraft' => true,
            'priorRecordSearchConfirmed' => true,
            'taxpayerId' => $this->taxpayer->id,
            'propertyType' => 'Residential',
            'property' => [
                'pin' => null,
                'arpNumber' => null,
                'titleType' => 'TCT',
                'titleNumber' => 'TCT-2026-5501',
                'propertyKind' => 'Land',
                'landClassification' => null,
                'actualUse' => null,
                'totalArea' => 0,
                'areaUnit' => 'sq.m',
            ],
            'location' => [
                'street' => 'Purok 2',
                'barangay' => 'Carangcang',
                'municipality' => 'Magarao',
                'province' => 'Camarines Sur',
                'zip' => '4403',
            ],
            'technical' => [
                'northBoundary' => 'Lot 1',
                'southBoundary' => 'Lot 2',
                'eastBoundary' => 'Barangay Road',
                'westBoundary' => 'Irrigation Canal',
                'mappingReference' => 'TMCR-0003-001-05',
                'ocularInspectionDate' => now()->toDateString(),
                'boundariesVerified' => true,
            ],
        ])->assertCreated();

        $appId = $draftRes->json('id');

        // 2. Invalid BLGF PIN format is rejected when saving Appraisal
        $this->postJson("/api/applications/{$appId}/assessment", [
            'pin' => 'INVALID-PIN',
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Agricultural',
                'actual_use' => 'Agricultural',
                'area_sqm' => 15000,
                'unit_value' => 120,
                'adjustment_factor_pct' => 0,
                'details' => [
                    'area_unit' => 'hectares',
                    'declared_area' => 1.5,
                ],
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['pin']);

        // 3. Valid Appraisal save encodes PIN, ARP, Classification, Actual Use, and Area (in hectares) and mirrors to Application
        $this->postJson("/api/applications/{$appId}/assessment", [
            'pin' => '026-20-0003-001-55',
            'arp_number' => 'ARP-2026-0055',
            'is_taxable' => true,
            'effective_year' => 2026,
            'effective_quarter' => 1,
            'items' => [[
                'item_type' => 'Land',
                'classification' => 'Agricultural',
                'actual_use' => 'Agricultural',
                'area_sqm' => 15000,
                'unit_value' => 120,
                'adjustment_factor_pct' => 0,
                'details' => [
                    'area_unit' => 'hectares',
                    'declared_area' => 1.5,
                ],
            ]],
        ])->assertOk()
            ->assertJsonPath('pin', '026-20-0003-001-55')
            ->assertJsonPath('arp_number', 'ARP-2026-0055');

        $appRes = $this->getJson("/api/applications/{$appId}")->assertOk();
        $appRes
            ->assertJsonPath('propertyType', 'Agricultural')
            ->assertJsonPath('property.pin', '026-20-0003-001-55')
            ->assertJsonPath('property.arpNumber', 'ARP-2026-0055')
            ->assertJsonPath('property.landClassification', 'Agricultural')
            ->assertJsonPath('property.actualUse', 'Agricultural')
            ->assertJsonPath('property.totalArea', '1.5000')
            ->assertJsonPath('property.areaUnit', 'hectares')
            ->assertJsonPath('technical.pinStatus', 'Proposed');

        // 4. Upload required documents and submit the unified packet successfully
        foreach ($appRes->json('requiredDocuments') as $docType) {
            $this->post("/api/applications/{$appId}/documents", [
                'type' => $docType,
                'file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
            ])->assertCreated();
        }

        $this->postJson("/api/applications/{$appId}/submit")
            ->assertOk()
            ->assertJsonPath('status', ApplicationStatus::UnderReview->value);
    }
}
