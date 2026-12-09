<?php

namespace App\Http\Resources;

use App\Constants\DocumentTypes;
use App\Models\ApplicationDocument;
use App\Services\StoragePathResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxpayerDeclarationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $taxpayer = $this->relationLoaded('taxpayer') ? $this->taxpayer : null;
        $propertyMaster = $this->relationLoaded('property') ? $this->property : null;
        $property = $this->relationLoaded('propertyDetail') ? $this->propertyDetail : null;
        $location = $this->relationLoaded('location') ? $this->location : null;
        $technical = $this->relationLoaded('technicalData') ? $this->technicalData : null;
        $docsApprover = $this->relationLoaded('docsApprover') ? $this->docsApprover : null;
        $assessment = $this->relationLoaded('assessment') ? $this->assessment : null;

        $docsRelation = $this->relationLoaded('currentDocuments')
            ? $this->currentDocuments
            : ($this->relationLoaded('documents') ? $this->documents : collect());

        $historyRelation = $this->relationLoaded('statusHistory')
            ? $this->statusHistory
            : collect();

        $titleType = $property?->title_type;
        $propertyKind = $property?->property_kind ?? 'Land';
        $isOwnerDeclarant = (bool) ($this->is_owner_declarant ?? true);
        $checklistVersion = (int) ($this->checklist_version ?? 2);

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
            'taxpayerName' => $this->taxpayer_name,
            'propertyType' => $this->property_type,
            'barangay' => $this->barangay,
            'submissionDate' => $this->submission_date?->format('Y-m-d'),
            'status' => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'lastAction' => $this->last_action,
            'lastActorRole' => $this->last_actor_role,
            'remarks' => $this->remarks ?? '',
            'correctionNotes' => $this->correction_notes,
            'taxExempt' => (bool) $this->tax_exempt,
            'exemptionClaimStatus' => $this->exemption_claim_status instanceof \BackedEnum
                ? $this->exemption_claim_status->value
                : ($this->exemption_claim_status ?? 'None'),
            'exemptionNotes' => $this->exemption_notes,
            'isOwnerDeclarant' => $isOwnerDeclarant,
            'declarantCapacity' => $this->declarant_capacity ?? 'Owner',
            'declarantName' => $this->declarant_name,
            'declarantAddress' => $this->declarant_address,
            'declarantContact' => $this->declarant_contact,
            'checklistVersion' => $checklistVersion,
            'verificationStatus' => $this->verification_status,
            'intakeCompleteness' => $this->intake_completeness ?? 'Incomplete',
            'returnCount' => (int) ($this->return_count ?? 0),
            'returnTarget' => $this->return_target,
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
                $propertyKind,
                $technical?->effectiveBuildingCount($propertyKind) ?? 1,
            ),
            'situationalDocuments' => DocumentTypes::situationalFor(
                $titleType,
                (bool) $this->tax_exempt,
                $isOwnerDeclarant,
                $checklistVersion,
                $propertyKind,
                ($technical?->effectivePlantsTreesCount() ?? 0) > 0,
                $technical?->effectiveBuildingCount($propertyKind) ?? 1,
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
                'activatedAt' => $propertyMaster->activated_at?->toIso8601String(),
            ] : null,
            'assessmentSummary' => ($assessment && $assessment->status === 'Authorized') ? [
                'id' => $assessment->id,
                'status' => $assessment->status,
                'taxabilityStatus' => $assessment->taxability_status,
                'totalMarketValue' => (float) $assessment->total_market_value,
                'totalAssessedValue' => (float) $assessment->total_assessed_value,
                'effectiveYear' => $assessment->effective_year,
                'effectiveQuarter' => $assessment->effective_quarter,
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
                'displayName' => $taxpayer->display_name,
                'tin' => $taxpayer->tin,
                'address' => $taxpayer->address,
                'contact' => $taxpayer->contact,
                'email' => $taxpayer->email,
            ] : null,
            'property' => $property ? [
                'pin' => $propertyMaster?->pin ?? '',
                'arpNumber' => $propertyMaster?->arp_number ?? '',
                'titleType' => $property->title_type ?? '',
                'titleNumber' => $property->title_number ?? '',
                'titleDate' => $property->title_date?->format('Y-m-d') ?? '',
                'propertyKind' => $propertyKind,
                'landClassification' => $property->land_classification,
                'actualUse' => $property->actual_use ?? '',
                'propertyDescription' => $property->property_description ?? '',
                'totalArea' => $totalAreaFormatted,
                'areaUnit' => $areaUnit,
                'totalAreaSqm' => $totalAreaSqm,
                'surveyNumber' => $property->survey_number ?? '',
                'cadastralLotNo' => $property->cadastral_lot_no ?? '',
                'blockNo' => $property->block_no ?? '',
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
                'northBoundary' => $technical->north_boundary ?? '',
                'southBoundary' => $technical->south_boundary ?? '',
                'eastBoundary' => $technical->east_boundary ?? '',
                'westBoundary' => $technical->west_boundary ?? '',
                'buildingType' => $technical->building_type ?? '',
                'buildingClassification' => $technical->building_classification ?? '',
                'buildingActualUse' => $technical->building_actual_use ?? '',
                'floors' => $technical->floors !== null ? (string) $technical->floors : '',
                'buildingArea' => $technical->building_area !== null ? (string) $technical->building_area : '',
                'yearBuilt' => $technical->year_built !== null ? (string) $technical->year_built : '',
                'buildings' => $technical->resolvedBuildings(),
                'declaredBuildingCount' => $technical->effectiveBuildingCount($propertyKind),
                'plantsTrees' => $technical->plants_trees ?? [],
                'declaredPlantsTreesCount' => $technical->effectivePlantsTreesCount(),
            ] : null,
            'documents' => $docsRelation->map(fn (ApplicationDocument $doc) => self::formatDocument($doc))->values()->all(),
            'statusHistory' => $historyRelation->map(fn ($h) => [
                'id' => $h->id,
                'fromStatus' => $h->from_status,
                'toStatus' => $h->to_status,
                'actorName' => $h->relationLoaded('actor') ? ($h->actor?->full_name ?? 'System') : 'System',
                'actorRole' => $h->relationLoaded('actor')
                    ? ($h->actor?->role instanceof \BackedEnum ? $h->actor->role->value : $h->actor?->role)
                    : null,
                'remarks' => $h->remarks ?? '',
                'createdAt' => $h->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    public static function formatDocument(ApplicationDocument $doc): array
    {
        $hasFile = (bool) $doc->storage_path;
        $uploader = $doc->relationLoaded('uploader') ? $doc->uploader : null;
        $verifier = $doc->relationLoaded('verifier') ? $doc->verifier : null;

        return [
            'id' => $doc->id,
            'type' => $doc->type,
            'fileName' => $doc->file_name,
            'originalFileName' => $doc->original_file_name,
            'storageFolder' => StoragePathResolver::extractStorageFolder($doc->storage_path),
            'fileSize' => $doc->file_size,
            'mimeType' => $doc->mime_type,
            'uploadedAt' => $doc->uploaded_at?->toIso8601String(),
            'uploaderName' => $uploader?->full_name,
            'uploadStatus' => $doc->upload_status instanceof \BackedEnum
                ? $doc->upload_status->value
                : $doc->upload_status,
            'verifiedAt' => $doc->verified_at?->toIso8601String(),
            'verifierName' => $verifier?->full_name,
            'rejectionRemarks' => $doc->rejection_remarks,
            'reviewRemarks' => $doc->review_remarks,
            'documentRefNo' => $doc->document_ref_no,
            'issuedDate' => $doc->issued_date?->format('Y-m-d'),
            'isCertifiedTrueCopy' => (bool) $doc->is_certified_true_copy,
            'version' => (int) ($doc->version ?? 1),
            'duplicateWarning' => $doc->getAttribute('duplicate_warning'),
            'downloadUrl' => $hasFile
                ? url("/api/portal/declarations/{$doc->application_id}/documents/".rawurlencode($doc->type))
                : null,
        ];
    }
}
