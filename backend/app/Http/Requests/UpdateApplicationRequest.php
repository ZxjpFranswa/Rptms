<?php

namespace App\Http\Requests;

use App\Constants\DocumentTypes;
use App\Constants\MagaraoBarangays;
use App\Rules\ValidPhilippineContact;
use App\Rules\ValidPinFormat;
use App\Rules\ValidTinFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $allowedBarangays = array_merge(
            MagaraoBarangays::LIST,
            array_keys(MagaraoBarangays::LEGACY_MAP),
        );

        return [
            'taxpayerId' => ['nullable', 'uuid', 'exists:taxpayers,id'],
            'taxpayerName' => ['nullable', 'string', 'max:255'],
            'propertyType' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_TYPES)],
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
            'taxpayer.address' => ['nullable', 'string', 'max:500'],
            'taxpayer.contact' => ['nullable', 'string', 'max:50', new ValidPhilippineContact()],
            'taxpayer.email' => ['nullable', 'email', 'max:255'],

            'property' => ['nullable', 'array'],
            'property.pin' => ['nullable', 'string', 'max:60', new ValidPinFormat()],
            'property.arpNumber' => ['nullable', 'string', 'max:60'],
            'property.titleType' => ['nullable', 'string', Rule::in(DocumentTypes::TITLE_TYPES)],
            'property.titleNumber' => ['nullable', 'string', 'max:120'],
            'property.titleDate' => ['nullable', 'date', 'before_or_equal:today'],
            'property.propertyKind' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_KINDS)],
            'property.landClassification' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_TYPES)],
            'property.actualUse' => ['nullable', 'string', 'max:150'],
            'property.declaredMarketValue' => ['nullable', 'numeric', 'gt:0', 'max:999999999999.99'],
            'property.propertyDescription' => ['nullable', 'string', 'max:2000'],
            'property.totalArea' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'property.areaUnit' => ['nullable', 'string', Rule::in(['sq.m', 'hectares'])],
            'property.surveyNumber' => ['nullable', 'string', 'max:120'],
            'property.cadastralLotNo' => ['nullable', 'string', 'max:100'],
            'property.blockNo' => ['nullable', 'string', 'max:100'],
            'property.hasSourceConflict' => ['sometimes', 'boolean'],
            'property.sourceConflictNotes' => ['nullable', 'string', 'max:2000'],

            'location' => ['nullable', 'array'],
            'location.street' => ['nullable', 'string', 'max:255'],
            'location.sitioPurok' => ['nullable', 'string', 'max:255'],
            'location.barangay' => ['nullable', 'string', Rule::in($allowedBarangays)],
            'location.municipality' => ['nullable', 'string', 'max:120'],
            'location.province' => ['nullable', 'string', 'max:120'],
            'location.zip' => ['nullable', 'string', 'max:20'],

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
}
