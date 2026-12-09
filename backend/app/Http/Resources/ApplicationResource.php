<?php

namespace App\Http\Resources;

use App\Constants\DocumentTypes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $taxpayer = $this->relationLoaded('taxpayer') ? $this->taxpayer : null;
        $propertyMaster = $this->relationLoaded('property') ? $this->property : null;
        $property = $this->relationLoaded('propertyDetail') ? $this->propertyDetail : null;
        $location = $this->relationLoaded('location') ? $this->location : null;
        $technical = $this->relationLoaded('technicalData') ? $this->technicalData : null;
        $creator = $this->relationLoaded('creator') ? $this->creator : null;
        $reviewer = $this->relationLoaded('reviewer') ? $this->reviewer : null;
        $docsApprover = $this->relationLoaded('docsApprover') ? $this->docsApprover : null;
        $assessment = $this->relationLoaded('assessment') ? $this->assessment : null;

        $docsRelation = $this->relationLoaded('currentDocuments')
            ? $this->currentDocuments
            : ($this->relationLoaded('documents') ? $this->documents : collect());

        $historyRelation = $this->relationLoaded('statusHistory')
            ? $this->statusHistory
            : collect();

        $titleType = $property?->title_type;
        $isOwnerDeclarant = (bool) ($this->is_owner_declarant ?? true);
        $checklistVersion = (int) ($this->checklist_version ?? 1);
        $taxpayerIsShared = $taxpayer
            ? (isset($taxpayer->applications_count)
                ? ((int) $taxpayer->applications_count > 1)
                : $taxpayer->applications()->where('id', '!=', $this->id)->exists())
            : false;

        $areaUnit = $property?->area_unit ?? 'sq.m';
        $rawArea = $property ? (float) $property->total_area : 0.0;
        $totalAreaFormatted = $property
            ? ($areaUnit === 'hectares'
                ? number_format($rawArea, 4, '.', '')
                : number_format($rawArea, 2, '.', ''))
            : '0.00';
        $totalAreaSqm = $areaUnit === 'hectares'
            ? round($rawArea * 10000, 2)
            : round($rawArea, 2);

        return [
            'id' => $this->id,
            'intakeRef' => $this->intake_ref,
            'transactionType' => $this->transaction_type ?? 'New Property Registration',
            'submissionChannel' => $this->submission_channel ?? 'counter',
            'taxpayerId' => $this->taxpayer_id,
            'taxpayerIsShared' => $taxpayerIsShared,
            'propertyId' => $this->property_id,
            'taxpayerName' => $this->taxpayer_name,
            'propertyType' => $this->property_type,
            'barangay' => $this->barangay,
            'submissionDate' => $this->submission_date?->format('Y-m-d'),
            'status' => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'lastAssessorAction' => $this->last_assessor_action,
            'lastAction' => $this->last_action,
            'lastActorRole' => $this->last_actor_role,
            'remarks' => $this->remarks ?? '',
            'correctionNotes' => $this->correction_notes,
            'taxExempt' => (bool) $this->tax_exempt,
            'exemptionClaimStatus' => $this->exemption_claim_status instanceof \BackedEnum
                ? $this->exemption_claim_status->value
                : ($this->exemption_claim_status ?? 'None'),
            'exemptionClaimedAt' => $this->exemption_claimed_at?->toIso8601String(),
            'exemptionNotes' => $this->exemption_notes,
            'isOwnerDeclarant' => $isOwnerDeclarant,
            'declarantCapacity' => $this->declarant_capacity ?? 'Owner',
            'declarantName' => $this->declarant_name,
            'declarantAddress' => $this->declarant_address,
            'declarantContact' => $this->declarant_contact,
            'representativeName' => $this->representative_name,
            'representativeContact' => $this->representative_contact,
            'swornStatementNo' => $this->sworn_statement_no,
            'swornStatementDate' => $this->sworn_statement_date?->format('Y-m-d'),
            'priorRecordSearchConfirmed' => (bool) ($this->prior_record_search_confirmed ?? false),
            'checklistVersion' => $checklistVersion,
            'verificationStatus' => $this->verification_status,
            'intakeCompleteness' => $this->intake_completeness ?? 'Incomplete',
            'returnCount' => (int) ($this->return_count ?? 0),
            'returnTarget' => $this->return_target,
            'createdByName' => $creator?->full_name,
            'reviewedByName' => $reviewer?->full_name,
            'docsApprovedByName' => $docsApprover?->full_name,
            'submittedAt' => $this->submitted_at?->toIso8601String(),
            'taxpayerSubmittedAt' => $this->taxpayer_submitted_at?->toIso8601String(),
            'taxpayerAttestedAt' => $this->taxpayer_attested_at?->toIso8601String(),
            'reviewedAt' => $this->reviewed_at?->toIso8601String(),
            'docsApprovedAt' => $this->docs_approved_at?->toIso8601String(),
            'approvedAt' => $this->approved_at?->toIso8601String(),
            'rejectedAt' => $this->rejected_at?->toIso8601String(),
            'heldAt' => $this->held_at?->toIso8601String(),
            'holdReason' => $this->hold_reason,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'requiredDocuments' => DocumentTypes::requiredFor(
                $titleType,
                (bool) $this->tax_exempt,
                $isOwnerDeclarant,
                $checklistVersion,
                $property?->property_kind ?? 'Land',
                $technical?->effectiveBuildingCount($property?->property_kind ?? 'Land') ?? 1,
            ),
            'situationalDocuments' => DocumentTypes::situationalFor(
                $titleType,
                (bool) $this->tax_exempt,
                $isOwnerDeclarant,
                $checklistVersion,
                $property?->property_kind ?? 'Land',
                ($technical?->effectivePlantsTreesCount() ?? 0) > 0,
                $technical?->effectiveBuildingCount($property?->property_kind ?? 'Land') ?? 1,
                $technical?->effectivePlantsTreesCount() ?? 0,
            ),
            'propertyRecord' => $propertyMaster ? [
                'id' => $propertyMaster->id,
                'pin' => $propertyMaster->pin,
                'arpNumber' => $propertyMaster->arp_number ?? '',
                'recordStatus' => $propertyMaster->record_status instanceof \BackedEnum
                    ? $propertyMaster->record_status->value
                    : $propertyMaster->record_status,
                'taxabilityStatus' => $propertyMaster->taxability_status ?? 'Taxable',
                'exemptionClaimStatus' => $propertyMaster->exemption_claim_status instanceof \BackedEnum
                    ? $propertyMaster->exemption_claim_status->value
                    : ($propertyMaster->exemption_claim_status ?? 'None'),
                'activatedAt' => $propertyMaster->activated_at?->toIso8601String(),
            ] : null,
            'assessmentSummary' => $assessment ? [
                'id' => $assessment->id,
                'status' => $assessment->status,
                'taxabilityStatus' => $assessment->taxability_status,
                'exemptionReason' => $assessment->exemption_reason,
                'totalMarketValue' => (float) $assessment->total_market_value,
                'totalAssessedValue' => (float) $assessment->total_assessed_value,
                'effectiveYear' => $assessment->effective_year,
                'effectiveQuarter' => $assessment->effective_quarter,
                'itemsCount' => $assessment->relationLoaded('items')
                    ? $assessment->items->count()
                    : $assessment->items()->count(),
                'unpricedCustomPlantsCount' => $assessment->relationLoaded('items')
                    ? $assessment->items->filter(fn ($i) => in_array($i->item_type, ['Plants/Trees', 'Plants & Trees'], true)
                        && strcasecmp((string) ($i->details['plant_kind'] ?? ''), 'Other') === 0
                        && (float) $i->unit_value <= 0)->count()
                    : 0,
                'tdNumber' => $assessment->relationLoaded('taxDeclaration')
                    ? $assessment->taxDeclaration?->td_number
                    : null,
            ] : null,
            'taxpayer' => $taxpayer ? [
                'id' => $taxpayer->id,
                'ownerType' => $taxpayer->owner_type ?? 'Individual',
                'corporateName' => $taxpayer->corporate_name,
                'lastName' => $taxpayer->last_name,
                'firstName' => $taxpayer->first_name,
                'middleName' => $taxpayer->middle_name,
                'suffix' => $taxpayer->suffix,
                'citizenship' => $taxpayer->citizenship,
                'civilStatus' => $taxpayer->civil_status,
                'displayName' => $taxpayer->display_name,
                'tin' => $taxpayer->tin,
                'address' => $taxpayer->address,
                'contact' => $taxpayer->contact,
                'email' => $taxpayer->email,
            ] : null,
            'property' => $property ? [
                'pin' => $property->pin ?? '',
                'arpNumber' => $property->arp_number ?? '',
                'titleType' => $property->title_type ?? '',
                'titleNumber' => $property->title_number ?? '',
                'titleDate' => $property->title_date?->format('Y-m-d') ?? '',
                'propertyKind' => $property->property_kind ?? 'Land',
                'landClassification' => $property->land_classification,
                'actualUse' => $property->actual_use ?? '',
                'declaredMarketValue' => $property->declared_market_value !== null ? (string) $property->declared_market_value : '',
                'propertyDescription' => $property->property_description ?? '',
                'totalArea' => $totalAreaFormatted,
                'areaUnit' => $areaUnit,
                'totalAreaSqm' => $totalAreaSqm,
                'surveyNumber' => $property->survey_number ?? '',
                'cadastralLotNo' => $property->cadastral_lot_no ?? '',
                'blockNo' => $property->block_no ?? '',
                'hasSourceConflict' => (bool) $property->has_source_conflict,
                'sourceConflictNotes' => $property->source_conflict_notes ?? '',
            ] : null,
            'location' => $location ? [
                'street' => $location->street ?? '',
                'sitioPurok' => $location->sitio_purok ?? '',
                'barangay' => $location->barangay,
                'municipality' => $location->municipality,
                'province' => $location->province,
                'zip' => $location->zip,
            ] : null,
            'technical' => $technical ? [
                'northBoundary' => $technical->north_boundary,
                'southBoundary' => $technical->south_boundary,
                'eastBoundary' => $technical->east_boundary,
                'westBoundary' => $technical->west_boundary,
                'areaMeasurement' => $technical->area_measurement,
                'surveyReference' => $technical->survey_reference,
                'buildingType' => $technical->building_type,
                'buildingClassification' => $technical->building_classification,
                'buildingActualUse' => $technical->building_actual_use,
                'floors' => $technical->floors,
                'buildingArea' => $technical->building_area,
                'yearBuilt' => $technical->year_built,
                'buildings' => $technical->resolvedBuildings(),
                'declaredBuildingCount' => $technical->effectiveBuildingCount($property?->property_kind ?? 'Land'),
                'plantsTrees' => $technical->plants_trees ?? [],
                'declaredPlantsTreesCount' => $technical->effectivePlantsTreesCount(),
                'pinStatus' => $technical->pin_status ?? 'Pending',
                'mappingReference' => $technical->mapping_reference ?? '',
                'ocularInspectionDate' => $technical->ocular_inspection_date?->format('Y-m-d') ?? '',
                'technicalVerificationNotes' => $technical->technical_verification_notes ?? '',
                'boundariesVerified' => (bool) $technical->boundaries_verified,
            ] : null,
            'documents' => ApplicationDocumentResource::collection($docsRelation),
            'statusHistory' => $historyRelation->map(fn ($item) => [
                'id' => $item->id,
                'fromStatus' => $item->from_status,
                'toStatus' => $item->to_status,
                'actorName' => $item->actor?->full_name ?? 'System',
                'actorRole' => $item->actor?->role instanceof \BackedEnum
                    ? $item->actor->role->value
                    : ($item->actor?->role ?? null),
                'remarks' => $item->remarks ?? '',
                'createdAt' => $item->created_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
