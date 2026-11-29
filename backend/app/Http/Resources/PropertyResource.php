<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $originApp = $this->relationLoaded('originApplication') ? $this->originApplication : null;
        $approver = $this->relationLoaded('approver') ? $this->approver : null;
        $taxpayer = $this->relationLoaded('taxpayer') ? $this->taxpayer : null;
        $latestAssessment = $this->relationLoaded('latestAssessment') ? $this->latestAssessment : null;

        return [
            'id' => $this->id,
            'pin' => $this->pin,
            'arpNumber' => $this->arp_number ?? '',
            'taxpayerId' => $this->taxpayer_id,
            'declaredOwnerName' => $this->declared_owner_name,
            'propertyKind' => $this->property_kind ?? 'Land',
            'barangay' => $this->barangay,
            'street' => $this->street ?? '',
            'sitioPurok' => $this->sitio_purok ?? '',
            'municipality' => $this->municipality ?? 'Magarao',
            'province' => $this->province ?? 'Camarines Sur',
            'zip' => $this->zip ?? '4403',
            'titleType' => $this->title_type ?? '',
            'titleNumber' => $this->title_number ?? '',
            'titleDate' => $this->title_date?->format('Y-m-d') ?? '',
            'surveyNumber' => $this->survey_number ?? '',
            'cadastralLotNo' => $this->cadastral_lot_no ?? '',
            'blockNo' => $this->block_no ?? '',
            'declaredClassification' => $this->declared_classification,
            'declaredActualUse' => $this->declared_actual_use ?? '',
            'declaredMarketValue' => $this->declared_market_value !== null ? (float) $this->declared_market_value : null,
            'propertyDescription' => $this->property_description ?? '',
            'totalArea' => (float) $this->total_area,
            'areaUnit' => $this->area_unit ?? 'sq.m',
            'totalAreaSqm' => ($this->area_unit ?? 'sq.m') === 'hectares'
                ? round(((float) $this->total_area) * 10000, 2)
                : round((float) $this->total_area, 2),
            'northBoundary' => $this->north_boundary,
            'southBoundary' => $this->south_boundary,
            'eastBoundary' => $this->east_boundary,
            'westBoundary' => $this->west_boundary,
            'recordStatus' => $this->record_status instanceof \BackedEnum ? $this->record_status->value : $this->record_status,
            'taxabilityStatus' => $this->taxability_status ?? 'Taxable',
            'exemptionClaimStatus' => $this->exemption_claim_status instanceof \BackedEnum
                ? $this->exemption_claim_status->value
                : ($this->exemption_claim_status ?? 'None'),
            'originApplicationId' => $this->origin_application_id,
            'originIntakeRef' => $originApp?->intake_ref,
            'approvedByName' => $approver?->full_name,
            'activatedAt' => $this->activated_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'taxpayer' => $taxpayer ? new TaxpayerResource($taxpayer) : null,
            'latestAssessment' => $latestAssessment ? [
                'id' => $latestAssessment->id,
                'status' => $latestAssessment->status,
                'taxabilityStatus' => $latestAssessment->taxability_status,
                'totalMarketValue' => (float) $latestAssessment->total_market_value,
                'totalAssessedValue' => (float) $latestAssessment->total_assessed_value,
                'tdNumber' => $latestAssessment->relationLoaded('taxDeclaration')
                    ? $latestAssessment->taxDeclaration?->td_number
                    : null,
            ] : null,
        ];
    }
}
