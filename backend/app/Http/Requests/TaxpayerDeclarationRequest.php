<?php

namespace App\Http\Requests;

use App\Constants\DocumentTypes;
use App\Constants\MagaraoBarangays;
use App\Models\Taxpayer;
use App\Rules\ValidPhilippineContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxpayerDeclarationRequest extends FormRequest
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
            'taxExempt' => ['sometimes', 'boolean'],
            'exemptionNotes' => ['nullable', 'string', 'max:2000'],
            'isOwnerDeclarant' => ['sometimes', 'boolean'],
            'declarantCapacity' => ['nullable', 'string', Rule::in(DocumentTypes::DECLARANT_CAPACITIES)],
            'declarantName' => ['nullable', 'string', 'max:255'],
            'declarantAddress' => ['nullable', 'string', 'max:500'],
            'declarantContact' => ['nullable', 'string', 'max:50', new ValidPhilippineContact()],

            // Property & Legal Details (internal PIN/ARP/source-conflict intentionally excluded)
            'property' => ['nullable', 'array'],
            'property.titleType' => ['nullable', 'string', Rule::in(DocumentTypes::TITLE_TYPES)],
            'property.titleNumber' => ['nullable', 'string', 'max:120'],
            'property.titleDate' => ['nullable', 'date', 'before_or_equal:today'],
            'property.propertyKind' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_KINDS)],
            'property.landClassification' => ['nullable', 'string', Rule::in(DocumentTypes::PROPERTY_TYPES)],
            'property.actualUse' => ['nullable', 'string', 'max:150'],
            'property.propertyDescription' => ['nullable', 'string', 'max:2000'],
            'property.totalArea' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'property.areaUnit' => ['nullable', 'string', Rule::in(['sq.m', 'hectares'])],
            'property.surveyNumber' => ['nullable', 'string', 'max:120'],
            'property.cadastralLotNo' => ['nullable', 'string', 'max:100'],
            'property.blockNo' => ['nullable', 'string', 'max:100'],

            // Location
            'location' => ['nullable', 'array'],
            'location.street' => ['nullable', 'string', 'max:255'],
            'location.sitioPurok' => ['nullable', 'string', 'max:255'],
            'location.barangay' => ['nullable', 'string', Rule::in($allowedBarangays)],
            'location.municipality' => ['nullable', 'string', 'max:120'],
            'location.province' => ['nullable', 'string', 'max:120'],
            'location.zip' => ['nullable', 'string', 'max:20'],

            // Taxpayer-facing Technical Data (boundaries + optional building summary only;
            // internal mapping/ocular/verification fields intentionally excluded)
            'technical' => ['nullable', 'array'],
            'technical.northBoundary' => ['nullable', 'string', 'max:255'],
            'technical.southBoundary' => ['nullable', 'string', 'max:255'],
            'technical.eastBoundary' => ['nullable', 'string', 'max:255'],
            'technical.westBoundary' => ['nullable', 'string', 'max:255'],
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
        ];
    }

    /**
     * Build a strictly sanitized payload bound to the authenticated verified taxpayer.
     * Strips any attempt to inject internal assessor/clerk fields.
     */
    public function sanitizedForTaxpayer(Taxpayer $taxpayer): array
    {
        $data = $this->validated();

        $property = $data['property'] ?? [];
        $titleType = $property['titleType'] ?? null;
        if (is_string($titleType) && strcasecmp(trim($titleType), 'Untitled') === 0) {
            $property['titleNumber'] = null;
            $property['titleDate'] = null;
        }
        $propertyKind = $property['propertyKind'] ?? null;

        $technical = $data['technical'] ?? [];
        if (is_string($propertyKind) && strcasecmp(trim($propertyKind), 'Land') === 0) {
            $technical['buildingType'] = null;
            $technical['buildingClassification'] = null;
            $technical['buildingActualUse'] = null;
            $technical['floors'] = null;
            $technical['buildingArea'] = null;
            $technical['yearBuilt'] = null;
            $technical['buildings'] = [];
            $technical['declaredBuildingCount'] = 0;
        }

        $location = $data['location'] ?? [];
        if (! empty($location)) {
            $location['municipality'] = 'Magarao';
            $location['province'] = 'Camarines Sur';
            $location['zip'] = '4403';
        }

        $payload = [
            'taxpayerId' => $taxpayer->id,
        ];

        $landClass = trim((string) ($property['landClassification'] ?? ''));
        if ($landClass !== '') {
            $payload['propertyType'] = $landClass;
        } elseif ($this->isMethod('POST')) {
            $payload['propertyType'] = 'Residential';
        }

        if (array_key_exists('barangay', $location)) {
            $payload['barangay'] = $location['barangay'];
        }

        foreach ([
            'taxExempt',
            'exemptionNotes',
            'isOwnerDeclarant',
            'declarantCapacity',
            'declarantName',
            'declarantAddress',
            'declarantContact',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                $payload[$key] = $data[$key];
            }
        }

        if (! empty($property)) {
            $payload['property'] = $property;
        }
        if (! empty($location)) {
            $payload['location'] = $location;
        }
        if (! empty($technical)) {
            $payload['technical'] = $technical;
        }

        return $payload;
    }
}
