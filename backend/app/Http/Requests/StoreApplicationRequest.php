<?php

namespace App\Http\Requests;

use App\Constants\DocumentTypes;
use App\Constants\MagaraoBarangays;
use App\Models\Taxpayer;
use App\Rules\ValidPhilippineContact;
use App\Rules\ValidPinFormat;
use App\Rules\ValidTinFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $asDraft = (bool) $this->input('asDraft', false);
        $req = $asDraft ? 'nullable' : 'required';
        $reqTaxpayer = ($asDraft || $this->filled('taxpayerId')) ? 'nullable' : 'required';

        $allowedBarangays = array_merge(
            MagaraoBarangays::LIST,
            array_keys(MagaraoBarangays::LEGACY_MAP),
        );

        return [
            'asDraft' => ['sometimes', 'boolean'],
            'taxpayerId' => ['nullable', 'uuid', 'exists:taxpayers,id'],
            'taxpayerName' => ['nullable', 'string', 'max:255'],
            'propertyType' => [$req, 'string', Rule::in(DocumentTypes::PROPERTY_TYPES)],
            'barangay' => ['nullable', 'string', Rule::in($allowedBarangays)],
            'taxExempt' => ['sometimes', 'boolean'],
            'exemptionNotes' => ['nullable', 'string', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'isOwnerDeclarant' => ['sometimes', 'boolean'],
            'declarantCapacity' => ['nullable', 'string', Rule::in(DocumentTypes::DECLARANT_CAPACITIES)],
            'declarantName' => ['nullable', 'string', 'max:255'],
            'declarantAddress' => ['nullable', 'string', 'max:500'],
            'declarantContact' => ['nullable', 'string', 'max:50', new ValidPhilippineContact()],
            'representativeName' => ['nullable', 'string', 'max:255'],
            'representativeContact' => ['nullable', 'string', 'max:50', new ValidPhilippineContact()],
            'swornStatementNo' => ['nullable', 'string', 'max:100'],
            'swornStatementDate' => ['nullable', 'date', 'before_or_equal:today'],
            'priorRecordSearchConfirmed' => ['sometimes', 'boolean'],

            // Taxpayer / Owner
            'taxpayer' => ['nullable', 'array'],
            'taxpayer.ownerType' => ['nullable', 'string', Rule::in(DocumentTypes::OWNER_TYPES)],
            'taxpayer.corporateName' => ['nullable', 'string', 'max:255'],
            'taxpayer.lastName' => ['nullable', 'string', 'max:120'],
            'taxpayer.firstName' => ['nullable', 'string', 'max:120'],
            'taxpayer.middleName' => ['nullable', 'string', 'max:120'],
            'taxpayer.suffix' => ['nullable', 'string', 'max:20'],
            'taxpayer.citizenship' => ['nullable', 'string', 'max:80'],
            'taxpayer.civilStatus' => ['nullable', 'string', 'max:40'],
            'taxpayer.tin' => ['nullable', 'string', 'max:30', new ValidTinFormat()],
            'taxpayer.address' => [$reqTaxpayer, 'string', 'max:500'],
            'taxpayer.contact' => [$reqTaxpayer, 'string', 'max:50', new ValidPhilippineContact()],
            'taxpayer.email' => ['nullable', 'email', 'max:255'],

            // Property & Legal Details
            'property' => ['nullable', 'array'],
            'property.pin' => ['nullable', 'string', 'max:60', new ValidPinFormat()],
            'property.arpNumber' => ['nullable', 'string', 'max:60'],
            'property.titleType' => ['nullable', 'string', Rule::in(DocumentTypes::TITLE_TYPES)],
            'property.titleNumber' => ['nullable', 'string', 'max:120'],
            'property.titleDate' => ['nullable', 'date', 'before_or_equal:today'],
            'property.propertyKind' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_KINDS)],
            'property.landClassification' => [$req, 'string', Rule::in(DocumentTypes::PROPERTY_TYPES)],
            'property.actualUse' => ['nullable', 'string', 'max:150'],
            'property.declaredMarketValue' => ['nullable', 'numeric', 'gt:0', 'max:999999999999.99'],
            'property.propertyDescription' => ['nullable', 'string', 'max:2000'],
            'property.totalArea' => [$req, 'numeric', $asDraft ? 'min:0' : 'gt:0', 'max:999999999'],
            'property.areaUnit' => ['nullable', 'string', Rule::in(['sq.m', 'hectares'])],
            'property.surveyNumber' => ['nullable', 'string', 'max:120'],
            'property.cadastralLotNo' => ['nullable', 'string', 'max:100'],
            'property.blockNo' => ['nullable', 'string', 'max:100'],
            'property.hasSourceConflict' => ['sometimes', 'boolean'],
            'property.sourceConflictNotes' => ['nullable', 'string', 'max:2000'],

            // Location
            'location' => ['nullable', 'array'],
            'location.street' => ['nullable', 'string', 'max:255'],
            'location.sitioPurok' => ['nullable', 'string', 'max:255'],
            'location.barangay' => [$req, 'string', Rule::in($allowedBarangays)],
            'location.municipality' => [$req, 'string', 'max:120'],
            'location.province' => [$req, 'string', 'max:120'],
            'location.zip' => ['nullable', 'string', 'max:20'],

            // Technical Data
            'technical' => ['nullable', 'array'],
            'technical.northBoundary' => ['nullable', 'string', 'max:255'],
            'technical.southBoundary' => ['nullable', 'string', 'max:255'],
            'technical.eastBoundary' => ['nullable', 'string', 'max:255'],
            'technical.westBoundary' => ['nullable', 'string', 'max:255'],
            'technical.areaMeasurement' => ['nullable', 'string', 'max:100'],
            'technical.surveyReference' => ['nullable', 'string', 'max:120'],
            'technical.buildingType' => ['nullable', 'string', 'max:120'],
            'technical.buildingClassification' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_TYPES)],
            'technical.buildingActualUse' => ['nullable', 'string', 'max:150'],
            'technical.floors' => ['nullable', 'integer', 'min:1', 'max:200'],
            'technical.buildingArea' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'technical.yearBuilt' => ['nullable', 'integer', 'min:1800', 'max:'.((int) date('Y'))],
            'technical.buildings' => ['nullable', 'array', 'max:50'],
            'technical.buildings.*.classification' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_TYPES)],
            'technical.buildings.*.actualUse' => ['nullable', 'string', 'max:150'],
            'technical.buildings.*.structuralType' => ['nullable', 'string', 'max:120'],
            'technical.buildings.*.floors' => ['nullable', 'integer', 'min:1', 'max:200'],
            'technical.buildings.*.buildingArea' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'technical.buildings.*.yearBuilt' => ['nullable', 'integer', 'min:1800', 'max:'.((int) date('Y'))],
            'technical.declaredBuildingCount' => ['nullable', 'integer', 'min:0', 'max:50'],
            'technical.plantsTrees' => ['nullable', 'array', 'max:50'],
            'technical.plantsTrees.*.plantKind' => ['required', 'string', 'max:120'],
            'technical.plantsTrees.*.customPlantKind' => ['nullable', 'string', 'max:120'],
            'technical.plantsTrees.*.ageBracket' => ['required', 'string', 'max:40'],
            'technical.plantsTrees.*.bearingStatus' => ['required', 'string', Rule::in(['Bearing', 'Non-bearing', 'N/A'])],
            'technical.plantsTrees.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'technical.declaredPlantsTreesCount' => ['nullable', 'integer', 'min:0', 'max:50'],
            'technical.mappingReference' => ['nullable', 'string', 'max:120'],
            'technical.ocularInspectionDate' => ['nullable', 'date', 'before_or_equal:today'],
            'technical.technicalVerificationNotes' => ['nullable', 'string', 'max:2000'],
            'technical.boundariesVerified' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ((bool) $this->input('asDraft', false)) {
                return;
            }

            if (! (bool) $this->input('priorRecordSearchConfirmed', false)) {
                $v->errors()->add('priorRecordSearchConfirmed', 'Please confirm that prior Property Registry and pending application records were checked.');
            }

            $ownerType = 'Individual';
            if ($this->filled('taxpayerId')) {
                $ownerType = (string) (Taxpayer::query()->where('id', $this->input('taxpayerId'))->value('owner_type') ?: 'Individual');
            } else {
                $ownerType = (string) ($this->input('taxpayer.ownerType', 'Individual') ?: 'Individual');
                if ($ownerType === 'Individual') {
                    if (trim((string) $this->input('taxpayer.lastName', '')) === '') {
                        $v->errors()->add('taxpayer.lastName', 'Owner last name is required.');
                    }
                    if (trim((string) $this->input('taxpayer.firstName', '')) === '') {
                        $v->errors()->add('taxpayer.firstName', 'Owner first name is required.');
                    }
                } else {
                    if (trim((string) $this->input('taxpayer.corporateName', '')) === '') {
                        $v->errors()->add('taxpayer.corporateName', 'Organization / entity name is required for non-individual owners.');
                    }
                }
            }

            $isOwnerDeclarant = $this->has('isOwnerDeclarant')
                ? (bool) $this->input('isOwnerDeclarant')
                : trim((string) $this->input('representativeName', '')) === '';

            if ($ownerType !== 'Individual' && $isOwnerDeclarant) {
                $v->errors()->add('isOwnerDeclarant', "Non-individual owners ({$ownerType}) must file through an authorized natural-person declarant.");
            }

            if (! $isOwnerDeclarant) {
                $dName = trim((string) ($this->input('declarantName') ?? $this->input('representativeName', '')));
                $dContact = trim((string) ($this->input('declarantContact') ?? $this->input('representativeContact', '')));
                $dAddress = trim((string) $this->input('declarantAddress', ''));

                if ($dName === '') {
                    $v->errors()->add('declarantName', 'Declarant / representative full name is required when filing on behalf of the owner.');
                }
                if ($dAddress === '') {
                    $v->errors()->add('declarantAddress', 'Declarant / representative address is required when filing on behalf of the owner.');
                }
                if ($dContact === '') {
                    $v->errors()->add('declarantContact', 'Declarant / representative contact number is required when filing on behalf of the owner.');
                }
            }

            $titleType = trim((string) $this->input('property.titleType', ''));
            if ($titleType !== '' && strcasecmp($titleType, 'Untitled') !== 0 && trim((string) $this->input('property.titleNumber', '')) === '') {
                $v->errors()->add('property.titleNumber', "Title / Patent Number is required for {$titleType} properties.");
            }

            $street = trim((string) $this->input('location.street', ''));
            $sitio = trim((string) $this->input('location.sitioPurok', ''));
            if ($street === '' && $sitio === '') {
                $v->errors()->add('location.street', 'Provide either a Street Address or a Sitio / Purok.');
            }

            foreach (['northBoundary' => 'North', 'southBoundary' => 'South', 'eastBoundary' => 'East', 'westBoundary' => 'West'] as $field => $label) {
                if (trim((string) $this->input("technical.{$field}", '')) === '') {
                    $v->errors()->add("technical.{$field}", "{$label} adjoining boundary is required.");
                }
            }

            if (trim((string) $this->input('technical.mappingReference', '')) === '') {
                $v->errors()->add('technical.mappingReference', 'Tax Map / TMCR Section Reference is required.');
            }
            if (trim((string) $this->input('technical.ocularInspectionDate', '')) === '') {
                $v->errors()->add('technical.ocularInspectionDate', 'Ocular Inspection Date is required.');
            }
            if (! (bool) $this->input('technical.boundariesVerified', false)) {
                $v->errors()->add('technical.boundariesVerified', 'Please confirm that parcel boundaries, actual land use, and improvements were verified against the Tax Map / ocular inspection.');
            }

            if ((bool) $this->input('taxExempt', false) && trim((string) $this->input('exemptionNotes', '')) === '') {
                $v->errors()->add('exemptionNotes', 'Exemption claim legal basis and notes are required when claiming tax exemption.');
            }

            if ((bool) $this->input('property.hasSourceConflict', false) && trim((string) $this->input('property.sourceConflictNotes', '')) === '') {
                $v->errors()->add('property.sourceConflictNotes', 'Describe the source-document discrepancy when flagging a source conflict.');
            }
        });
    }
}
