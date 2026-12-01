<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\AssessmentItem;
use App\Models\AssessmentStatusHistory;
use App\Models\DeclarationChange;
use App\Models\Reassessment;
use App\Models\TaxDeclaration;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class AssessmentWorkflowService
{
    public function __construct(
        private readonly AppraisalCalculationService $calculator,
        private readonly BillingService $billingService,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Save or update draft assessment details.
     */
    public function saveDraft(Application $application, array $payload, User $user): Assessment
    {
        if ($application->status !== ApplicationStatus::Active) {
            throw ValidationException::withMessages([
                'application' => 'Assessments can only be created for active registered properties.',
            ]);
        }

        $existing = $application->assessment;
        if ($existing && ! in_array($existing->status, ['Draft', 'Returned'])) {
            throw ValidationException::withMessages([
                'status' => 'This assessment is locked and can no longer be edited.',
            ]);
        }

        return DB::transaction(function () use ($application, $payload, $user) {
            // Per BLGF / RA 7160, registered properties default to Taxable until formally determined Exempt in Assessment.
            $isTaxable = (bool) Arr::get($payload, 'is_taxable', true);
            $itemsData = Arr::get($payload, 'items', []);
            $isAdministrator = $user->role === UserRole::Administrator;
            foreach ($itemsData as &$itemData) {
                if (! in_array(Arr::get($itemData, 'item_type'), ['Plants/Trees', 'Plants & Trees'], true)) {
                    continue;
                }

                $details = Arr::get($itemData, 'details', []);
                $plantKind = trim((string) Arr::get($details, 'plant_kind', 'Coconut'));
                if (strcasecmp($plantKind, 'Other') === 0) {
                    if ($isAdministrator && (trim((string) Arr::get($details, 'custom_plant_kind', '')) === '' || (float) Arr::get($itemData, 'unit_value', 0) <= 0)) {
                        throw ValidationException::withMessages([
                            'items' => 'Enter the custom plant/tree name and a positive unit value.',
                        ]);
                    }
                    if (! $isAdministrator) {
                        $itemData['unit_value'] = 0;
                    }
                    $details['manual_unit_value'] = $isAdministrator;
                } elseif (! $isAdministrator) {
                    $details['manual_unit_value'] = false;
                }

                $itemData['details'] = $details;
            }
            unset($itemData);
            $annualIncreasePct = (float) Arr::get($payload, 'annual_tax_increase_pct', 0.0);
            $annualIncreaseEnabled = (bool) Arr::get($payload, 'annual_tax_increase_enabled', false);
            $effectiveYear = (int) Arr::get($payload, 'effective_year', date('Y'));
            $effectiveQuarter = (int) Arr::get($payload, 'effective_quarter', 1);

            $computed = $this->calculator->computeTotals($itemsData, $isTaxable, [
                'annual_tax_increase_pct' => $annualIncreasePct,
                'annual_tax_increase_enabled' => $annualIncreaseEnabled,
                'effective_year' => $effectiveYear,
                'barangay' => $application->barangay ?? '',
            ]);

            /** @var Assessment $assessment */
            $assessment = Assessment::updateOrCreate(
                ['application_id' => $application->id],
                [
                    'property_id' => $application->property_id,
                    'pin' => Arr::get($payload, 'pin', $application->propertyDetail?->pin ?? ''),
                    'arp_number' => Arr::get($payload, 'arp_number', $application->propertyDetail?->arp_number ?? ''),
                    'total_market_value' => $computed['total_market_value'],
                    'total_assessed_value' => $computed['total_assessed_value'],
                    'taxability_status' => $isTaxable ? 'Taxable' : 'Exempt',
                    'exemption_reason' => Arr::get($payload, 'exemption_reason', $application->exemption_notes),
                    'effective_year' => $effectiveYear,
                    'effective_quarter' => $effectiveQuarter,
                    'annual_tax_increase_pct' => $annualIncreasePct,
                    'annual_tax_increase_enabled' => $annualIncreaseEnabled,
                    'status' => 'Draft',
                    'remarks' => Arr::get($payload, 'remarks', ''),
                    'created_by' => $user->id,
                ]
            );

            // Replace items
            $assessment->items()->delete();
            foreach ($computed['items'] as $item) {
                $assessment->items()->create($item);
            }

            $this->recordHistory($assessment, null, 'Draft', $user, 'Assessment draft created/updated by clerk');

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories']);
        });
    }

    /**
     * Automatically pre-populate a Draft Assessment (Land + optional Building item)
     * immediately after an application is approved and activated by the Municipal Assessor.
     * Fails gracefully if SMV/assessment-level schedules are not configured yet so registration
     * approval is never rolled back.
     */
    public function autoInitializeDraftFromRegistration(Application $application, User $actor): ?Assessment
    {
        if ($application->status !== ApplicationStatus::Active) {
            return null;
        }

        if ($application->assessment()->exists()) {
            return $application->assessment()->with(['items', 'taxDeclaration', 'statusHistories'])->first();
        }

        try {
            $application->loadMissing(['property', 'propertyDetail', 'location', 'technicalData']);

            $detail = $application->propertyDetail;
            $technical = $application->technicalData;
            $barangay = trim((string) ($application->location?->barangay ?: $application->barangay));

            $rawArea = (float) ($application->property?->total_area ?? $detail?->total_area ?? 0);
            $areaUnit = $application->property?->area_unit ?? $detail?->area_unit ?? 'sq.m';
            $areaSqm = $areaUnit === 'hectares' ? round($rawArea * 10000, 2) : round($rawArea, 2);

            $classification = trim((string) ($detail?->land_classification ?: $application->property_type ?: 'Residential'));
            $actualUse = trim((string) ($detail?->actual_use ?? '')) ?: $classification;
            $effectiveYear = (int) now()->year;

            $itemsData = [
                [
                    'item_type' => 'Land',
                    'classification' => $classification,
                    'actual_use' => $actualUse,
                    'area_sqm' => max(0.0, $areaSqm),
                    'unit_value' => 0,
                    'adjustment_factor_pct' => 0,
                    'assessment_level_pct' => 0,
                    'details' => [],
                ],
            ];

            $propertyKind = trim((string) ($detail?->property_kind ?? 'Land'));
            if (strcasecmp($propertyKind, 'Land with Improvements') === 0) {
                $buildingArea = max(0.0, (float) ($technical?->building_area ?? 0));
                $storeys = max(1, (int) ($technical?->floors ?? 1));
                $structuralType = $this->normalizeBuildingStructuralType($technical?->building_type);
                $buildingClassification = trim((string) ($technical?->building_classification ?? '')) ?: $classification;
                $declaredBuildingActualUse = trim((string) ($technical?->building_actual_use ?? ''));
                $buildingActualUse = $declaredBuildingActualUse !== ''
                    ? $declaredBuildingActualUse
                    : (in_array($actualUse, ['Residential', 'Commercial', 'Industrial', 'Agricultural', 'Timberland', 'Special'], true)
                        ? $actualUse
                        : 'Residential');
                $yearBuilt = $technical?->year_built ? (int) $technical->year_built : 0;
                $ageYears = $yearBuilt > 0 ? max(0, $effectiveYear - $yearBuilt) : 0;

                $itemsData[] = [
                    'item_type' => 'Building',
                    'classification' => $buildingClassification,
                    'actual_use' => $buildingActualUse,
                    'area_sqm' => $buildingArea,
                    'unit_value' => 0,
                    'adjustment_factor_pct' => 0,
                    'assessment_level_pct' => 0,
                    'details' => [
                        'structural_type' => $structuralType,
                        'number_of_storeys' => $storeys,
                        'year_built' => $yearBuilt,
                        'age_years' => $ageYears,
                        'building_description' => trim((string) ($technical?->building_type ?? '')),
                    ],
                ];
            }

            $declaredPlants = is_array($technical?->plants_trees) ? $technical->plants_trees : [];
            foreach ($declaredPlants as $plant) {
                if (! is_array($plant)) {
                    continue;
                }
                $species = trim((string) ($plant['plantKind'] ?? ''));
                $qty = (int) ($plant['quantity'] ?? 0);
                if ($species === '' || $qty < 1) {
                    continue;
                }
                $bracket = trim((string) ($plant['ageBracket'] ?? '10-20 years')) ?: '10-20 years';
                $bearing = trim((string) ($plant['bearingStatus'] ?? 'Bearing'));
                if (! in_array($bearing, ['Bearing', 'Non-bearing', 'N/A'], true)) {
                    $bearing = 'Bearing';
                }
                $ageYears = $this->midpointAgeForPlantBracket($bracket);
                $plantDetails = [
                    'plant_kind' => $species,
                    'age_years' => $ageYears,
                    'age_bracket' => $bracket,
                    'bearing_status' => $bearing,
                    'quantity_trees' => $qty,
                    'manual_unit_value' => false,
                ];
                if (strcasecmp($species, 'Other') === 0) {
                    $plantDetails['custom_plant_kind'] = trim((string) ($plant['customPlantKind'] ?? ''));
                }

                $itemsData[] = [
                    'item_type' => 'Plants/Trees',
                    'classification' => 'Agricultural',
                    'actual_use' => 'Agricultural',
                    'area_sqm' => $qty,
                    'unit_value' => 0,
                    'adjustment_factor_pct' => 0,
                    'assessment_level_pct' => 0,
                    'details' => $plantDetails,
                ];
            }

            $computed = $this->calculator->computeTotals($itemsData, true, [
                'annual_tax_increase_pct' => 0.0,
                'annual_tax_increase_enabled' => false,
                'effective_year' => $effectiveYear,
                'barangay' => $barangay,
            ]);

            $assessment = Assessment::create([
                'application_id' => $application->id,
                'property_id' => $application->property_id,
                'pin' => $application->property?->pin ?? $detail?->pin ?? '',
                'arp_number' => $application->property?->arp_number ?? $detail?->arp_number ?? '',
                'total_market_value' => $computed['total_market_value'],
                'total_assessed_value' => $computed['total_assessed_value'],
                'taxability_status' => 'Taxable',
                'exemption_reason' => $application->exemption_notes,
                'effective_year' => $effectiveYear,
                'effective_quarter' => 1,
                'annual_tax_increase_pct' => 0.0,
                'annual_tax_increase_enabled' => false,
                'status' => 'Draft',
                'remarks' => 'Auto-initialized from approved property registration',
                'created_by' => $actor->id,
            ]);

            foreach ($computed['items'] as $item) {
                $assessment->items()->create($item);
            }

            $this->recordHistory(
                $assessment,
                null,
                'Draft',
                $actor,
                'Draft assessment automatically pre-populated from approved registration',
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories']);
        } catch (Throwable $e) {
            Log::warning("Skipped auto-initializing Draft Assessment for {$application->intake_ref}: {$e->getMessage()}");

            return null;
        }
    }

    private function normalizeBuildingStructuralType(?string $rawType): string
    {
        $val = strtolower(trim((string) $rawType));
        if ($val === '') {
            return 'Type I - Reinforced Concrete';
        }
        if (str_contains($val, 'semi')) {
            return 'Type II - Semi-Concrete';
        }
        if (str_contains($val, 'wood') || str_contains($val, 'timber')) {
            return 'Type III - Strong Wood';
        }
        if (str_contains($val, 'light') || str_contains($val, 'nipa') || str_contains($val, 'bamboo')) {
            return 'Type IV - Light Materials / Nipa / Bamboo';
        }

        return 'Type I - Reinforced Concrete';
    }

    private function midpointAgeForPlantBracket(string $bracket): float
    {
        $trimmed = trim($bracket);
        if (str_contains($trimmed, '+')) {
            return 100.0;
        }
        if (preg_match('/(\d+)\s*-\s*(\d+)/', $trimmed, $m) === 1) {
            return ((float) $m[1] + (float) $m[2]) / 2.0;
        }

        return 15.0;
    }

    /**
     * Save land-value modifiers supplied by an assessor while an assessment is under review.
     */
    public function updateLandPriceAdjustments(Assessment $assessment, array $items, User $user): Assessment
    {
        if (
            ! in_array($user->role, [UserRole::MunicipalAssessor, UserRole::Administrator], true)
            || $assessment->status !== 'UnderReview'
        ) {
            throw ValidationException::withMessages([
                'status' => 'Land price adjustments can only be saved by an assessor or administrator during review.',
            ]);
        }

        $modifierRanges = [];
        foreach (AppraisalCalculationService::getModifierSchedule() as $modifier) {
            $minimum = (float) $modifier['min'];
            $maximum = (float) $modifier['max'];
            $direction = $minimum >= 0
                ? 'positive'
                : ($maximum <= 0 ? 'negative' : 'either');
            $modifierRanges[$modifier['key']] = [$minimum, $maximum, $direction];
        }

        return DB::transaction(function () use ($assessment, $items, $user, $modifierRanges) {
            $assessment->refresh();
            $assessment->loadMissing(['items', 'application']);
            if ($assessment->status !== 'UnderReview') {
                throw ValidationException::withMessages([
                    'status' => 'This assessment is no longer under review.',
                ]);
            }

            $seenIds = [];
            foreach ($items as $index => $entry) {
                $itemId = (string) Arr::get($entry, 'id', '');
                if (isset($seenIds[$itemId])) {
                    throw ValidationException::withMessages([
                        'items' => 'A land item may only be adjusted once per request.',
                    ]);
                }
                $seenIds[$itemId] = true;

                $assessmentItem = $assessment->items->firstWhere('id', $itemId);
                if (!$assessmentItem || $assessmentItem->item_type !== 'Land') {
                    throw ValidationException::withMessages([
                        "items.{$index}.id" => 'The selected item is not a land parcel in this assessment.',
                    ]);
                }

                $modifiers = Arr::get($entry, 'price_modifiers', []);
                $unknownKeys = array_diff(array_keys($modifiers), array_keys($modifierRanges));
                if ($unknownKeys) {
                    throw ValidationException::withMessages([
                        "items.{$index}.price_modifiers" => 'One or more price modifiers are not supported.',
                    ]);
                }

                $normalizedModifiers = [];
                foreach ($modifierRanges as $key => [$minimum, $maximum, $direction]) {
                    $value = (float) Arr::get($modifiers, $key, 0);
                    $validDirection = $direction === 'positive'
                        ? $value >= 0
                        : ($direction === 'negative' ? $value <= 0 : true);
                    $validMagnitude = $value == 0.0 || ($value >= $minimum && $value <= $maximum);
                    if (!$validDirection || !$validMagnitude) {
                        throw ValidationException::withMessages([
                            "items.{$index}.price_modifiers.{$key}" => 'The modifier is outside its permitted range.',
                        ]);
                    }
                    $normalizedModifiers[$key] = $value;
                }

                if (array_sum($normalizedModifiers) < -100) {
                    throw ValidationException::withMessages([
                        "items.{$index}.price_modifiers" => 'Combined discounts cannot reduce the market value below zero.',
                    ]);
                }

                $details = $assessmentItem->details ?? [];
                $details['price_modifiers'] = $normalizedModifiers;
                $assessmentItem->details = $details;
                $assessmentItem->adjustment_factor_pct = array_sum($normalizedModifiers);
                $assessmentItem->save();
            }

            $itemsData = $assessment->items()->get()->map(function (AssessmentItem $item) {
                return [
                    'id' => $item->id,
                    'item_type' => $item->item_type,
                    'classification' => $item->classification,
                    'actual_use' => $item->actual_use,
                    'area_sqm' => (float) $item->area_sqm,
                    'unit_value' => (float) $item->unit_value,
                    'adjustment_factor_pct' => (float) $item->adjustment_factor_pct,
                    'assessment_level_pct' => (float) $item->assessment_level_pct,
                    'details' => $item->details ?? [],
                ];
            })->all();

            $computed = $this->calculator->computeTotals(
                $itemsData,
                $assessment->taxability_status === 'Taxable',
                ['barangay' => $assessment->application->barangay ?? ''],
            );

            foreach ($computed['items'] as $index => $computedItem) {
                $assessment->items()->whereKey($itemsData[$index]['id'])->update($computedItem);
            }

            $assessment->update([
                'total_market_value' => $computed['total_market_value'],
                'total_assessed_value' => $computed['total_assessed_value'],
            ]);

            $this->recordHistory(
                $assessment,
                'UnderReview',
                'UnderReview',
                $user,
                'Land price adjustments updated by ' . $user->role->value
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Save building pricing entered by an assessor during review.
     */
    public function updateBuildingPricing(Assessment $assessment, array $items, User $user): Assessment
    {
        if (
            ! in_array($user->role, [UserRole::MunicipalAssessor, UserRole::Administrator], true)
            || $assessment->status !== 'UnderReview'
        ) {
            throw ValidationException::withMessages([
                'status' => 'Building pricing can only be saved by an assessor or administrator during review.',
            ]);
        }

        return DB::transaction(function () use ($assessment, $items, $user) {
            $assessment->refresh();
            $assessment->loadMissing(['items', 'application']);
            if ($assessment->status !== 'UnderReview') {
                throw ValidationException::withMessages([
                    'status' => 'This assessment is no longer under review.',
                ]);
            }

            $seenIds = [];
            foreach ($items as $index => $entry) {
                $itemId = (string) Arr::get($entry, 'id', '');
                if (isset($seenIds[$itemId])) {
                    throw ValidationException::withMessages([
                        'items' => 'A building item may only be adjusted once per request.',
                    ]);
                }
                $seenIds[$itemId] = true;

                $assessmentItem = $assessment->items->firstWhere('id', $itemId);
                if (!$assessmentItem || $assessmentItem->item_type !== 'Building') {
                    throw ValidationException::withMessages([
                        "items.{$index}.id" => 'The selected item is not a building in this assessment.',
                    ]);
                }

                $details = $assessmentItem->details ?? [];
                $details['manual_unit_value'] = true;
                $details['manual_depreciation'] = true;
                $details['depreciation_pct'] = (float) Arr::get($entry, 'depreciation_pct');
                if (array_key_exists('floor_valuations', $entry)) {
                    if ($entry['floor_valuations'] === []) {
                        unset($details['floor_valuations']);
                    } else {
                        $details['floor_valuations'] = $entry['floor_valuations'];
                        if (array_key_exists('area_sqm', $entry)) {
                            $assessmentItem->area_sqm = (float) $entry['area_sqm'];
                        }
                    }
                }
                $assessmentItem->unit_value = (float) Arr::get($entry, 'unit_value');
                $assessmentItem->details = $details;
                $assessmentItem->save();
            }

            $itemsData = $assessment->items()->get()->map(fn (AssessmentItem $item) => [
                'id' => $item->id,
                'item_type' => $item->item_type,
                'classification' => $item->classification,
                'actual_use' => $item->actual_use,
                'area_sqm' => (float) $item->area_sqm,
                'unit_value' => (float) $item->unit_value,
                'adjustment_factor_pct' => (float) $item->adjustment_factor_pct,
                'assessment_level_pct' => (float) $item->assessment_level_pct,
                'details' => $item->details ?? [],
            ])->all();

            $computed = $this->calculator->computeTotals(
                $itemsData,
                $assessment->taxability_status === 'Taxable',
                ['barangay' => $assessment->application->barangay ?? ''],
            );

            foreach ($computed['items'] as $index => $computedItem) {
                $assessment->items()->whereKey($itemsData[$index]['id'])->update($computedItem);
            }

            $assessment->update([
                'total_market_value' => $computed['total_market_value'],
                'total_assessed_value' => $computed['total_assessed_value'],
            ]);

            $this->recordHistory(
                $assessment,
                'UnderReview',
                'UnderReview',
                $user,
                'Building pricing updated by ' . $user->role->value
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Submit assessment for Municipal Assessor review.
     */
    public function submitForReview(Assessment $assessment, User $user): Assessment
    {
        if (!in_array($assessment->status, ['Draft', 'Returned'])) {
            throw ValidationException::withMessages(['status' => 'Only draft or returned assessments can be submitted.']);
        }

        foreach ($assessment->items as $item) {
            $details = $item->details ?? [];
            if ($item->item_type === 'Building') {
                $structuralType = (string) Arr::get($details, 'structural_type', '');
                $allowedTypes = array_column(AppraisalCalculationService::getBuildingSchedule(), 'structural_type');
                $yearBuilt = filter_var(Arr::get($details, 'year_built'), FILTER_VALIDATE_INT);
                $storeys = filter_var(Arr::get($details, 'number_of_storeys'), FILTER_VALIDATE_INT);
                $depreciationPct = (float) Arr::get($details, 'depreciation_pct', 0);

                if (
                    !in_array($structuralType, $allowedTypes, true)
                    || (float) $item->area_sqm <= 0
                    || $storeys === false
                    || $storeys < 1
                    || $yearBuilt === false
                    || $yearBuilt < 1800
                    || $yearBuilt > now()->year
                    || (float) $item->unit_value <= 0
                    || $depreciationPct < 0
                    || $depreciationPct > 80
                ) {
                    throw ValidationException::withMessages([
                        'items' => 'Each building needs a structural type, positive floor area and unit value, at least one storey, a valid year built, and depreciation between 0% and 80%.',
                    ]);
                }
            }

            if (
                in_array($item->item_type, ['Plants/Trees', 'Plants & Trees'], true)
                && strcasecmp((string) Arr::get($details, 'plant_kind', ''), 'Other') === 0
                && (trim((string) Arr::get($details, 'custom_plant_kind', '')) === '' || (float) $item->unit_value <= 0)
            ) {
                throw ValidationException::withMessages([
                    'items' => 'A custom plant/tree needs an administrator-entered name and unit value before submission.',
                ]);
            }
        }

        return DB::transaction(function () use ($assessment, $user) {
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'UnderReview',
                'submitted_at' => now(),
            ]);

            $this->recordHistory($assessment, $prevStatus, 'UnderReview', $user, 'Assessment submitted for Municipal Assessor review');

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories']);
        });
    }

    /**
     * Approve assessment decision (Municipal Assessor).
     */
    public function approve(Assessment $assessment, User $assessor, string $remarks = ''): Assessment
    {
        if ($assessment->status !== 'UnderReview') {
            throw ValidationException::withMessages(['status' => 'Only assessments under review can be approved.']);
        }

        return DB::transaction(function () use ($assessment, $assessor, $remarks) {
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'Approved',
                'reviewed_by' => $assessor->id,
                'reviewed_at' => now(),
                'remarks' => $remarks ?: 'Assessment approved by Municipal Assessor',
            ]);

            $this->recordHistory($assessment, $prevStatus, 'Approved', $assessor, $remarks ?: 'Approved by Municipal Assessor - awaiting authorization');

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories']);
        });
    }

    /**
     * Return assessment back to Clerk for corrections (Municipal Assessor).
     */
    public function returnToClerk(Assessment $assessment, User $assessor, string $reason): Assessment
    {
        if ($assessment->status !== 'UnderReview') {
            throw ValidationException::withMessages(['status' => 'Only assessments under review can be returned.']);
        }

        return DB::transaction(function () use ($assessment, $assessor, $reason) {
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'Returned',
                'reviewed_by' => $assessor->id,
                'reviewed_at' => now(),
                'remarks' => $reason,
            ]);

            $this->recordHistory($assessment, $prevStatus, 'Returned', $assessor, "Returned to Clerk: {$reason}");

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories']);
        });
    }

    /**
     * Reject assessment (Municipal Assessor).
     */
    public function reject(Assessment $assessment, User $assessor, string $reason): Assessment
    {
        if ($assessment->status !== 'UnderReview') {
            throw ValidationException::withMessages(['status' => 'Only assessments under review can be rejected.']);
        }

        return DB::transaction(function () use ($assessment, $assessor, $reason) {
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'Rejected',
                'reviewed_by' => $assessor->id,
                'reviewed_at' => now(),
                'remarks' => $reason,
            ]);

            $this->recordHistory($assessment, $prevStatus, 'Rejected', $assessor, "Rejected: {$reason}");

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories']);
        });
    }

    /**
     * Authorize final assessment and issue official Tax Declaration (Municipal Assessor).
     */
    public function authorize(Assessment $assessment, User $assessor): TaxDeclaration
    {
        if ($assessment->status !== 'Approved') {
            throw ValidationException::withMessages(['status' => 'Assessment must be approved before authorizing final Tax Declaration.']);
        }

        return DB::transaction(function () use ($assessment, $assessor) {
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'Authorized',
                'authorized_by' => $assessor->id,
                'authorized_at' => now(),
            ]);

            $year = date('Y');
            $last = TaxDeclaration::query()
                ->where('td_number', 'like', "TD-{$year}-%")
                ->lockForUpdate()
                ->orderByDesc('td_number')
                ->value('td_number');
            $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
            $tdNumber = sprintf('TD-%s-%04d', $year, $seq);
            $app = $assessment->application;

            /** @var TaxDeclaration $td */
            $td = TaxDeclaration::updateOrCreate(
                ['assessment_id' => $assessment->id],
                [
                    'td_number' => $tdNumber,
                    'previous_td_number' => $app->propertyDetail?->arp_number ?? null,
                    'owner_name' => $app->taxpayer_name,
                    'barangay' => $app->barangay,
                    'total_market_value' => $assessment->total_market_value,
                    'total_assessed_value' => $assessment->total_assessed_value,
                    'effectivity_date' => now()->toDateString(),
                    'status' => 'Active',
                ]
            );

            // Preserve Property Management approval remarks (never overwrite application.remarks on TD authorization)
            $app->update([
                'status' => ApplicationStatus::Active,
                'last_assessor_action' => 'Activated',
            ]);

            if ($app->property) {
                $app->property->update([
                    'taxability_status' => $assessment->taxability_status ?: 'Taxable',
                ]);
            }

            $this->recordHistory($assessment, $prevStatus, 'Authorized', $assessor, "Authorized Tax Declaration {$tdNumber}");

            // Automatically generate annual Tax Bill and initial Statement of Account after appraisal authorization
            if ($assessment->taxability_status !== 'Exempt' && (float) $td->total_assessed_value > 0) {
                try {
                    $this->billingService->generateBillsForTaxDeclaration($td, $assessor);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Failed to auto-generate tax bill for {$tdNumber}: {$e->getMessage()}");
                }

                try {
                    $this->billingService->generateStatementOfAccount($td, $assessor, [
                        'remarks' => 'Auto-generated upon assessment approval',
                    ]);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Failed to auto-generate SOA for {$tdNumber}: {$e->getMessage()}");
                }
            }

            return $td;
        });
    }

    /**
     * Preview the effect of a reassessment (price increase or decrease).
     */
    public function previewReassessment(Assessment $assessment, array $payload): array
    {
        $adjustmentPct = (float) Arr::get($payload, 'adjustment_pct', 0.0);
        $type = Arr::get($payload, 'reassessment_type', $adjustmentPct >= 0 ? 'Increase' : 'Decrease');
        $prevMv = (float) $assessment->total_market_value;
        $prevAv = (float) $assessment->total_assessed_value;

        $factor = 1 + ($adjustmentPct / 100.0);
        $newMv = round($prevMv * $factor, 2);
        $newAv = round($prevAv * $factor, 2);

        $diffMv = round($newMv - $prevMv, 2);
        $diffAv = round($newAv - $prevAv, 2);

        $prevTax = round($prevAv * 0.02, 2);
        $newTax = round($newAv * 0.02, 2);
        $diffTax = round($newTax - $prevTax, 2);

        return [
            'reassessment_type' => $type,
            'adjustment_pct' => $adjustmentPct,
            'previous_market_value' => $prevMv,
            'new_market_value' => $newMv,
            'difference_market_value' => $diffMv,
            'previous_assessed_value' => $prevAv,
            'new_assessed_value' => $newAv,
            'difference_assessed_value' => $diffAv,
            'previous_annual_tax' => $prevTax,
            'new_annual_tax' => $newTax,
            'difference_annual_tax' => $diffTax,
            'effective_year' => (int) Arr::get($payload, 'effective_year', date('Y')),
            'effective_quarter' => (int) Arr::get($payload, 'effective_quarter', 1),
        ];
    }

    /**
     * Create a Reassessment request (Clerk or Assessor).
     */
    public function createReassessment(Assessment $assessment, array $payload, User $user): Reassessment
    {
        $preview = $this->previewReassessment($assessment, $payload);
        $currentYear = (int) now()->year;
        $currentQuarter = (int) ceil(now()->month / 3);
        if ($preview['effective_year'] < $currentYear
            || $preview['effective_year'] > 2099
            || $preview['effective_quarter'] < 1
            || $preview['effective_quarter'] > 4
            || ($preview['effective_year'] === $currentYear && $preview['effective_quarter'] < $currentQuarter)) {
            throw ValidationException::withMessages([
                'effective_year' => 'Declaration changes must be effective in the current or a future tax period.',
            ]);
        }

        return DB::transaction(function () use ($assessment, $payload, $preview, $user) {
            $reassessment = Reassessment::create([
                'assessment_id' => $assessment->id,
                'application_id' => $assessment->application_id,
                'reassessment_type' => Arr::get($payload, 'reassessment_type', $preview['reassessment_type']),
                'adjustment_mode' => Arr::get($payload, 'adjustment_mode', 'percentage'),
                'adjustment_pct' => $preview['adjustment_pct'],
                'previous_market_value' => $preview['previous_market_value'],
                'new_market_value' => $preview['new_market_value'],
                'previous_assessed_value' => $preview['previous_assessed_value'],
                'new_assessed_value' => $preview['new_assessed_value'],
                'effective_year' => $preview['effective_year'],
                'effective_quarter' => $preview['effective_quarter'],
                'reason' => Arr::get($payload, 'reason', 'Schedule of Market Value price adjustment'),
                'remarks' => Arr::get($payload, 'remarks'),
                'status' => 'Pending',
                'created_by' => $user->id,
            ]);

            if ($assessment->taxDeclaration) {
                DeclarationChange::query()->create([
                    'tax_declaration_id' => $assessment->taxDeclaration->id,
                    'reassessment_id' => $reassessment->id,
                    'effective_year' => $reassessment->effective_year,
                    'effective_quarter' => $reassessment->effective_quarter,
                    'change_type' => $reassessment->reassessment_type,
                    'status' => 'Pending',
                    'reason' => $reassessment->reason,
                    'previous_market_value' => $reassessment->previous_market_value,
                    'new_market_value' => $reassessment->new_market_value,
                    'previous_assessed_value' => $reassessment->previous_assessed_value,
                    'new_assessed_value' => $reassessment->new_assessed_value,
                    'requested_by' => $user->id,
                ]);
            }

            $this->recordHistory(
                $assessment,
                $assessment->status,
                $assessment->status,
                $user,
                "Reassessment requested: {$reassessment->reassessment_type} of {$reassessment->adjustment_pct}% ({$reassessment->reason})"
            );
            $this->notifications->notifyRole(
                UserRole::MunicipalAssessor,
                'Declaration change awaiting review',
                "A {$reassessment->reassessment_type} declaration change for TD {$assessment->taxDeclaration?->td_number} is awaiting review for tax year {$reassessment->effective_year}.",
                'declaration_change_pending',
                '/assessor/assessments'
            );

            return $reassessment->fresh(['creator', 'approver', 'assessment']);
        });
    }

    /**
     * Approve and apply a Reassessment (Municipal Assessor).
     */
    public function approveReassessment(Reassessment $reassessment, User $assessor, ?string $remarks = null): Reassessment
    {
        if ($reassessment->status !== 'Pending') {
            throw ValidationException::withMessages([
                'status' => 'Only pending reassessments can be approved.',
            ]);
        }

        return DB::transaction(function () use ($reassessment, $assessor, $remarks) {
            $assessment = $reassessment->assessment;
            $factor = 1 + ($reassessment->adjustment_pct / 100.0);

            // Scale assessment items proportionally
            foreach ($assessment->items as $item) {
                $item->unit_value = round((float) $item->unit_value * $factor, 2);
                $item->base_market_value = round((float) $item->base_market_value * $factor, 2);
                $item->market_value = round((float) $item->market_value * $factor, 2);
                $item->assessed_value = round((float) $item->assessed_value * $factor, 2);
                $item->save();
            }

            // Update assessment overall values
            $assessment->total_market_value = $reassessment->new_market_value;
            $assessment->total_assessed_value = $reassessment->new_assessed_value;
            $assessment->save();

            // If Tax Declaration exists, update its values
            if ($assessment->taxDeclaration) {
                $assessment->taxDeclaration->update([
                    'total_market_value' => $reassessment->new_market_value,
                    'total_assessed_value' => $reassessment->new_assessed_value,
                ]);
            }

            $reassessment->update([
                'status' => 'Approved',
                'approved_by' => $assessor->id,
                'approved_at' => now(),
                'remarks' => $remarks ?: $reassessment->remarks,
            ]);
            $effectivePeriodHasStarted = (int) $reassessment->effective_year < now()->year
                || ((int) $reassessment->effective_year === now()->year
                    && (int) $reassessment->effective_quarter <= (int) ceil(now()->month / 3));
            $changeStatus = $effectivePeriodHasStarted ? 'Applied' : 'Scheduled';
            DeclarationChange::query()
                ->where('reassessment_id', $reassessment->id)
                ->update([
                    'status' => $changeStatus,
                    'reviewed_by' => $assessor->id,
                    'reviewed_at' => now(),
                    'applied_at' => $changeStatus === 'Applied' ? now() : null,
                    'review_remarks' => $remarks,
                ]);

            $this->recordHistory(
                $assessment,
                $assessment->status,
                $assessment->status,
                $assessor,
                "Reassessment approved & applied: {$reassessment->reassessment_type} of {$reassessment->adjustment_pct}%. MV updated to ₱" . number_format((float)$reassessment->new_market_value, 2)
            );
            $this->notifications->notifyTaxpayer(
                $assessment->application?->taxpayer_id,
                'Property declaration change approved',
                "Your declaration change for TD {$assessment->taxDeclaration?->td_number} has been approved for tax year {$reassessment->effective_year}.",
                'declaration_change_approved',
                '/taxpayer/portal'
            );

            return $reassessment->fresh(['creator', 'approver', 'assessment']);
        });
    }

    /**
     * Reject a Reassessment request (Municipal Assessor).
     */
    public function rejectReassessment(Reassessment $reassessment, User $assessor, string $reason): Reassessment
    {
        if ($reassessment->status !== 'Pending') {
            throw ValidationException::withMessages([
                'status' => 'Only pending reassessments can be rejected.',
            ]);
        }

        return DB::transaction(function () use ($reassessment, $assessor, $reason) {
            $reassessment->update([
                'status' => 'Rejected',
                'approved_by' => $assessor->id,
                'approved_at' => now(),
                'remarks' => $reason,
            ]);
            DeclarationChange::query()
                ->where('reassessment_id', $reassessment->id)
                ->update([
                    'status' => 'Rejected',
                    'reviewed_by' => $assessor->id,
                    'reviewed_at' => now(),
                    'review_remarks' => $reason,
                ]);
            $this->notifications->notifyTaxpayer(
                $reassessment->application?->taxpayer_id,
                'Property declaration change rejected',
                "Your declaration change request for tax year {$reassessment->effective_year} was rejected. Reason: {$reason}",
                'declaration_change_rejected',
                '/taxpayer/portal'
            );

            $this->recordHistory(
                $reassessment->assessment,
                $reassessment->assessment->status,
                $reassessment->assessment->status,
                $assessor,
                "Reassessment rejected: {$reason}"
            );

            return $reassessment->fresh(['creator', 'approver', 'assessment']);
        });
    }

    private function recordHistory(Assessment $assessment, ?string $from, string $to, User $actor, string $remarks = ''): void
    {
        AssessmentStatusHistory::create([
            'assessment_id' => $assessment->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor->id,
            'remarks' => $remarks,
            'created_at' => now(),
        ]);
    }
}
