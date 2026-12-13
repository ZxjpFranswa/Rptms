<?php

namespace App\Services;

use App\Constants\DocumentTypes;
use App\Enums\ApplicationStatus;
use App\Enums\ExemptionClaimStatus;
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
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
        private readonly DocumentStorageService $documents,
    ) {}

    /**
     * Save or update draft assessment details (Assessment Clerk).
     * Allowed while the application is in intake/returned (unified Option B pipeline)
     * as well as on legacy Active properties awaiting assessment.
     */
    public function saveDraft(Application $application, array $payload, User $user): Assessment
    {
        if ($application->isUnsubmittedTaxpayerDraft()) {
            throw ValidationException::withMessages([
                'application' => 'Unsubmitted Taxpayer Portal drafts cannot be assessed until formally submitted by the taxpayer.',
            ]);
        }

        if (
            ! in_array($application->status, [
                ApplicationStatus::Draft,
                ApplicationStatus::PendingIntake,
                ApplicationStatus::Returned,
                ApplicationStatus::Active,
            ], true)
            || ($application->status === ApplicationStatus::Returned && $application->return_target === 'taxpayer')
        ) {
            throw ValidationException::withMessages([
                'application' => 'Assessments can only be drafted while an application is Draft, For Clerk Encoding, Returned to Clerk, or Active.',
            ]);
        }

        $existing = $application->assessment;
        if ($existing && ! in_array($existing->status, ['Draft', 'Returned'], true)) {
            throw ValidationException::withMessages([
                'status' => 'This assessment is locked and can no longer be edited.',
            ]);
        }

        return DB::transaction(function () use ($application, $payload, $user, $existing) {
            $application->loadMissing(['property', 'propertyDetail', 'location', 'technicalData']);

            // Per BLGF / RA 7160, registered properties default to Taxable until formally determined Exempt by the Municipal Assessor.
            $isTaxable = (bool) Arr::get($payload, 'is_taxable', true);
            $itemsData = Arr::get($payload, 'items', []);

            $existingItemsById = $existing
                ? $existing->items()->get()->keyBy('id')
                : collect();

            foreach ($itemsData as &$itemData) {
                if (! in_array(Arr::get($itemData, 'item_type'), ['Plants/Trees', 'Plants & Trees'], true)) {
                    continue;
                }

                $details = Arr::get($itemData, 'details', []);
                $plantKind = trim((string) Arr::get($details, 'plant_kind', 'Coconut'));
                if (strcasecmp($plantKind, 'Other') === 0) {
                    // Custom species are priced exclusively by the Municipal Assessor during review.
                    // Preserve an already-Assessor-priced custom plant on re-save after Return, but never trust client manual flags.
                    $existingItemId = Arr::get($itemData, 'id');
                    $savedItem = $existingItemId ? $existingItemsById->get($existingItemId) : null;
                    $savedDetails = $savedItem?->details ?? [];
                    if (
                        $savedItem
                        && strcasecmp((string) Arr::get($savedDetails, 'plant_kind', ''), 'Other') === 0
                        && (bool) Arr::get($savedDetails, 'manual_unit_value', false)
                        && (float) $savedItem->unit_value > 0
                    ) {
                        $itemData['unit_value'] = (float) $savedItem->unit_value;
                        $details['manual_unit_value'] = true;
                    } else {
                        $itemData['unit_value'] = 0;
                        $details['manual_unit_value'] = false;
                    }
                } else {
                    $details['manual_unit_value'] = false;
                }

                $itemData['details'] = $details;
            }
            unset($itemData);

            $annualIncreasePct = (float) Arr::get($payload, 'annual_tax_increase_pct', 0.0);
            $annualIncreaseEnabled = (bool) Arr::get($payload, 'annual_tax_increase_enabled', false);
            $effectiveYear = (int) Arr::get($payload, 'effective_year', date('Y'));
            $effectiveQuarter = (int) Arr::get($payload, 'effective_quarter', 1);
            $barangay = trim((string) ($application->location?->barangay ?: $application->barangay));

            if ($effectiveYear < 2000 || $effectiveYear > 2099) {
                throw ValidationException::withMessages([
                    'effective_year' => 'Effective year must be between 2000 and 2099.',
                ]);
            }

            $computed = $this->calculator->computeTotals($itemsData, $isTaxable, [
                'annual_tax_increase_pct' => $annualIncreasePct,
                'annual_tax_increase_enabled' => $annualIncreaseEnabled,
                'effective_year' => $effectiveYear,
                'barangay' => $barangay,
            ]);

            // During clerk intake/appraisal, PIN & ARP are authored in Appraisal and mirrored back to Property Details.
            // Once an official Property Master Record exists with a confirmed PIN, lock PIN to the Master Record.
            $hasLockedMasterPin = $application->property && trim((string) $application->property->pin) !== '';
            $isIntakeEditable = in_array($application->status, [
                ApplicationStatus::Draft,
                ApplicationStatus::PendingIntake,
                ApplicationStatus::Returned,
            ], true) && ! $hasLockedMasterPin;

            if ($isIntakeEditable) {
                $lockedPin = array_key_exists('pin', $payload)
                    ? trim((string) ($payload['pin'] ?? ''))
                    : trim((string) ($application->propertyDetail?->pin ?? ''));
                $resolvedArp = array_key_exists('arp_number', $payload)
                    ? trim((string) ($payload['arp_number'] ?? ''))
                    : trim((string) ($application->propertyDetail?->arp_number ?? ''));
            } else {
                $lockedPin = trim((string) ($application->property?->pin ?: ($application->propertyDetail?->pin ?: Arr::get($payload, 'pin', ''))));
                $resolvedArp = array_key_exists('arp_number', $payload)
                    ? trim((string) ($payload['arp_number'] ?? ''))
                    : trim((string) ($application->property?->arp_number ?: ($application->propertyDetail?->arp_number ?: '')));
            }

            $prevStatus = $existing?->status;

            /** @var Assessment $assessment */
            $assessment = Assessment::updateOrCreate(
                ['application_id' => $application->id],
                [
                    'property_id' => $application->property_id,
                    'pin' => $lockedPin,
                    'arp_number' => $resolvedArp,
                    'total_market_value' => $computed['total_market_value'],
                    'total_assessed_value' => $computed['total_assessed_value'],
                    'taxability_status' => $isTaxable ? 'Taxable' : 'Exempt',
                    'exemption_reason' => $isTaxable ? null : Arr::get($payload, 'exemption_reason', $application->exemption_notes),
                    'effective_year' => $effectiveYear,
                    'effective_quarter' => $effectiveQuarter,
                    'annual_tax_increase_pct' => $annualIncreasePct,
                    'annual_tax_increase_enabled' => $annualIncreaseEnabled,
                    'status' => 'Draft',
                    'remarks' => Arr::get($payload, 'remarks', $existing?->remarks ?? ''),
                    'created_by' => $existing?->created_by ?? $user->id,
                ]
            );

            // Replace items
            $assessment->items()->delete();
            foreach ($computed['items'] as $item) {
                $assessment->items()->create($item);
            }

            if (in_array($application->status, [
                ApplicationStatus::Draft,
                ApplicationStatus::PendingIntake,
                ApplicationStatus::Returned,
            ], true)) {
                $this->syncApplicationFromAssessmentItems(
                    $application,
                    $computed['items'],
                    $lockedPin,
                    $resolvedArp,
                );
            }

            $roleLabel = $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role;
            $this->recordHistory(
                $assessment,
                $prevStatus,
                'Draft',
                $user,
                $existing
                    ? "Assessment draft updated by {$roleLabel}"
                    : "Assessment draft created by {$roleLabel}",
            );

            $this->audit->log(
                $user,
                $existing ? 'Updated Assessment Draft' : 'Created Assessment Draft',
                $application->intake_ref,
                "MV ₱".number_format((float) $computed['total_market_value'], 2).' / AV ₱'.number_format((float) $computed['total_assessed_value'], 2),
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $application->intake_ref,
                newValues: [
                    'pin' => $lockedPin,
                    'total_market_value' => $computed['total_market_value'],
                    'total_assessed_value' => $computed['total_assessed_value'],
                    'taxability_status' => $assessment->taxability_status,
                    'items_count' => count($computed['items']),
                ],
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Pre-populate or re-sync a Draft Assessment (Land + ALL declared Buildings + ALL declared Plants/Trees)
     * from an application's encoded Property Management details.
     */
    public function initializeOrSyncDraftFromRegistration(
        Application $application,
        User $actor,
        bool $forceSync = false,
    ): ?Assessment {
        if ($application->isUnsubmittedTaxpayerDraft()) {
            return null;
        }

        if (
            ! in_array($application->status, [
                ApplicationStatus::Draft,
                ApplicationStatus::PendingIntake,
                ApplicationStatus::Returned,
                ApplicationStatus::Active,
            ], true)
            || ($application->status === ApplicationStatus::Returned && $application->return_target === 'taxpayer')
        ) {
            return null;
        }

        $existing = $application->assessment()->with(['items', 'taxDeclaration', 'statusHistories.actor'])->first();
        if ($existing && ! $forceSync) {
            return $existing;
        }
        if ($existing && ! in_array($existing->status, ['Draft', 'Returned'], true)) {
            return $existing;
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
            $effectiveYear = (int) ($existing?->effective_year ?? now()->year);
            $effectiveQuarter = (int) ($existing?->effective_quarter ?? 1);

            if ($existing && $forceSync && $existing->items->isNotEmpty()) {
                // Re-syncing from registration updates Land parcel specs (classification, area, unit, PIN/ARP)
                // while preserving Building and Plants/Trees items edited directly in Appraisal.
                $itemsData = [];
                $syncedPrimaryLand = false;
                foreach ($existing->items as $existingItem) {
                    $entry = [
                        'item_type' => $existingItem->item_type,
                        'classification' => $existingItem->classification,
                        'actual_use' => $existingItem->actual_use,
                        'area_sqm' => (float) $existingItem->area_sqm,
                        'unit_value' => (float) $existingItem->unit_value,
                        'adjustment_factor_pct' => (float) $existingItem->adjustment_factor_pct,
                        'assessment_level_pct' => (float) $existingItem->assessment_level_pct,
                        'details' => is_array($existingItem->details) ? $existingItem->details : [],
                    ];
                    if (! $syncedPrimaryLand && $existingItem->item_type === 'Land') {
                        $classChanged = strcasecmp((string) $existingItem->classification, $classification) !== 0;
                        $entry['classification'] = $classification;
                        $entry['area_sqm'] = max(0.0, $areaSqm);
                        $entry['details']['area_unit'] = $areaUnit;
                        $entry['details']['declared_area'] = $rawArea;
                        if ($classChanged) {
                            $entry['unit_value'] = 0;
                            if (trim((string) ($detail?->actual_use ?? '')) !== '') {
                                $entry['actual_use'] = $actualUse;
                            }
                        } elseif (trim((string) $existingItem->actual_use) === '') {
                            $entry['actual_use'] = $actualUse;
                        }
                        $syncedPrimaryLand = true;
                    }
                    $itemsData[] = $entry;
                }
                if (! $syncedPrimaryLand) {
                    array_unshift($itemsData, [
                        'item_type' => 'Land',
                        'classification' => $classification,
                        'actual_use' => $actualUse,
                        'area_sqm' => max(0.0, $areaSqm),
                        'unit_value' => 0,
                        'adjustment_factor_pct' => 0,
                        'assessment_level_pct' => 0,
                        'details' => [
                            'area_unit' => $areaUnit,
                            'declared_area' => $rawArea,
                        ],
                    ]);
                }
            } else {
                $itemsData = [
                    [
                        'item_type' => 'Land',
                        'classification' => $classification,
                        'actual_use' => $actualUse,
                        'area_sqm' => max(0.0, $areaSqm),
                        'unit_value' => 0,
                        'adjustment_factor_pct' => 0,
                        'assessment_level_pct' => 0,
                        'details' => [
                            'area_unit' => $areaUnit,
                            'declared_area' => $rawArea,
                        ],
                    ],
                ];

                $propertyKind = trim((string) ($detail?->property_kind ?? 'Land'));
                if (strcasecmp($propertyKind, 'Land with Improvements') === 0) {
                    $resolvedBuildings = $technical?->resolvedBuildings() ?? [];
                    $targetBuildingCount = max(1, (int) ($technical?->declared_building_count ?? 1));
                    while (count($resolvedBuildings) < $targetBuildingCount) {
                        $resolvedBuildings[] = [
                            'classification' => $classification,
                            'actualUse' => $actualUse,
                            'structuralType' => null,
                            'floors' => 1,
                            'buildingArea' => 0,
                            'yearBuilt' => 0,
                        ];
                    }

                    foreach ($resolvedBuildings as $bldg) {
                        $buildingArea = max(0.0, (float) ($bldg['buildingArea'] ?? 0));
                        $storeys = max(1, (int) ($bldg['floors'] ?? 1));
                        $structuralType = $this->normalizeBuildingStructuralType($bldg['structuralType'] ?? null);
                        $buildingClassification = trim((string) ($bldg['classification'] ?? '')) ?: $classification;
                        $declaredBuildingActualUse = trim((string) ($bldg['actualUse'] ?? ''));
                        $buildingActualUse = $declaredBuildingActualUse !== ''
                            ? $declaredBuildingActualUse
                            : (in_array($actualUse, ['Residential', 'Commercial', 'Industrial', 'Agricultural', 'Timberland', 'Special'], true)
                                ? $actualUse
                                : 'Residential');
                        $yearBuilt = ! empty($bldg['yearBuilt']) ? (int) $bldg['yearBuilt'] : 0;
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
                                'building_description' => trim((string) ($bldg['structuralType'] ?? '')),
                            ],
                        ];
                    }
                }

                $declaredPlants = is_array($technical?->plants_trees) ? $technical->plants_trees : [];
                $targetPlantsCount = max(0, (int) ($technical?->declared_plants_trees_count ?? 0));
                while (count($declaredPlants) < $targetPlantsCount) {
                    $declaredPlants[] = [
                        'plantKind' => 'Coconut',
                        'customPlantKind' => null,
                        'ageBracket' => '10-20 years',
                        'bearingStatus' => 'Bearing',
                        'quantity' => 1,
                    ];
                }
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
            }

            $isTaxable = $existing ? ($existing->taxability_status === 'Taxable') : true;

            if ($effectiveYear < 2000 || $effectiveYear > 2099) {
                throw ValidationException::withMessages([
                    'effective_year' => 'Effective year must be between 2000 and 2099.',
                ]);
            }

            $computed = $this->calculator->computeTotals($itemsData, $isTaxable, [
                'annual_tax_increase_pct' => 0.0,
                'annual_tax_increase_enabled' => false,
                'effective_year' => $effectiveYear,
                'barangay' => $barangay,
            ]);

            return DB::transaction(function () use ($application, $detail, $actor, $existing, $computed, $isTaxable, $effectiveYear, $effectiveQuarter, $forceSync) {
                $prevStatus = $existing?->status;
                $assessment = Assessment::updateOrCreate(
                    ['application_id' => $application->id],
                    [
                        'property_id' => $application->property_id,
                        'pin' => $application->property?->pin ?? $detail?->pin ?? '',
                        'arp_number' => $application->property?->arp_number ?? $detail?->arp_number ?? '',
                        'total_market_value' => $computed['total_market_value'],
                        'total_assessed_value' => $computed['total_assessed_value'],
                        'taxability_status' => $isTaxable ? 'Taxable' : 'Exempt',
                        'exemption_reason' => $existing?->exemption_reason ?? $application->exemption_notes,
                        'effective_year' => $effectiveYear,
                        'effective_quarter' => $effectiveQuarter,
                        'annual_tax_increase_pct' => 0.0,
                        'annual_tax_increase_enabled' => false,
                        'status' => 'Draft',
                        'remarks' => $existing?->remarks ?: 'Pre-populated from property registration details',
                        'created_by' => $existing?->created_by ?? $actor->id,
                    ],
                );

                $assessment->items()->delete();
                foreach ($computed['items'] as $item) {
                    $assessment->items()->create($item);
                }

                $this->recordHistory(
                    $assessment,
                    $prevStatus,
                    'Draft',
                    $actor,
                    $forceSync && $existing
                        ? 'Draft assessment synchronized with updated property registration details'
                        : 'Draft assessment pre-populated from property registration details',
                );

                return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
            });
        } catch (Throwable $e) {
            Log::warning("Skipped initializing Draft Assessment for {$application->intake_ref}: {$e->getMessage()}");

            if ($forceSync) {
                throw ValidationException::withMessages([
                    'assessment' => $e->getMessage(),
                ]);
            }

            return null;
        }
    }

    /**
     * Mirror Property Identifiers (PIN/ARP), Land Classification & Area, and Building / Plants/Trees items
     * from a saved Draft Assessment back onto the application's propertyDetail, property_type, technicalData,
     * and required document slots so Supporting Documents, detail views, and notices stay in lockstep with Appraisal.
     */
    private function syncApplicationFromAssessmentItems(
        Application $application,
        array $computedItems,
        ?string $resolvedPin = null,
        ?string $resolvedArp = null,
    ): void {
        $primaryLand = null;
        $buildings = [];
        $plantsTrees = [];

        foreach ($computedItems as $item) {
            $type = (string) ($item['item_type'] ?? '');
            $details = is_array($item['details'] ?? null) ? $item['details'] : [];

            if ($type === 'Land' && $primaryLand === null) {
                $primaryLand = $item;
            } elseif ($type === 'Building') {
                $floors = isset($details['number_of_storeys']) ? (int) $details['number_of_storeys'] : null;
                $area = isset($item['area_sqm']) ? round((float) $item['area_sqm'], 2) : null;
                $yearBuilt = isset($details['year_built']) ? (int) $details['year_built'] : null;

                $buildings[] = [
                    'classification' => trim((string) ($item['classification'] ?? '')) ?: null,
                    'actualUse' => trim((string) ($item['actual_use'] ?? '')) ?: null,
                    'structuralType' => trim((string) ($details['structural_type'] ?? '')) ?: null,
                    'floors' => ($floors !== null && $floors > 0) ? $floors : null,
                    'buildingArea' => ($area !== null && $area > 0) ? $area : null,
                    'yearBuilt' => ($yearBuilt !== null && $yearBuilt >= 1800) ? $yearBuilt : null,
                ];
            } elseif (in_array($type, ['Plants/Trees', 'Plants & Trees'], true)) {
                $species = trim((string) ($details['plant_kind'] ?? ''));
                $qty = max(1, (int) round((float) ($details['quantity_trees'] ?? $item['area_sqm'] ?? 0)));
                if ($species === '') {
                    continue;
                }
                $bearing = (string) ($details['bearing_status'] ?? 'Bearing');
                if (! in_array($bearing, ['Bearing', 'Non-bearing', 'N/A'], true)) {
                    $bearing = 'Bearing';
                }
                $plantsTrees[] = [
                    'plantKind' => $species,
                    'customPlantKind' => strcasecmp($species, 'Other') === 0
                        ? (trim((string) ($details['custom_plant_kind'] ?? '')) ?: null)
                        : null,
                    'ageBracket' => trim((string) ($details['age_bracket'] ?? '10-20 years')) ?: '10-20 years',
                    'bearingStatus' => $bearing,
                    'quantity' => $qty,
                ];
            }
        }

        $propertyKind = count($buildings) > 0 ? 'Land with Improvements' : 'Land';
        $detailUpdates = [
            'property_kind' => $propertyKind,
        ];

        if ($resolvedPin !== null) {
            $detailUpdates['pin'] = $resolvedPin !== '' ? $resolvedPin : null;
        }
        if ($resolvedArp !== null) {
            $detailUpdates['arp_number'] = $resolvedArp !== '' ? $resolvedArp : null;
        }

        $landClassification = '';
        if ($primaryLand !== null) {
            $landDetails = is_array($primaryLand['details'] ?? null) ? $primaryLand['details'] : [];
            $landClassification = trim((string) ($primaryLand['classification'] ?? ''));
            $landActualUse = trim((string) ($primaryLand['actual_use'] ?? ''));
            $landAreaSqm = max(0.0, round((float) ($primaryLand['area_sqm'] ?? 0), 2));
            $areaUnit = (($landDetails['area_unit'] ?? 'sq.m') === 'hectares') ? 'hectares' : 'sq.m';

            if ($areaUnit === 'hectares') {
                $declaredArea = isset($landDetails['declared_area']) && is_numeric($landDetails['declared_area'])
                    ? max(0.0, round((float) $landDetails['declared_area'], 4))
                    : null;
                $totalArea = ($declaredArea !== null && abs(round($declaredArea * 10000, 2) - $landAreaSqm) <= 0.05)
                    ? $declaredArea
                    : round($landAreaSqm / 10000, 4);
            } else {
                $totalArea = $landAreaSqm;
            }

            if ($landClassification !== '') {
                $detailUpdates['land_classification'] = $landClassification;
            }
            $detailUpdates['actual_use'] = $landActualUse;
            $detailUpdates['total_area'] = $totalArea;
            $detailUpdates['area_unit'] = $areaUnit;
        }

        if ($application->propertyDetail) {
            $application->propertyDetail->fill($detailUpdates);
            if ($application->propertyDetail->isDirty()) {
                $application->propertyDetail->save();
            }
        } else {
            $application->propertyDetail()->create(array_merge([
                'land_classification' => trim((string) ($application->property_type ?? '')),
                'actual_use' => '',
                'total_area' => 0,
                'area_unit' => 'sq.m',
            ], $detailUpdates));
        }

        if (
            $landClassification !== ''
            && in_array($landClassification, DocumentTypes::PROPERTY_TYPES, true)
            && $application->property_type !== $landClassification
        ) {
            $application->property_type = $landClassification;
            $application->save();
        }

        $existingTech = $application->technicalData;
        $pinStatus = ($existingTech && $existingTech->pin_status === 'Confirmed')
            ? 'Confirmed'
            : ($resolvedPin !== null
                ? ($resolvedPin !== '' ? 'Proposed' : 'Pending')
                : ($existingTech?->pin_status ?? 'Pending'));

        $primaryBuilding = $buildings[0] ?? null;
        $application->technicalData()->updateOrCreate(
            ['application_id' => $application->id],
            [
                'pin_status' => $pinStatus,
                'building_classification' => $primaryBuilding['classification'] ?? null,
                'building_actual_use' => $primaryBuilding['actualUse'] ?? null,
                'building_type' => $primaryBuilding['structuralType'] ?? null,
                'floors' => isset($primaryBuilding['floors']) ? (string) $primaryBuilding['floors'] : null,
                'building_area' => isset($primaryBuilding['buildingArea']) ? (string) $primaryBuilding['buildingArea'] : null,
                'year_built' => $primaryBuilding['yearBuilt'] ?? null,
                'buildings' => count($buildings) > 0 ? $buildings : null,
                'declared_building_count' => count($buildings),
                'plants_trees' => count($plantsTrees) > 0 ? $plantsTrees : null,
                'declared_plants_trees_count' => count($plantsTrees),
            ],
        );

        $application->unsetRelation('propertyDetail');
        $application->unsetRelation('technicalData');
        $this->documents->ensureSlots($application);
    }

    /**
     * Backward-compatible alias used by legacy callers.
     */
    public function autoInitializeDraftFromRegistration(Application $application, User $actor): ?Assessment
    {
        return $this->initializeOrSyncDraftFromRegistration($application, $actor, false);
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
     * Save land-value modifiers supplied by the Municipal Assessor during review.
     */
    public function updateLandPriceAdjustments(Assessment $assessment, array $items, User $user): Assessment
    {
        if (
            $user->role !== UserRole::MunicipalAssessor
            || $assessment->status !== 'UnderReview'
        ) {
            throw ValidationException::withMessages([
                'status' => 'Land price adjustments can only be saved by the Municipal Assessor while under review.',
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
            $assessment->loadMissing(['items', 'application.location']);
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
                if (! $assessmentItem || $assessmentItem->item_type !== 'Land') {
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
                    if (! $validDirection || ! $validMagnitude) {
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

            $this->recomputeAndPersistTotals($assessment);

            $this->recordHistory(
                $assessment,
                'UnderReview',
                'UnderReview',
                $user,
                'Land price adjustments updated by Municipal Assessor'
            );

            $this->audit->log(
                $user,
                'Adjusted Land Price Modifiers',
                $assessment->application->intake_ref ?? $assessment->id,
                'Updated MV to ₱'.number_format((float) $assessment->total_market_value, 2),
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application->intake_ref ?? $assessment->pin,
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Save building pricing entered by the Municipal Assessor during review.
     */
    public function updateBuildingPricing(Assessment $assessment, array $items, User $user): Assessment
    {
        if (
            $user->role !== UserRole::MunicipalAssessor
            || $assessment->status !== 'UnderReview'
        ) {
            throw ValidationException::withMessages([
                'status' => 'Building pricing can only be saved by the Municipal Assessor while under review.',
            ]);
        }

        return DB::transaction(function () use ($assessment, $items, $user) {
            $assessment->refresh();
            $assessment->loadMissing(['items', 'application.location']);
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
                if (! $assessmentItem || $assessmentItem->item_type !== 'Building') {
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

            $this->recomputeAndPersistTotals($assessment);

            $this->recordHistory(
                $assessment,
                'UnderReview',
                'UnderReview',
                $user,
                'Building pricing updated by Municipal Assessor'
            );

            $this->audit->log(
                $user,
                'Adjusted Building Pricing',
                $assessment->application->intake_ref ?? $assessment->id,
                'Updated MV to ₱'.number_format((float) $assessment->total_market_value, 2),
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application->intake_ref ?? $assessment->pin,
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Save custom ("Other") plant/tree unit values entered by the Municipal Assessor during review.
     */
    public function updateCustomPlantPricing(Assessment $assessment, array $items, User $assessor): Assessment
    {
        if ($assessor->role !== UserRole::MunicipalAssessor || $assessment->status !== 'UnderReview') {
            throw ValidationException::withMessages([
                'status' => 'Custom plant/tree pricing can only be saved by the Municipal Assessor while under review.',
            ]);
        }

        return DB::transaction(function () use ($assessment, $items, $assessor) {
            $assessment->refresh();
            $assessment->loadMissing(['items', 'application.location']);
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
                        'items' => 'A plant/tree item may only be priced once per request.',
                    ]);
                }
                $seenIds[$itemId] = true;

                $assessmentItem = $assessment->items->firstWhere('id', $itemId);
                if (
                    ! $assessmentItem
                    || ! in_array($assessmentItem->item_type, ['Plants/Trees', 'Plants & Trees'], true)
                ) {
                    throw ValidationException::withMessages([
                        "items.{$index}.id" => 'The selected item is not a plant/tree in this assessment.',
                    ]);
                }

                $details = $assessmentItem->details ?? [];
                $plantKind = trim((string) Arr::get($details, 'plant_kind', ''));
                if (strcasecmp($plantKind, 'Other') !== 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.id" => 'Standard SMV species use official schedule rates; only custom ("Other") species accept manual unit pricing.',
                    ]);
                }

                $customName = array_key_exists('custom_plant_kind', $entry)
                    ? trim((string) ($entry['custom_plant_kind'] ?? ''))
                    : trim((string) Arr::get($details, 'custom_plant_kind', ''));
                $unitValue = (float) Arr::get($entry, 'unit_value', 0);

                if ($customName === '' || $unitValue <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.unit_value" => 'Enter both the custom plant/tree species name and a positive unit value.',
                    ]);
                }

                $details['custom_plant_kind'] = $customName;
                $details['manual_unit_value'] = true;
                $assessmentItem->unit_value = round($unitValue, 2);
                $assessmentItem->details = $details;
                $assessmentItem->save();
            }

            $this->recomputeAndPersistTotals($assessment);

            $this->recordHistory(
                $assessment,
                'UnderReview',
                'UnderReview',
                $assessor,
                'Custom plant/tree unit value set by Municipal Assessor'
            );

            $this->audit->log(
                $assessor,
                'Priced Custom Plants/Trees',
                $assessment->application->intake_ref ?? $assessment->id,
                'Updated MV to ₱'.number_format((float) $assessment->total_market_value, 2),
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application->intake_ref ?? $assessment->pin,
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Formally determine Taxable vs. Exempt status during Municipal Assessor review (RA 7160 Sec. 234).
     */
    public function updateTaxability(
        Assessment $assessment,
        bool $isTaxable,
        ?string $exemptionReason,
        User $assessor,
    ): Assessment {
        if ($assessor->role !== UserRole::MunicipalAssessor || $assessment->status !== 'UnderReview') {
            throw ValidationException::withMessages([
                'status' => 'Official taxability can only be determined by the Municipal Assessor while under review.',
            ]);
        }

        $trimmedReason = trim((string) ($exemptionReason ?? ''));
        if (! $isTaxable && $trimmedReason === '') {
            throw ValidationException::withMessages([
                'exemption_reason' => 'Specify the statutory legal basis (RA 7160 Sec. 234) when marking a property Exempt.',
            ]);
        }

        return DB::transaction(function () use ($assessment, $isTaxable, $trimmedReason, $assessor) {
            $assessment->refresh();
            $assessment->loadMissing(['items', 'application.location']);
            if ($assessment->status !== 'UnderReview') {
                throw ValidationException::withMessages([
                    'status' => 'This assessment is no longer under review.',
                ]);
            }

            $prevTaxability = $assessment->taxability_status ?: 'Taxable';
            $nextTaxability = $isTaxable ? 'Taxable' : 'Exempt';

            $assessment->taxability_status = $nextTaxability;
            $assessment->exemption_reason = $isTaxable ? null : $trimmedReason;
            $assessment->save();

            $this->recomputeAndPersistTotals($assessment);

            $note = $isTaxable
                ? 'Municipal Assessor confirmed property as Taxable'
                : "Municipal Assessor granted Exempt status: {$trimmedReason}";

            $this->recordHistory($assessment, 'UnderReview', 'UnderReview', $assessor, $note);

            $this->audit->log(
                $assessor,
                'Updated Assessment Taxability',
                $prevTaxability,
                $nextTaxability.($trimmedReason ? " — {$trimmedReason}" : ''),
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application->intake_ref ?? $assessment->pin,
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Validate that a Draft/Returned assessment has complete items ready for Assessor review.
     * Note: Custom ("Other") plants/trees only need a name on Clerk submission; unit value is priced by the Assessor.
     */
    public function validateReadyForSubmission(Assessment $assessment): void
    {
        $assessment->loadMissing('items');

        if ($assessment->items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'At least one valuation item (Land) is required before submitting the appraisal.',
            ]);
        }

        $allowedTypes = array_column(AppraisalCalculationService::getBuildingSchedule(), 'structural_type');

        foreach ($assessment->items as $item) {
            $details = $item->details ?? [];
            if ($item->item_type === 'Land' && (float) $item->area_sqm <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Land parcel area must be greater than zero in the appraisal.',
                ]);
            }

            if ($item->item_type === 'Building') {
                $structuralType = (string) Arr::get($details, 'structural_type', '');
                $yearBuilt = filter_var(Arr::get($details, 'year_built'), FILTER_VALIDATE_INT);
                $storeys = filter_var(Arr::get($details, 'number_of_storeys'), FILTER_VALIDATE_INT);
                $depreciationPct = (float) Arr::get($details, 'depreciation_pct', 0);

                if (
                    ! in_array($structuralType, $allowedTypes, true)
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
                && trim((string) Arr::get($details, 'custom_plant_kind', '')) === ''
            ) {
                throw ValidationException::withMessages([
                    'items' => 'Enter the custom plant/tree species name before submitting for Municipal Assessor review.',
                ]);
            }
        }
    }

    /**
     * Validate that an assessment is complete for final Municipal Assessor approval & TD issuance
     * (including custom "Other" plant pricing entered by the Municipal Assessor).
     */
    public function validateReadyForAssessorApproval(Assessment $assessment): void
    {
        $this->validateReadyForSubmission($assessment);

        foreach ($assessment->items as $item) {
            $details = $item->details ?? [];
            if (
                in_array($item->item_type, ['Plants/Trees', 'Plants & Trees'], true)
                && strcasecmp((string) Arr::get($details, 'plant_kind', ''), 'Other') === 0
                && (float) $item->unit_value <= 0
            ) {
                $name = trim((string) Arr::get($details, 'custom_plant_kind', '')) ?: 'Other';
                throw ValidationException::withMessages([
                    'items' => "Enter a positive unit value for custom plant/tree \"{$name}\" in the Appraisal & Valuation tab before approving.",
                ]);
            }
        }
    }

    /**
     * Submit assessment for Municipal Assessor review.
     */
    public function submitForReview(Assessment $assessment, User $user, bool $notifyAssessor = true): Assessment
    {
        if (! in_array($assessment->status, ['Draft', 'Returned'], true)) {
            throw ValidationException::withMessages(['status' => 'Only draft or returned assessments can be submitted.']);
        }

        $this->validateReadyForSubmission($assessment);

        return DB::transaction(function () use ($assessment, $user, $notifyAssessor) {
            $assessment->loadMissing('application');
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'UnderReview',
                'submitted_at' => now(),
            ]);

            $this->recordHistory($assessment, $prevStatus, 'UnderReview', $user, 'Assessment submitted for Municipal Assessor review');

            $this->audit->log(
                $user,
                'Submitted Assessment for Review',
                $prevStatus,
                'UnderReview',
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application?->intake_ref ?? $assessment->pin,
            );

            if ($notifyAssessor && $assessment->application) {
                $app = $assessment->application;
                $this->notifications->notifyRole(
                    UserRole::MunicipalAssessor,
                    "Assessment Ready for Review ({$app->intake_ref})",
                    "{$user->full_name} submitted appraisal for {$app->taxpayer_name} ({$app->barangay}, AV ₱".number_format((float) $assessment->total_assessed_value, 2).').',
                    'assessment_pending',
                    "/assessor/assessments?applicationId={$app->id}",
                );
            }

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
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

        $this->validateReadyForAssessorApproval($assessment);

        return DB::transaction(function () use ($assessment, $assessor, $remarks) {
            $assessment->loadMissing('application');
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'Approved',
                'reviewed_by' => $assessor->id,
                'reviewed_at' => now(),
                'remarks' => $remarks ?: 'Assessment approved by Municipal Assessor',
            ]);

            $this->recordHistory($assessment, $prevStatus, 'Approved', $assessor, $remarks ?: 'Approved by Municipal Assessor');

            $this->audit->log(
                $assessor,
                'Approved Assessment',
                $prevStatus,
                'Approved',
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application?->intake_ref ?? $assessment->pin,
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Single-step unified Municipal Assessor approval + Tax Declaration authorization.
     */
    public function approveAndAuthorize(
        Assessment $assessment,
        User $assessor,
        string $remarks = '',
        bool $notifyParties = true,
    ): TaxDeclaration {
        if (! in_array($assessment->status, ['UnderReview', 'Approved'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Only assessments under review or awaiting authorization can be approved and issued a Tax Declaration.',
            ]);
        }

        $this->validateReadyForAssessorApproval($assessment);

        return DB::transaction(function () use ($assessment, $assessor, $remarks, $notifyParties) {
            if ($assessment->status === 'UnderReview') {
                $assessment->update([
                    'status' => 'Approved',
                    'reviewed_by' => $assessor->id,
                    'reviewed_at' => now(),
                    'remarks' => $remarks ?: 'Assessment approved and authorized by Municipal Assessor',
                ]);
                $this->recordHistory(
                    $assessment,
                    'UnderReview',
                    'Approved',
                    $assessor,
                    $remarks ?: 'Approved by Municipal Assessor',
                );
            }

            return $this->authorize($assessment->fresh(), $assessor, $notifyParties);
        });
    }

    /**
     * Return assessment back to Clerk for corrections (Municipal Assessor).
     */
    public function returnToClerk(Assessment $assessment, User $assessor, string $reason, bool $notifyClerk = true): Assessment
    {
        if (! in_array($assessment->status, ['UnderReview', 'Approved'], true)) {
            throw ValidationException::withMessages(['status' => 'Only assessments under review can be returned.']);
        }

        return DB::transaction(function () use ($assessment, $assessor, $reason, $notifyClerk) {
            $assessment->loadMissing('application');
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'Returned',
                'reviewed_by' => $assessor->id,
                'reviewed_at' => now(),
                'remarks' => $reason,
            ]);

            $this->recordHistory($assessment, $prevStatus, 'Returned', $assessor, "Returned to Clerk: {$reason}");

            $this->audit->log(
                $assessor,
                'Returned Assessment to Clerk',
                $prevStatus,
                "Returned — {$reason}",
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application?->intake_ref ?? $assessment->pin,
            );

            if ($notifyClerk && $assessment->application) {
                $app = $assessment->application;
                $this->notifications->notifyRole(
                    UserRole::AssessmentClerk,
                    "Assessment Returned for Correction ({$app->intake_ref})",
                    "Municipal Assessor {$assessor->full_name} returned appraisal for {$app->taxpayer_name}: {$reason}",
                    'assessment_returned',
                    "/clerk/assessments?applicationId={$app->id}",
                );
            }

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Reject assessment (Municipal Assessor).
     */
    public function reject(Assessment $assessment, User $assessor, string $reason, bool $notifyClerk = true): Assessment
    {
        if (! in_array($assessment->status, ['UnderReview', 'Approved'], true)) {
            throw ValidationException::withMessages(['status' => 'Only assessments under review can be rejected.']);
        }

        return DB::transaction(function () use ($assessment, $assessor, $reason, $notifyClerk) {
            $assessment->loadMissing('application');
            $prevStatus = $assessment->status;
            $assessment->update([
                'status' => 'Rejected',
                'reviewed_by' => $assessor->id,
                'reviewed_at' => now(),
                'remarks' => $reason,
            ]);

            $this->recordHistory($assessment, $prevStatus, 'Rejected', $assessor, "Rejected: {$reason}");

            $this->audit->log(
                $assessor,
                'Rejected Assessment',
                $prevStatus,
                "Rejected — {$reason}",
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application?->intake_ref ?? $assessment->pin,
            );

            if ($notifyClerk && $assessment->application) {
                $app = $assessment->application;
                $this->notifications->notifyRole(
                    UserRole::AssessmentClerk,
                    "Assessment Rejected ({$app->intake_ref})",
                    "Municipal Assessor {$assessor->full_name} rejected appraisal for {$app->taxpayer_name}: {$reason}",
                    'assessment_rejected',
                    "/clerk/assessments?applicationId={$app->id}",
                );
            }

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Reopen a Rejected assessment back to Draft on an Active property so it is never permanently deadlocked.
     */
    public function reopenRejected(Assessment $assessment, User $user): Assessment
    {
        if ($assessment->status !== 'Rejected') {
            throw ValidationException::withMessages([
                'status' => 'Only rejected assessments can be reopened into a draft.',
            ]);
        }

        $assessment->loadMissing('application');
        if ($assessment->application?->status !== ApplicationStatus::Active) {
            throw ValidationException::withMessages([
                'application' => 'Only assessments on Active registered properties can be reopened.',
            ]);
        }

        return DB::transaction(function () use ($assessment, $user) {
            $assessment->update([
                'status' => 'Draft',
                'remarks' => 'Reopened to Draft for revised appraisal',
            ]);

            $this->recordHistory($assessment, 'Rejected', 'Draft', $user, 'Rejected assessment reopened to Draft by '.$user->role->value);

            $this->audit->log(
                $user,
                'Reopened Rejected Assessment',
                'Rejected',
                'Draft',
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application?->intake_ref ?? $assessment->pin,
            );

            return $assessment->fresh(['items', 'taxDeclaration', 'statusHistories.actor']);
        });
    }

    /**
     * Authorize final assessment and issue official Tax Declaration (Municipal Assessor).
     */
    public function authorize(Assessment $assessment, User $assessor, bool $notifyParties = true): TaxDeclaration
    {
        if ($assessment->status !== 'Approved') {
            throw ValidationException::withMessages(['status' => 'Assessment must be approved before authorizing final Tax Declaration.']);
        }

        $this->validateReadyForAssessorApproval($assessment);

        return DB::transaction(function () use ($assessment, $assessor, $notifyParties) {
            $assessment->loadMissing(['application.property', 'application.propertyDetail', 'application.location']);
            $app = $assessment->application;
            $prevStatus = $assessment->status;

            $syncedPin = $app->property?->pin ?: ($app->propertyDetail?->pin ?: $assessment->pin);
            $syncedArp = $app->property?->arp_number ?: ($assessment->arp_number ?: ($app->propertyDetail?->arp_number ?? ''));

            $assessment->update([
                'property_id' => $app->property_id ?? $assessment->property_id,
                'pin' => $syncedPin,
                'arp_number' => $syncedArp,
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

            /** @var TaxDeclaration $td */
            $td = TaxDeclaration::updateOrCreate(
                ['assessment_id' => $assessment->id],
                [
                    'td_number' => $tdNumber,
                    'previous_td_number' => $syncedArp !== '' ? $syncedArp : null,
                    'owner_name' => $app->taxpayer_name,
                    'barangay' => $app->location?->barangay ?: $app->barangay,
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
                $isExempt = $assessment->taxability_status === 'Exempt';
                $propertyUpdate = [
                    'taxability_status' => $assessment->taxability_status ?: 'Taxable',
                ];
                if ($app->tax_exempt) {
                    $propertyUpdate['exemption_claim_status'] = $isExempt
                        ? ExemptionClaimStatus::VerifiedClaim
                        : ExemptionClaimStatus::NotEstablished;
                    $app->update([
                        'exemption_claim_status' => $propertyUpdate['exemption_claim_status'],
                    ]);
                }
                $app->property->update($propertyUpdate);
            }

            $this->recordHistory($assessment, $prevStatus, 'Authorized', $assessor, "Authorized Tax Declaration {$tdNumber}");

            $this->audit->log(
                $assessor,
                'Authorized Tax Declaration',
                $prevStatus,
                "{$tdNumber} ({$assessment->taxability_status}, AV ₱".number_format((float) $td->total_assessed_value, 2).')',
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $tdNumber,
                newValues: [
                    'td_number' => $tdNumber,
                    'pin' => $syncedPin,
                    'taxability_status' => $assessment->taxability_status,
                    'total_market_value' => $td->total_market_value,
                    'total_assessed_value' => $td->total_assessed_value,
                ],
            );

            // Automatically generate annual Tax Bill and initial Statement of Account after appraisal authorization
            if ($assessment->taxability_status !== 'Exempt' && (float) $td->total_assessed_value > 0) {
                try {
                    $this->billingService->generateBillsForTaxDeclaration($td, $assessor);
                } catch (Throwable $e) {
                    Log::warning("Failed to auto-generate tax bill for {$tdNumber}: {$e->getMessage()}");
                }

                try {
                    $this->billingService->generateStatementOfAccount($td, $assessor, [
                        'remarks' => 'Auto-generated upon assessment authorization',
                    ]);
                } catch (Throwable $e) {
                    Log::warning("Failed to auto-generate SOA for {$tdNumber}: {$e->getMessage()}");
                }
            }

            if ($notifyParties) {
                $this->notifications->notifyRole(
                    UserRole::AssessmentClerk,
                    "Tax Declaration Issued ({$tdNumber})",
                    "Municipal Assessor {$assessor->full_name} authorized {$tdNumber} for {$app->taxpayer_name} (PIN {$syncedPin}, {$assessment->taxability_status}).",
                    'assessment_authorized',
                    "/clerk/assessments?applicationId={$app->id}",
                );

                if ($app->taxpayer_id) {
                    $this->notifications->notifyTaxpayer(
                        $app->taxpayer_id,
                        "Tax Declaration Issued ({$tdNumber})",
                        "Official Tax Declaration {$tdNumber} has been issued for your property (PIN: {$syncedPin}, Assessed Value: ₱".number_format((float) $td->total_assessed_value, 2).').',
                        'assessment_authorized',
                        "/taxpayer/declarations/{$app->id}",
                    );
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
        $effectiveYear = (int) Arr::get($payload, 'effective_year', now()->year);
        $prevMv = (float) $assessment->total_market_value;
        $prevAv = (float) $assessment->total_assessed_value;

        $factor = 1 + ($adjustmentPct / 100.0);
        $assessment->loadMissing(['items', 'application.location']);

        $scaledItems = $assessment->items->map(function (AssessmentItem $item) use ($factor) {
            $details = $item->details ?? [];
            $details['manual_unit_value'] = true;

            return [
                'item_type' => $item->item_type,
                'classification' => $item->classification,
                'actual_use' => $item->actual_use,
                'area_sqm' => (float) $item->area_sqm,
                'unit_value' => round((float) $item->unit_value * $factor, 2),
                'adjustment_factor_pct' => (float) $item->adjustment_factor_pct,
                'assessment_level_pct' => (float) $item->assessment_level_pct,
                'details' => $details,
            ];
        })->all();

        if (count($scaledItems) > 0) {
            $computed = $this->calculator->computeTotals(
                $scaledItems,
                $assessment->taxability_status === 'Taxable',
                [
                    'barangay' => $assessment->application?->location?->barangay ?: ($assessment->application?->barangay ?? ''),
                    'effective_year' => $effectiveYear,
                ],
            );
            $newMv = (float) $computed['total_market_value'];
            $newAv = (float) $computed['total_assessed_value'];
            $taxRates = $computed['tax_summary'];
        } else {
            $newMv = round($prevMv * $factor, 2);
            $newAv = round($prevAv * $factor, 2);
            $taxRates = $this->calculator->computeTotals([], true, ['effective_year' => $effectiveYear])['tax_summary'];
        }

        $diffMv = round($newMv - $prevMv, 2);
        $diffAv = round($newAv - $prevAv, 2);

        $combinedRatePct = (float) $taxRates['basic_tax_rate_pct'] + (float) $taxRates['sef_tax_rate_pct'];
        $prevTax = round($prevAv * ($combinedRatePct / 100), 2);
        $newTax = round($newAv * ($combinedRatePct / 100), 2);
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
            'effective_year' => $effectiveYear,
            'effective_quarter' => (int) Arr::get($payload, 'effective_quarter', 1),
            'basic_tax_rate_pct' => (float) $taxRates['basic_tax_rate_pct'],
            'sef_tax_rate_pct' => (float) $taxRates['sef_tax_rate_pct'],
        ];
    }

    /**
     * Create a Reassessment request (Clerk or Assessor) — strictly on Authorized assessments only.
     */
    public function createReassessment(Assessment $assessment, array $payload, User $user): Reassessment
    {
        if ($assessment->status !== 'Authorized') {
            throw ValidationException::withMessages([
                'status' => 'Reassessments can only be initiated on Authorized assessments with an issued Tax Declaration.',
            ]);
        }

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
            $assessment->loadMissing('application');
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

            $this->audit->log(
                $user,
                'Requested Reassessment',
                'MV ₱'.number_format((float) $preview['previous_market_value'], 2),
                "{$reassessment->reassessment_type} {$reassessment->adjustment_pct}% → MV ₱".number_format((float) $preview['new_market_value'], 2),
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->application?->intake_ref ?? $assessment->pin,
            );

            if ($assessment->application) {
                $app = $assessment->application;
                $this->notifications->notifyRole(
                    UserRole::MunicipalAssessor,
                    "Reassessment Requested ({$app->intake_ref})",
                    "{$user->full_name} requested a {$reassessment->reassessment_type} ({$reassessment->adjustment_pct}%) reassessment for {$app->taxpayer_name}.",
                    'reassessment_pending',
                    "/assessor/assessments?applicationId={$app->id}",
                );
            }

            return $reassessment->fresh(['creator', 'approver', 'assessment']);
        });
    }

    /**
     * Approve and apply a Reassessment (Municipal Assessor).
     * Enforces separation of duties (cannot self-approve) and recalculates statutory assessment levels.
     */
    public function approveReassessment(Reassessment $reassessment, User $assessor, ?string $remarks = null): Reassessment
    {
        if ($reassessment->status !== 'Pending') {
            throw ValidationException::withMessages([
                'status' => 'Only pending reassessments can be approved.',
            ]);
        }

        if ($reassessment->created_by && $reassessment->created_by === $assessor->id) {
            throw ValidationException::withMessages([
                'approver' => 'You cannot approve a reassessment request that you initiated yourself.',
            ]);
        }

        $assessment = $reassessment->assessment;
        if (! $assessment || $assessment->status !== 'Authorized') {
            throw ValidationException::withMessages([
                'status' => 'Reassessments can only be applied to Authorized assessments.',
            ]);
        }

        return DB::transaction(function () use ($reassessment, $assessment, $assessor, $remarks) {
            $assessment->loadMissing(['items', 'taxDeclaration', 'application.location']);
            $factor = 1 + ($reassessment->adjustment_pct / 100.0);

            foreach ($assessment->items as $item) {
                $details = $item->details ?? [];
                $details['manual_unit_value'] = true;
                $item->unit_value = round((float) $item->unit_value * $factor, 2);
                $item->details = $details;
                $item->save();
            }

            $computed = $this->recomputeAndPersistTotals($assessment);

            $assessment->update([
                'effective_year' => $reassessment->effective_year,
                'effective_quarter' => $reassessment->effective_quarter,
            ]);

            // Update active Tax Declaration values
            if ($assessment->taxDeclaration) {
                $assessment->taxDeclaration->update([
                    'total_market_value' => $computed['total_market_value'],
                    'total_assessed_value' => $computed['total_assessed_value'],
                ]);
            }

            $reassessment->update([
                'new_market_value' => $computed['total_market_value'],
                'new_assessed_value' => $computed['total_assessed_value'],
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
                "Reassessment approved & applied: {$reassessment->reassessment_type} of {$reassessment->adjustment_pct}%. MV updated to ₱".number_format((float) $computed['total_market_value'], 2)
            );

            $this->audit->log(
                $assessor,
                'Approved Reassessment',
                'MV ₱'.number_format((float) $reassessment->previous_market_value, 2),
                'MV ₱'.number_format((float) $computed['total_market_value'], 2).' / AV ₱'.number_format((float) $computed['total_assessed_value'], 2),
                entityType: 'Assessment',
                entityId: $assessment->id,
                entityRef: $assessment->taxDeclaration?->td_number ?? $assessment->application?->intake_ref,
            );
            $this->notifications->notifyTaxpayer(
                $assessment->application?->taxpayer_id,
                'Property declaration change approved',
                "Your declaration change for TD {$assessment->taxDeclaration?->td_number} has been approved for tax year {$reassessment->effective_year}.",
                'declaration_change_approved',
                '/taxpayer/portal'
            );

            if ($assessment->application) {
                $app = $assessment->application;
                $this->notifications->notifyRole(
                    UserRole::AssessmentClerk,
                    "Reassessment Approved ({$app->intake_ref})",
                    "Municipal Assessor {$assessor->full_name} approved the {$reassessment->reassessment_type} ({$reassessment->adjustment_pct}%) reassessment for {$app->taxpayer_name}.",
                    'reassessment_approved',
                    "/clerk/assessments?applicationId={$app->id}",
                );
                if ($app->taxpayer_id) {
                    $this->notifications->notifyTaxpayer(
                        $app->taxpayer_id,
                        "Property Reassessment Applied ({$app->intake_ref})",
                        "A {$reassessment->reassessment_type} ({$reassessment->adjustment_pct}%) reassessment has been approved for your property. New Assessed Value: ₱".number_format((float) $computed['total_assessed_value'], 2).'.',
                        'reassessment_approved',
                        "/taxpayer/declarations/{$app->id}",
                    );
                }
            }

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
            $reassessment->loadMissing('assessment.application');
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

            $this->audit->log(
                $assessor,
                'Rejected Reassessment',
                'Pending',
                "Rejected — {$reason}",
                entityType: 'Assessment',
                entityId: $reassessment->assessment_id,
                entityRef: $reassessment->assessment->application?->intake_ref ?? $reassessment->assessment->pin,
            );

            if ($reassessment->assessment->application) {
                $app = $reassessment->assessment->application;
                $this->notifications->notifyRole(
                    UserRole::AssessmentClerk,
                    "Reassessment Rejected ({$app->intake_ref})",
                    "Municipal Assessor {$assessor->full_name} rejected the reassessment request for {$app->taxpayer_name}: {$reason}",
                    'reassessment_rejected',
                    "/clerk/assessments?applicationId={$app->id}",
                );
            }

            return $reassessment->fresh(['creator', 'approver', 'assessment']);
        });
    }

    /**
     * Recalculate all items and update assessment totals in-place.
     */
    private function recomputeAndPersistTotals(Assessment $assessment): array
    {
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

        $barangay = $assessment->application?->location?->barangay
            ?: ($assessment->application?->barangay ?? '');

        $computed = $this->calculator->computeTotals(
            $itemsData,
            $assessment->taxability_status === 'Taxable',
            [
                'barangay' => $barangay,
                'effective_year' => (int) ($assessment->effective_year ?? now()->year),
            ],
        );

        foreach ($computed['items'] as $index => $computedItem) {
            $assessment->items()->whereKey($itemsData[$index]['id'])->update($computedItem);
        }

        $assessment->update([
            'total_market_value' => $computed['total_market_value'],
            'total_assessed_value' => $computed['total_assessed_value'],
        ]);

        return $computed;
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
