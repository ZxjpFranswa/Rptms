<?php

namespace App\Http\Controllers\Api;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\Reassessment;
use App\Models\SmvUnitValue;
use App\Rules\ValidPinFormat;
use App\Services\AppraisalCalculationService;
use App\Services\AssessmentWorkflowService;
use App\Services\StoragePathResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssessmentController extends Controller
{
    public function __construct(
        private readonly AppraisalCalculationService $calculator,
        private readonly AssessmentWorkflowService $workflow,
    ) {}

    /**
     * Role-scoped assessment workspace list.
     *
     * Clerks see every property (with or without an assessment yet);
     * assessors only see assessments that have been submitted for review.
     */
    public function index(Request $request): JsonResponse
    {
        $isAssessor = $request->user()->role === UserRole::MunicipalAssessor;

        $base = Application::query()
            ->visibleToStaff()
            ->with(['assessment.taxDeclaration', 'assessment.items', 'propertyDetail', 'technicalData', 'property']);

        if ($isAssessor) {
            // Assessor workspace: unified packets under review / on hold + legacy active properties awaiting or holding authorized TDs.
            $base->whereIn('status', [
                ApplicationStatus::UnderReview,
                ApplicationStatus::OnHold,
                ApplicationStatus::Active,
            ])->whereHas('assessment', fn ($q) => $q->whereIn('status', ['UnderReview', 'Approved', 'Authorized']));
        } else {
            // Clerk / Admin workspace: in-progress registration drafts/returns (excluding taxpayer-returned Stage 1 docs), packets under review, and active properties.
            $base->where(function ($q) {
                $q->whereIn('status', [
                    ApplicationStatus::Draft,
                    ApplicationStatus::PendingIntake,
                    ApplicationStatus::UnderReview,
                    ApplicationStatus::OnHold,
                    ApplicationStatus::Active,
                ])->orWhere(function ($ret) {
                    $ret->where('status', ApplicationStatus::Returned)
                        ->where(function ($rt) {
                            $rt->whereNull('return_target')
                                ->orWhere('return_target', '!=', 'taxpayer');
                        });
                });
            });
        }

        // Stats ignore search/filter so the header cards stay stable.
        $all = (clone $base)->get();
        $count = fn (string $status) => $all->filter(fn ($a) => $a->assessment?->status === $status)->count();
        $stats = [
            'not_started' => $all->whereNull('assessment')->count(),
            'draft' => $count('Draft'),
            'under_review' => $count('UnderReview'),
            'returned' => $count('Returned'),
            'approved' => $count('Approved'),
            'authorized' => $count('Authorized'),
            'rejected' => $count('Rejected'),
            'total_market_value' => round((float) $all->sum(fn ($a) => (float) ($a->assessment?->total_market_value ?? 0)), 2),
            'total_assessed_value' => round((float) $all->sum(fn ($a) => (float) ($a->assessment?->total_assessed_value ?? 0)), 2),
        ];

        if ($status = $request->query('status')) {
            if ($status === 'NotStarted') {
                $base->whereDoesntHave('assessment');
            } elseif ($status === 'PendingReview') {
                $base->whereHas('assessment', fn ($q) => $q->whereIn('status', ['UnderReview', 'Approved']));
            } else {
                $base->whereHas('assessment', fn ($q) => $q->where('status', $status));
            }
        }

        if ($barangay = $request->query('barangay')) {
            $base->where('barangay', $barangay);
        }

        if ($class = $request->query('classification')) {
            $base->where('property_type', $class);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $base->where(function ($q) use ($search) {
                $q->where('intake_ref', 'like', "%{$search}%")
                    ->orWhere('taxpayer_name', 'like', "%{$search}%")
                    ->orWhere('barangay', 'like', "%{$search}%")
                    ->orWhereHas('propertyDetail', fn ($p) => $p->where('pin', 'like', "%{$search}%"));
            });
        }

        $page = $base->orderByDesc('updated_at')->paginate((int) $request->query('per_page', 15));

        $rows = $page->getCollection()->map(function (Application $app) {
            $a = $app->assessment;
            $rawArea = (float) ($app->property?->total_area ?? $app->propertyDetail?->total_area ?? 0);
            $areaUnit = $app->property?->area_unit ?? $app->propertyDetail?->area_unit ?? 'sq.m';
            $areaSqm = $areaUnit === 'hectares' ? round($rawArea * 10000, 2) : round($rawArea, 2);

            return [
                'application_id' => $app->id,
                'property_id' => $app->property_id,
                'intake_ref' => $app->intake_ref,
                'taxpayer_name' => $app->taxpayer_name,
                'barangay' => $app->barangay,
                'property_type' => $app->property_type,
                'property_kind' => $app->propertyDetail?->property_kind ?? 'Land',
                'pin' => $app->property?->pin ?? $app->propertyDetail?->pin,
                'arp_number' => $app->property?->arp_number ?? $app->propertyDetail?->arp_number,
                'land_classification' => $app->propertyDetail?->land_classification,
                'declared_actual_use' => $app->propertyDetail?->actual_use,
                'declared_market_value' => $app->propertyDetail?->declared_market_value !== null
                    ? (float) $app->propertyDetail->declared_market_value
                    : null,
                // Always provide sq.m to Appraisal so hectares are never undervalued 10,000x
                'total_area' => $areaSqm,
                'declared_area' => $rawArea,
                'area_unit' => $areaUnit,
                'total_area_sqm' => $areaSqm,
                'building_type' => $app->technicalData?->building_type,
                'building_classification' => $app->technicalData?->building_classification,
                'building_actual_use' => $app->technicalData?->building_actual_use,
                'building_area' => (float) ($app->technicalData?->building_area ?? 0),
                'building_storeys' => (int) ($app->technicalData?->floors ?? 0),
                'building_year_built' => $app->technicalData?->year_built ? (int) $app->technicalData->year_built : null,
                'buildings' => $app->technicalData?->resolvedBuildings() ?? [],
                'plants_trees' => $app->technicalData?->plants_trees ?? [],
                'tax_exempt' => (bool) $app->tax_exempt,
                'exemption_claim_status' => $app->exemption_claim_status instanceof \BackedEnum
                    ? $app->exemption_claim_status->value
                    : ($app->exemption_claim_status ?? 'None'),
                'exemption_notes' => $app->exemption_notes,
                'has_source_conflict' => (bool) ($app->propertyDetail?->has_source_conflict ?? false),
                'source_conflict_notes' => $app->propertyDetail?->source_conflict_notes,
                'application_status' => $app->status->value,
                'assessment' => $a ? [
                    'id' => $a->id,
                    'status' => $a->status,
                    'total_market_value' => $a->total_market_value,
                    'total_assessed_value' => $a->total_assessed_value,
                    'submitted_at' => $a->submitted_at,
                    'updated_at' => $a->updated_at,
                    'td_number' => $a->taxDeclaration?->td_number,
                ] : null,
            ];
        });

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
            'stats' => $stats,
        ]);
    }

    /**
     * Calculate appraisal preview dynamically without saving.
     */
    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'barangay' => ['nullable', 'string'],
            'is_taxable' => ['nullable', 'boolean'],
            'annual_tax_increase_pct' => ['nullable', 'numeric'],
            'annual_tax_increase_enabled' => ['nullable', 'boolean'],
            'effective_year' => ['nullable', 'integer', 'min:2000', 'max:2099'],
            'items' => ['required', 'array'],
            'items.*.item_type' => ['required', 'string'],
            'items.*.classification' => ['required', 'string'],
            'items.*.actual_use' => ['required', 'string'],
            'items.*.area_sqm' => ['numeric', 'min:0'],
            'items.*.unit_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.adjustment_factor_pct' => ['nullable', 'numeric'],
            'items.*.assessment_level_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.details' => ['nullable', 'array'],
        ]);

        $barangay = $data['barangay'] ?? '';
        $isTaxable = $data['is_taxable'] ?? true;
        $calculated = $this->calculator->computeTotals($data['items'], $isTaxable, [
            'barangay' => $barangay,
            'annual_tax_increase_pct' => (float) ($data['annual_tax_increase_pct'] ?? 0),
            'annual_tax_increase_enabled' => (bool) ($data['annual_tax_increase_enabled'] ?? false),
            'effective_year' => (int) ($data['effective_year'] ?? date('Y')),
        ]);

        return response()->json($calculated);
    }

    /**
     * Fetch SMV base unit value recommendations.
     */
    public function smvValues(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'barangay' => ['nullable', 'string'],
            'classification' => ['nullable', 'string'],
            'effective_year' => ['nullable', 'integer', 'min:1900', 'max:2200'],
        ]);
        $effectiveYear = (int) ($filters['effective_year'] ?? now()->year);

        $query = SmvUnitValue::query();
        if (! empty($filters['barangay'])) {
            $query->where('barangay', $filters['barangay']);
        }
        if (! empty($filters['classification'])) {
            $query->where('classification', $filters['classification']);
        }

        return response()->json($query
            ->where('revision_year', '<=', $effectiveYear)
            ->orderByDesc('revision_year')
            ->get([
                'id',
                'barangay',
                'classification',
                'sub_classification',
                'unit_value',
                'revision_year',
            ]));
    }

    /**
     * Fetch the schedule of values for Plants and Trees.
     */
    public function plantsSchedule(): JsonResponse
    {
        return response()->json(AppraisalCalculationService::getPlantSchedule());
    }

    /**
     * Fetch the local building structural-type value and depreciation schedule.
     */
    public function buildingSchedule(): JsonResponse
    {
        return response()->json(AppraisalCalculationService::getBuildingSchedule());
    }

    public function modifierSchedule(): JsonResponse
    {
        return response()->json(AppraisalCalculationService::getModifierSchedule());
    }

    /**
     * Automatic lookup of plant/tree unit price value by species and age.
     */
    public function lookupPlantValue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'species' => ['required', 'string'],
            'age' => ['nullable', 'numeric', 'min:0'],
            'bearing_status' => ['nullable', 'in:Bearing,Non-bearing,N/A'],
        ]);

        $pricing = $this->calculator->getPlantUnitValue(
            $data['species'],
            (float) ($data['age'] ?? 0),
            $data['bearing_status'] ?? null,
        );

        return response()->json($pricing);
    }

    /**
     * Get assessment for a given application with full valuation summary.
     */
    public function show(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $assessment = $application->assessment()
            ->with([
                'items',
                'taxDeclaration',
                'statusHistories.actor',
                'creator',
                'reviewer',
                'authorizer',
                'reassessments.creator:id,full_name',
                'reassessments.approver:id,full_name',
            ])
            ->first();

        if (!$assessment) {
            return response()->json(['message' => 'No assessment record found.'], 404);
        }

        // Generate automatic valuation summary, tax calculations, and annual projections
        $itemsArray = $assessment->items->map(fn ($i) => [
            'item_type' => $i->item_type,
            'classification' => $i->classification,
            'actual_use' => $i->actual_use,
            'area_sqm' => (float) $i->area_sqm,
            'unit_value' => (float) $i->unit_value,
            'adjustment_factor_pct' => (float) $i->adjustment_factor_pct,
            'assessment_level_pct' => (float) $i->assessment_level_pct,
            'details' => $i->details ?? [],
        ])->toArray();

        $computed = $this->calculator->computeTotals(
            $itemsArray,
            $assessment->taxability_status === 'Taxable',
            [
                'barangay' => $application->barangay ?? '',
                'annual_tax_increase_pct' => (float) ($assessment->annual_tax_increase_pct ?? 0),
                'annual_tax_increase_enabled' => (bool) ($assessment->annual_tax_increase_enabled ?? false),
                'effective_year' => $assessment->effective_year,
            ]
        );

        $application->loadMissing(['propertyDetail', 'location', 'technicalData', 'property', 'currentDocuments.verifier']);
        $formatDoc = fn ($d) => [
            'id' => $d->id,
            'type' => $d->type,
            'uploadStatus' => $d->upload_status?->value ?? (string) $d->upload_status,
            'fileName' => $d->file_name,
            'originalFileName' => $d->original_file_name,
            'storageFolder' => StoragePathResolver::extractStorageFolder($d->storage_path),
            'fileSize' => $d->file_size,
            'mimeType' => $d->mime_type,
            'documentRefNo' => $d->document_ref_no,
            'issuedDate' => $d->issued_date?->format('Y-m-d'),
            'isCertifiedTrueCopy' => (bool) $d->is_certified_true_copy,
            'verifiedAt' => $d->verified_at?->toIso8601String(),
            'verifierName' => $d->verifier?->full_name,
            'reviewRemarks' => $d->review_remarks,
            'downloadUrl' => url("/api/applications/{$application->id}/documents/".rawurlencode($d->type)),
        ];

        $allUploadedDocs = $application->currentDocuments
            ->filter(fn ($d) => (bool) $d->storage_path)
            ->map($formatDoc)
            ->values();

        $verifiedDocs = $application->currentDocuments
            ->filter(fn ($d) => $d->storage_path && $d->upload_status?->value === 'Verified')
            ->map($formatDoc)
            ->values();

        $rawArea = (float) ($application->property?->total_area ?? $application->propertyDetail?->total_area ?? 0);
        $areaUnit = $application->property?->area_unit ?? $application->propertyDetail?->area_unit ?? 'sq.m';
        $areaSqm = $areaUnit === 'hectares' ? round($rawArea * 10000, 2) : round($rawArea, 2);

        $response = $assessment->toArray();
        $response['application_status'] = $application->status->value;
        $response['valuation_summary'] = $computed['valuation_summary'] ?? null;
        $response['tax_summary'] = $computed['tax_summary'] ?? null;
        $response['annual_tax_increase'] = $computed['annual_tax_increase'] ?? null;
        $response['registration_context'] = [
            'intake_ref' => $application->intake_ref,
            'application_status' => $application->status->value,
            'property_id' => $application->property_id,
            'record_status' => $application->property?->record_status?->value ?? ($application->status === ApplicationStatus::Active ? 'Active' : 'Pending'),
            'property_kind' => $application->propertyDetail?->property_kind ?? 'Land',
            'declared_classification' => $application->propertyDetail?->land_classification ?? $application->property_type,
            'declared_actual_use' => $application->propertyDetail?->actual_use ?? '',
            'declared_area' => $rawArea,
            'area_unit' => $areaUnit,
            'total_area_sqm' => $areaSqm,
            'declared_market_value' => $application->propertyDetail?->declared_market_value !== null
                ? (float) $application->propertyDetail->declared_market_value
                : null,
            'property_description' => $application->propertyDetail?->property_description ?? '',
            'title_type' => $application->propertyDetail?->title_type ?? '',
            'title_number' => $application->propertyDetail?->title_number ?? '',
            'survey_number' => $application->propertyDetail?->survey_number ?? '',
            'cadastral_lot_no' => $application->propertyDetail?->cadastral_lot_no ?? '',
            'block_no' => $application->propertyDetail?->block_no ?? '',
            'exemption_claim_status' => $application->exemption_claim_status instanceof \BackedEnum
                ? $application->exemption_claim_status->value
                : ($application->exemption_claim_status ?? 'None'),
            'exemption_notes' => $application->exemption_notes,
            'has_source_conflict' => (bool) ($application->propertyDetail?->has_source_conflict ?? false),
            'source_conflict_notes' => $application->propertyDetail?->source_conflict_notes,
            'mapping_reference' => $application->technicalData?->mapping_reference,
            'ocular_inspection_date' => $application->technicalData?->ocular_inspection_date?->format('Y-m-d'),
            'technical_verification_notes' => $application->technicalData?->technical_verification_notes,
            'boundaries_verified' => (bool) ($application->technicalData?->boundaries_verified ?? false),
            'buildings' => $application->technicalData?->resolvedBuildings() ?? [],
            'plants_trees' => $application->technicalData?->plants_trees ?? [],
            'approved_at' => $application->approved_at?->toIso8601String(),
            'verified_documents' => $verifiedDocs,
            'all_documents' => $allUploadedDocs,
        ];

        return response()->json($response);
    }

    /**
     * Initialize or re-sync a Draft Assessment from the application's Property Registration details (Clerk).
     */
    public function syncFromRegistration(Request $request, Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $forceSync = $request->boolean('force_sync', false);
        $assessment = $this->workflow->initializeOrSyncDraftFromRegistration($application, $request->user(), $forceSync);

        if (! $assessment) {
            return response()->json([
                'message' => 'Unable to initialize appraisal draft for this application status.',
            ], 422);
        }

        return $this->show($application);
    }

    /**
     * Save/Update draft assessment record (Clerk).
     */
    public function store(Request $request, Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $data = $request->validate([
            'pin' => ['nullable', 'string', 'max:60', new ValidPinFormat()],
            'arp_number' => ['nullable', 'string', 'max:60'],
            'is_taxable' => ['nullable', 'boolean'],
            'exemption_reason' => ['nullable', 'string'],
            'effective_year' => ['nullable', 'integer', 'min:2000', 'max:2099'],
            'effective_quarter' => ['nullable', 'integer'],
            'annual_tax_increase_pct' => ['nullable', 'numeric'],
            'annual_tax_increase_enabled' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array'],
        ]);

        $assessment = $this->workflow->saveDraft($application, $data, $request->user());

        return response()->json($assessment, 200);
    }

    /**
     * Apply land-value modifiers during assessor review without changing workflow status.
     */
    public function updateLandPriceAdjustments(Request $request, Application $application): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'uuid'],
            'items.*.price_modifiers' => ['required', 'array'],
        ]);
        $assessment = $application->assessment;

        if (!$assessment) {
            return response()->json(['message' => 'No assessment record found.'], 404);
        }

        $updated = $this->workflow->updateLandPriceAdjustments(
            $assessment,
            $data['items'],
            $request->user(),
        );

        return response()->json($updated);
    }

    /**
     * Save assessor-entered building unit values and depreciation during review.
     */
    public function updateBuildingPricing(Request $request, Application $application): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'uuid'],
            'items.*.area_sqm' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_value' => ['required', 'numeric', 'min:0'],
            'items.*.depreciation_pct' => ['required', 'numeric', 'min:0', 'max:80'],
            'items.*.floor_valuations' => ['sometimes', 'array'],
            'items.*.floor_valuations.*.floor' => ['required', 'integer', 'min:1'],
            'items.*.floor_valuations.*.area_sqm' => ['required', 'numeric', 'gt:0'],
            'items.*.floor_valuations.*.unit_value' => ['required', 'numeric', 'gt:0'],
        ]);
        $assessment = $application->assessment;

        if (!$assessment) {
            return response()->json(['message' => 'No assessment record found.'], 404);
        }

        $updated = $this->workflow->updateBuildingPricing(
            $assessment,
            $data['items'],
            $request->user(),
        );

        return response()->json($updated);
    }

    /**
     * Save custom ("Other") plant/tree unit pricing entered by the Municipal Assessor during review.
     */
    public function updateCustomPlantPricing(Request $request, Application $application): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'uuid'],
            'items.*.unit_value' => ['required', 'numeric', 'gt:0'],
            'items.*.custom_plant_kind' => ['nullable', 'string', 'max:120'],
        ]);

        $assessment = $application->assessment;
        if (! $assessment) {
            return response()->json(['message' => 'No assessment record found.'], 404);
        }

        $updated = $this->workflow->updateCustomPlantPricing(
            $assessment,
            $data['items'],
            $request->user(),
        );

        return response()->json($updated);
    }

    /**
     * Update official Taxable vs. Exempt determination during Municipal Assessor review.
     */
    public function updateTaxability(Request $request, Application $application): JsonResponse
    {
        $data = $request->validate([
            'is_taxable' => ['required', 'boolean'],
            'exemption_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $assessment = $application->assessment;
        if (! $assessment) {
            return response()->json(['message' => 'No assessment record found.'], 404);
        }

        $updated = $this->workflow->updateTaxability(
            $assessment,
            (bool) $data['is_taxable'],
            $data['exemption_reason'] ?? null,
            $request->user(),
        );

        return response()->json($updated);
    }

    /**
     * Submit assessment for Municipal Assessor review (Clerk).
     */
    public function submit(Request $request, Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $assessment = $application->assessment;
        if (!$assessment) {
            return response()->json(['message' => 'Please save assessment draft before submitting.'], 422);
        }

        $submitted = $this->workflow->submitForReview($assessment, $request->user());

        return response()->json($submitted);
    }

    /**
     * Pending assessments review queue for Municipal Assessor.
     */
    public function reviewQueue(Request $request): JsonResponse
    {
        $assessments = Assessment::query()
            ->whereIn('status', ['UnderReview', 'Approved'])
            ->with(['application.taxpayer', 'application.propertyDetail', 'application.location', 'items'])
            ->orderByDesc('updated_at')
            ->paginate((int) $request->query('per_page', 50));

        return response()->json($assessments);
    }

    /**
     * Approve assessment decision (Assessor).
     */
    public function approve(Request $request, Application $application): JsonResponse
    {
        $assessment = $application->assessment;
        if (!$assessment) {
            return response()->json(['message' => 'Assessment record not found.'], 404);
        }

        $data = $request->validate(['remarks' => ['nullable', 'string']]);
        $approved = $this->workflow->approve($assessment, $request->user(), $data['remarks'] ?? '');

        return response()->json($approved);
    }

    /**
     * Return assessment back to clerk (Assessor).
     */
    public function returnAssessment(Request $request, Application $application): JsonResponse
    {
        $assessment = $application->assessment;
        if (!$assessment) {
            return response()->json(['message' => 'Assessment record not found.'], 404);
        }

        $data = $request->validate(['reason' => ['required', 'string']]);
        $returned = $this->workflow->returnToClerk($assessment, $request->user(), $data['reason']);

        return response()->json($returned);
    }

    /**
     * Reject assessment (Assessor).
     */
    public function reject(Request $request, Application $application): JsonResponse
    {
        $assessment = $application->assessment;
        if (!$assessment) {
            return response()->json(['message' => 'Assessment record not found.'], 404);
        }

        $data = $request->validate(['reason' => ['required', 'string']]);
        $rejected = $this->workflow->reject($assessment, $request->user(), $data['reason']);

        return response()->json($rejected);
    }

    /**
     * Reopen a Rejected assessment back to Draft on an Active property (Clerk or Assessor).
     */
    public function reopen(Request $request, Application $application): JsonResponse
    {
        $assessment = $application->assessment;
        if (! $assessment) {
            return response()->json(['message' => 'Assessment record not found.'], 404);
        }

        $reopened = $this->workflow->reopenRejected($assessment, $request->user());

        return response()->json($reopened);
    }

    /**
     * Authorize final assessment & generate Tax Declaration (Assessor).
     */
    public function authorizeAssessment(Request $request, Application $application): JsonResponse
    {
        $assessment = $application->assessment;
        if (!$assessment) {
            return response()->json(['message' => 'Assessment record not found.'], 404);
        }

        $taxDeclaration = $this->workflow->authorize($assessment, $request->user());

        return response()->json($taxDeclaration);
    }

    /**
     * Get all reassessments for an application/property.
     */
    public function reassessments(Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $reassessments = $application->reassessments()
            ->with(['creator:id,full_name', 'approver:id,full_name', 'declarationChange'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json($reassessments);
    }

    /**
     * Preview reassessment price changes (increase or decrease).
     */
    public function previewReassessment(Request $request, Application $application): JsonResponse
    {
        $this->authorize('view', $application);

        $assessment = $application->assessment;
        if (!$assessment) {
            return response()->json(['message' => 'Assessment not found.'], 404);
        }

        $data = $request->validate([
            'adjustment_pct' => ['required', 'numeric'],
            'reassessment_type' => ['nullable', 'string'],
            'effective_year' => ['nullable', 'integer', 'min:2000', 'max:2099'],
            'effective_quarter' => ['nullable', 'integer'],
        ]);

        $preview = $this->workflow->previewReassessment($assessment, $data);

        return response()->json($preview);
    }

    /**
     * Create a new reassessment record for price changes (increase or decrease).
     */
    public function storeReassessment(Request $request, Application $application): JsonResponse
    {
        $assessment = $application->assessment;
        if (!$assessment) {
            return response()->json(['message' => 'Assessment not found.'], 404);
        }

        $data = $request->validate([
            'adjustment_pct' => ['required', 'numeric'],
            'reassessment_type' => ['required', 'string'], // Increase, Decrease, GeneralRevision, etc.
            'reason' => ['required', 'string', 'max:500'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'effective_year' => ['nullable', 'integer', 'min:2000', 'max:2099'],
            'effective_quarter' => ['nullable', 'integer'],
            'adjustment_mode' => ['nullable', 'string'],
        ]);

        $reassessment = $this->workflow->createReassessment($assessment, $data, $request->user());

        return response()->json($reassessment, 201);
    }

    /**
     * Approve and apply a reassessment (Municipal Assessor).
     */
    public function approveReassessment(Request $request, Reassessment $reassessment): JsonResponse
    {
        $data = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $approved = $this->workflow->approveReassessment($reassessment, $request->user(), $data['remarks'] ?? null);

        return response()->json($approved);
    }

    /**
     * Reject a reassessment request (Municipal Assessor).
     */
    public function rejectReassessment(Request $request, Reassessment $reassessment): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $rejected = $this->workflow->rejectReassessment($reassessment, $request->user(), $data['reason']);

        return response()->json($rejected);
    }
}
