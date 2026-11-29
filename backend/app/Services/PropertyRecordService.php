<?php

namespace App\Services;

use App\Enums\ExemptionClaimStatus;
use App\Enums\PropertyRecordStatus;
use App\Models\Application;
use App\Models\Property;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PropertyRecordService
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    /**
     * Establish (or update) the official Property Master Record upon Assessor approval
     * of a New Property Registration application.
     *
     * Per BLGF & RA 7160 rules, registration NEVER automatically grants tax exemption:
     * taxability_status initializes to 'Taxable' until officially determined in Appraisal & Assessment.
     */
    public function establishFromApprovedApplication(
        Application $application,
        User $assessor,
        string $resolvedPin,
        ?string $resolvedArp = null,
    ): Property {
        $application->loadMissing(['taxpayer', 'propertyDetail', 'location', 'technicalData']);

        $normalizedPin = strtolower(trim($resolvedPin));
        $conflict = Property::query()
            ->whereRaw('LOWER(TRIM(pin)) = ?', [$normalizedPin])
            ->where('record_status', '!=', PropertyRecordStatus::Retired->value)
            ->when($application->property_id, fn ($q) => $q->where('id', '!=', $application->property_id))
            ->lockForUpdate()
            ->first();

        if ($conflict) {
            throw ValidationException::withMessages([
                'pin' => "PIN {$resolvedPin} is already assigned to Property Master Record {$conflict->pin} ({$conflict->declared_owner_name}).",
            ]);
        }

        $detail = $application->propertyDetail;
        $location = $application->location;
        $technical = $application->technicalData;

        $claimStatus = $application->tax_exempt
            ? ExemptionClaimStatus::VerifiedClaim
            : ExemptionClaimStatus::None;

        $attributes = [
            'pin' => trim($resolvedPin),
            'arp_number' => ($resolvedArp !== null && trim($resolvedArp) !== '')
                ? trim($resolvedArp)
                : ($detail?->arp_number ?: null),
            'taxpayer_id' => $application->taxpayer_id,
            'declared_owner_name' => $application->taxpayer_name ?: 'Registered Owner',
            'property_kind' => $detail?->property_kind ?: 'Land',
            'barangay' => ($location?->barangay ?: $application->barangay) ?: 'Bell (Poblacion)',
            'street' => $location?->street ?: null,
            'sitio_purok' => $location?->sitio_purok ?: null,
            'municipality' => $location?->municipality ?: 'Magarao',
            'province' => $location?->province ?: 'Camarines Sur',
            'zip' => $location?->zip ?: '4403',
            'title_type' => $detail?->title_type ?: null,
            'title_number' => $detail?->title_number ?: null,
            'title_date' => $detail?->title_date ?: null,
            'survey_number' => $detail?->survey_number ?: null,
            'cadastral_lot_no' => $detail?->cadastral_lot_no ?: null,
            'block_no' => $detail?->block_no ?: null,
            'declared_classification' => $detail?->land_classification ?: ($application->property_type ?: 'Residential'),
            'declared_actual_use' => ($detail && trim((string) $detail->actual_use) !== '') ? $detail->actual_use : null,
            'declared_market_value' => $detail?->declared_market_value,
            'property_description' => $detail?->property_description,
            'total_area' => (float) ($detail?->total_area ?? 0),
            'area_unit' => $detail?->area_unit ?: 'sq.m',
            'north_boundary' => $technical?->north_boundary ?: null,
            'south_boundary' => $technical?->south_boundary ?: null,
            'east_boundary' => $technical?->east_boundary ?: null,
            'west_boundary' => $technical?->west_boundary ?: null,
            'record_status' => PropertyRecordStatus::Active,
            'taxability_status' => 'Taxable',
            'exemption_claim_status' => $claimStatus,
            'origin_application_id' => $application->id,
            'approved_by' => $assessor->id,
            'activated_at' => now(),
        ];

        $property = $application->property_id
            ? Property::query()->find($application->property_id)
            : null;

        if ($property) {
            $property->fill($attributes);
            $property->save();
        } else {
            $property = Property::create($attributes);
        }

        $application->property_id = $property->id;
        $application->exemption_claim_status = $claimStatus;
        $application->save();

        $this->audit->log(
            $assessor,
            'Established Property Master Record',
            $application->intake_ref,
            "PIN {$property->pin} ({$property->declared_owner_name}, {$property->barangay})",
            entityType: 'Property',
            entityId: $property->id,
            entityRef: $property->pin,
            newValues: [
                'pin' => $property->pin,
                'arp_number' => $property->arp_number,
                'record_status' => $property->record_status->value,
                'taxability_status' => $property->taxability_status,
                'exemption_claim_status' => $property->exemption_claim_status->value,
                'origin_application_id' => $application->id,
            ],
        );

        return $property->fresh();
    }
}
