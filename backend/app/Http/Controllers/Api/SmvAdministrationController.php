<?php

namespace App\Http\Controllers\Api;

use App\Constants\MagaraoBarangays;
use App\Http\Controllers\Controller;
use App\Models\AssessmentLevelRule;
use App\Models\BuildingSmvRate;
use App\Models\PlantSmvRate;
use App\Models\SmvModifierRule;
use App\Models\SmvUnitValue;
use App\Services\AppraisalCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SmvAdministrationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'land' => SmvUnitValue::query()
                ->orderBy('barangay')
                ->orderBy('classification')
                ->orderBy('sub_classification')
                ->orderByDesc('revision_year')
                ->get(['id', 'barangay', 'classification', 'sub_classification', 'unit_value', 'revision_year']),
            'buildings' => BuildingSmvRate::query()->orderBy('structural_type')->get(),
            'plants' => PlantSmvRate::query()->orderBy('species')->orderBy('min_age')->get(),
            'plant_bearing_addon' => AppraisalCalculationService::getPlantBearingAddon(),
            'assessment_levels' => AssessmentLevelRule::query()
                ->orderBy('item_type')
                ->orderBy('actual_use')
                ->orderBy('minimum_market_value')
                ->get(),
            'modifiers' => SmvModifierRule::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function storeLand(Request $request): JsonResponse
    {
        $data = $this->validateLand($request);
        $this->ensureLandKeyAvailable($data);

        return response()->json(SmvUnitValue::create($data), 201);
    }

    public function updateLand(Request $request, string $id): JsonResponse
    {
        $rate = SmvUnitValue::findOrFail($id);
        $data = $this->validateLand($request);
        $this->ensureLandKeyAvailable($data, $rate->id);
        $rate->update($data);

        return response()->json($rate->fresh());
    }

    public function deleteLand(string $id): JsonResponse
    {
        SmvUnitValue::findOrFail($id)->delete();

        return response()->json(['message' => 'Land SMV rate deleted.']);
    }

    public function storeBuilding(Request $request): JsonResponse
    {
        $data = $this->validateBuilding($request);

        return response()->json(BuildingSmvRate::create($data), 201);
    }

    public function updateBuilding(Request $request, string $id): JsonResponse
    {
        $rate = BuildingSmvRate::findOrFail($id);
        $data = $this->validateBuilding($request, $rate->id);
        $rate->update($data);

        return response()->json($rate->fresh());
    }

    public function deleteBuilding(string $id): JsonResponse
    {
        BuildingSmvRate::findOrFail($id)->delete();

        return response()->json(['message' => 'Building SMV rate deleted.']);
    }

    public function storePlant(Request $request): JsonResponse
    {
        $data = $this->validatePlant($request);

        return response()->json(PlantSmvRate::create($data), 201);
    }

    public function updatePlant(Request $request, string $id): JsonResponse
    {
        $rate = PlantSmvRate::findOrFail($id);
        $data = $this->validatePlant($request, $rate->id);
        $rate->update($data);

        return response()->json($rate->fresh());
    }

    public function deletePlant(string $id): JsonResponse
    {
        PlantSmvRate::findOrFail($id)->delete();

        return response()->json(['message' => 'Plant SMV rate deleted.']);
    }

    public function updatePlantBearingAddon(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bearing_addon' => ['required', 'numeric', 'min:0'],
        ]);

        $saved = AppraisalCalculationService::setPlantBearingAddon((float) $data['bearing_addon']);

        return response()->json(['bearing_addon' => $saved]);
    }

    public function storeAssessmentLevel(Request $request): JsonResponse
    {
        $data = $this->validateAssessmentLevel($request);

        return response()->json(AssessmentLevelRule::create($data), 201);
    }

    public function updateAssessmentLevel(Request $request, string $id): JsonResponse
    {
        $rule = AssessmentLevelRule::findOrFail($id);
        $rule->update($this->validateAssessmentLevel($request));

        return response()->json($rule->fresh());
    }

    public function deleteAssessmentLevel(string $id): JsonResponse
    {
        AssessmentLevelRule::findOrFail($id)->delete();

        return response()->json(['message' => 'Assessment level rule deleted.']);
    }

    public function storeModifier(Request $request): JsonResponse
    {
        $data = $this->validateModifier($request);

        return response()->json(SmvModifierRule::create($data), 201);
    }

    public function updateModifier(Request $request, string $id): JsonResponse
    {
        $modifier = SmvModifierRule::findOrFail($id);
        $data = $this->validateModifier($request, $modifier->id);
        $modifier->update($data);

        return response()->json($modifier->fresh());
    }

    public function deleteModifier(string $id): JsonResponse
    {
        $modifier = SmvModifierRule::findOrFail($id);
        if ($modifier->key === 'manual_adjustment') {
            throw ValidationException::withMessages([
                'key' => 'The manual adjustment rule is required by the appraisal workflow and cannot be deleted.',
            ]);
        }
        $modifier->delete();

        return response()->json(['message' => 'Modifier rule deleted.']);
    }

    private function validateLand(Request $request): array
    {
        $data = $request->validate([
            'barangay' => ['required', 'string', 'max:255', Rule::in(MagaraoBarangays::LIST)],
            'classification' => ['required', 'string', 'max:100'],
            'sub_classification' => ['required', 'string', 'max:150'],
            'unit_value' => ['required', 'numeric', 'min:0'],
            'revision_year' => ['required', 'integer', 'min:1900', 'max:2200'],
        ]);
        $data['actual_use'] = '';

        return $data;
    }

    private function ensureLandKeyAvailable(array $data, ?string $ignoreId = null): void
    {
        $query = SmvUnitValue::query()
            ->where('barangay', $data['barangay'])
            ->where('classification', $data['classification'])
            ->where('sub_classification', $data['sub_classification'])
            ->where('revision_year', $data['revision_year']);
        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages([
                'sub_classification' => 'A rate already exists for this barangay, classification, sub-classification, and revision year.',
            ]);
        }
    }

    private function validateBuilding(Request $request, ?string $ignoreId = null): array
    {
        $data = $request->validate([
            'structural_type' => ['required', 'string', 'max:255', Rule::unique('smv_building_rates', 'structural_type')->ignore($ignoreId)],
            'unit_value' => ['required', 'numeric', 'min:0'],
            'annual_depreciation_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'maximum_depreciation_pct' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        if ((float) $data['annual_depreciation_pct'] > (float) $data['maximum_depreciation_pct']) {
            throw ValidationException::withMessages([
                'maximum_depreciation_pct' => 'The maximum depreciation cap must be at least the annual depreciation rate.',
            ]);
        }

        return $data;
    }

    private function validatePlant(Request $request, ?string $ignoreId = null): array
    {
        $data = $request->validate([
            'species' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:50'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'min_age' => ['required', 'integer', 'min:0', 'max:65535'],
            'max_age' => ['required', 'integer', 'gt:min_age', 'max:65535'],
            'bearing_status' => ['required', Rule::in(['Bearing', 'Non-bearing', 'N/A'])],
            'unit_value' => ['required', 'numeric', 'min:0'],
        ]);
        $data['species'] = trim($data['species']);
        $data['quantity'] = (int) ($data['quantity'] ?? 1);
        $data['description'] = $data['description'] ?? '';
        $data['unit'] = ($data['unit'] ?? null) ?: 'tree';

        $existingRates = PlantSmvRate::query()
            ->whereRaw('LOWER(species) = ?', [strtolower($data['species'])])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get(['id', 'species', 'min_age', 'max_age']);

        foreach ($existingRates as $existing) {
            if ((int) $existing->min_age === (int) $data['min_age'] && (int) $existing->max_age === (int) $data['max_age']) {
                throw ValidationException::withMessages([
                    'min_age' => "A plant rate already exists for {$data['species']} in the {$data['min_age']}-{$data['max_age']} age bracket.",
                ]);
            }

            if ((int) $existing->min_age < (int) $data['max_age'] && (int) $data['min_age'] < (int) $existing->max_age) {
                throw ValidationException::withMessages([
                    'min_age' => "Age bracket {$data['min_age']}-{$data['max_age']} overlaps with existing bracket {$existing->min_age}-{$existing->max_age} for {$data['species']}.",
                ]);
            }
        }

        return $data;
    }

    private function validateAssessmentLevel(Request $request): array
    {
        $data = $request->validate([
            'item_type' => ['required', 'string', 'max:50'],
            'actual_use' => ['required', 'string', 'max:150'],
            'minimum_market_value' => ['nullable', 'numeric', 'min:0'],
            'maximum_market_value' => ['nullable', 'numeric', 'min:0'],
            'assessment_level_pct' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        $data['minimum_market_value'] ??= null;
        $data['maximum_market_value'] ??= null;
        if (
            $data['minimum_market_value'] !== null
            && $data['maximum_market_value'] !== null
            && (float) $data['minimum_market_value'] > (float) $data['maximum_market_value']
        ) {
            throw ValidationException::withMessages([
                'maximum_market_value' => 'Maximum market value must be greater than or equal to the minimum.',
            ]);
        }
        $this->ensureAssessmentLevelRangeAvailable($data, $request->route('id'));

        return $data;
    }

    private function ensureAssessmentLevelRangeAvailable(array $data, ?string $ignoreId = null): void
    {
        $rules = AssessmentLevelRule::query()
            ->where('item_type', $data['item_type'])
            ->where('actual_use', $data['actual_use']);
        if ($ignoreId) {
            $rules->where('id', '!=', $ignoreId);
        }

        foreach ($rules->get(['id', 'minimum_market_value', 'maximum_market_value']) as $rule) {
            $overlapsMinimum = $data['maximum_market_value'] === null
                || $rule->minimum_market_value === null
                || (float) $rule->minimum_market_value <= (float) $data['maximum_market_value'];
            $overlapsMaximum = $data['minimum_market_value'] === null
                || $rule->maximum_market_value === null
                || (float) $rule->maximum_market_value >= (float) $data['minimum_market_value'];

            if ($overlapsMinimum && $overlapsMaximum) {
                throw ValidationException::withMessages([
                    'minimum_market_value' => 'This Actual Use has an overlapping market value range.',
                ]);
            }
        }
    }

    private function validateModifier(Request $request, ?string $ignoreId = null): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:150'],
            'group_name' => ['required', 'string', 'max:100'],
            'min_pct' => ['required', 'numeric', 'min:-100', 'max:100'],
            'max_pct' => ['required', 'numeric', 'min:-100', 'max:100'],
            'default_pct' => ['required', 'numeric', 'min:-100', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['required', 'boolean'],
        ]);
        if ($ignoreId) {
            $data['key'] = SmvModifierRule::query()->whereKey($ignoreId)->value('key');
        } else {
            $key = Str::slug($data['label'], '_');
            if ($key === '') {
                throw ValidationException::withMessages([
                    'label' => 'Enter a label containing letters or numbers so a key can be generated.',
                ]);
            }
            if (!preg_match('/^[a-z]/', $key)) {
                $key = 'modifier_'.$key;
            }
            $key = rtrim(substr($key, 0, 80), '_');
            if (SmvModifierRule::query()->where('key', $key)->exists()) {
                throw ValidationException::withMessages([
                    'label' => 'This label generates a key that is already in use. Choose a different label.',
                ]);
            }
            $data['key'] = $key;
        }
        if (
            (float) $data['min_pct'] > (float) $data['max_pct']
            || (float) $data['default_pct'] < (float) $data['min_pct']
            || (float) $data['default_pct'] > (float) $data['max_pct']
        ) {
            throw ValidationException::withMessages([
                'default_pct' => 'Set a minimum, maximum, and default percentage where the default is inside the allowed range.',
            ]);
        }
        $data['sort_order'] ??= 0;

        return $data;
    }
}
