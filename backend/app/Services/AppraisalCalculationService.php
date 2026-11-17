<?php

namespace App\Services;

use App\Models\SmvUnitValue;
use App\Models\AssessmentLevelRule;
use App\Models\BuildingSmvRate;
use App\Models\PlantSmvRate;
use App\Models\SmvModifierRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class AppraisalCalculationService
{
    /**
     * Official schedule of base market values for Plants and Trees based on age brackets.
     */
    public static function getPlantSchedule(): array
    {
        $rates = PlantSmvRate::query()->orderBy('species')->orderBy('min_age')->get();
        if ($rates->isEmpty()) {
            return [];
        }

        $schedule = [];
        foreach ($rates as $rate) {
            $schedule[$rate->species] ??= [
                'species' => $rate->species,
                'description' => $rate->description,
                'unit' => $rate->unit,
                'brackets' => [],
            ];
            $schedule[$rate->species]['brackets'][] = [
                'min_age' => (int) $rate->min_age,
                'max_age' => (int) $rate->max_age,
                'age_bracket' => "{$rate->min_age}-{$rate->max_age} years",
                'unit_value' => (float) $rate->unit_value,
                'bearing_status' => $rate->bearing_status,
            ];
        }

        return array_values($schedule);
    }

    public static function getDefaultPlantSchedule(): array
    {
        return [
            [
                'species' => 'Coconut',
                'description' => 'Coconut (Cocos nucifera) - Seedling to Senile',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 3, 'unit_value' => 150.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 4, 'max_age' => 6, 'unit_value' => 350.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 7, 'max_age' => 30, 'unit_value' => 850.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 31, 'max_age' => 50, 'unit_value' => 500.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 51, 'max_age' => 120, 'unit_value' => 250.00, 'bearing_status' => 'Non-bearing'],
                ],
            ],
            [
                'species' => 'Mango',
                'description' => 'Mango (Carabao / Pico / Apple Mango)',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 3, 'unit_value' => 300.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 4, 'max_age' => 7, 'unit_value' => 800.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 8, 'max_age' => 15, 'unit_value' => 2500.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 16, 'max_age' => 35, 'unit_value' => 5000.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 36, 'max_age' => 120, 'unit_value' => 2200.00, 'bearing_status' => 'Bearing'],
                ],
            ],
            [
                'species' => 'Banana',
                'description' => 'Banana (Lakatan / Latundan / Saba) per stool/clump',
                'unit' => 'clump',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 1, 'unit_value' => 60.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 2, 'max_age' => 5, 'unit_value' => 180.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 6, 'max_age' => 30, 'unit_value' => 90.00, 'bearing_status' => 'Non-bearing'],
                ],
            ],
            [
                'species' => 'Coffee',
                'description' => 'Coffee (Arabica / Robusta / Liberica)',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 2, 'unit_value' => 120.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 3, 'max_age' => 5, 'unit_value' => 350.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 6, 'max_age' => 20, 'unit_value' => 650.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 21, 'max_age' => 60, 'unit_value' => 300.00, 'bearing_status' => 'Non-bearing'],
                ],
            ],
            [
                'species' => 'Cacao',
                'description' => 'Cacao (Criollo / Forastero / Trinitario)',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 2, 'unit_value' => 150.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 3, 'max_age' => 6, 'unit_value' => 400.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 7, 'max_age' => 25, 'unit_value' => 750.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 26, 'max_age' => 60, 'unit_value' => 350.00, 'bearing_status' => 'Non-bearing'],
                ],
            ],
            [
                'species' => 'Rubber',
                'description' => 'Rubber Tree (Hevea brasiliensis)',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 4, 'unit_value' => 250.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 5, 'max_age' => 7, 'unit_value' => 800.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 8, 'max_age' => 25, 'unit_value' => 1500.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 26, 'max_age' => 60, 'unit_value' => 600.00, 'bearing_status' => 'Non-bearing'],
                ],
            ],
            [
                'species' => 'Citrus',
                'description' => 'Citrus (Calamansi / Orange / Pomelo / Lemon)',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 2, 'unit_value' => 150.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 3, 'max_age' => 5, 'unit_value' => 450.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 6, 'max_age' => 18, 'unit_value' => 900.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 19, 'max_age' => 50, 'unit_value' => 400.00, 'bearing_status' => 'Non-bearing'],
                ],
            ],
            [
                'species' => 'Timber / Mahogany',
                'description' => 'Commercial Timber (Mahogany, Gmelina, Teak, Narra)',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 3, 'unit_value' => 200.00, 'bearing_status' => 'N/A'],
                    ['min_age' => 4, 'max_age' => 8, 'unit_value' => 800.00, 'bearing_status' => 'N/A'],
                    ['min_age' => 9, 'max_age' => 15, 'unit_value' => 2200.00, 'bearing_status' => 'N/A'],
                    ['min_age' => 16, 'max_age' => 100, 'unit_value' => 4500.00, 'bearing_status' => 'N/A'],
                ],
            ],
            [
                'species' => 'Bamboo',
                'description' => 'Bamboo (Kauayan Tinik / Kawayan Kiling) per clump',
                'unit' => 'clump',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 2, 'unit_value' => 100.00, 'bearing_status' => 'N/A'],
                    ['min_age' => 3, 'max_age' => 10, 'unit_value' => 300.00, 'bearing_status' => 'N/A'],
                    ['min_age' => 11, 'max_age' => 50, 'unit_value' => 180.00, 'bearing_status' => 'N/A'],
                ],
            ],
            [
                'species' => 'Fruit Trees (Other)',
                'description' => 'Fruit Trees (Avocado, Jackfruit, Durian, Rambutan, Guava, Santol)',
                'unit' => 'tree',
                'brackets' => [
                    ['min_age' => 0, 'max_age' => 3, 'unit_value' => 250.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 4, 'max_age' => 7, 'unit_value' => 750.00, 'bearing_status' => 'Non-bearing'],
                    ['min_age' => 8, 'max_age' => 25, 'unit_value' => 2000.00, 'bearing_status' => 'Bearing'],
                    ['min_age' => 26, 'max_age' => 100, 'unit_value' => 1000.00, 'bearing_status' => 'Non-bearing'],
                ],
            ],
        ];
    }

    /**
     * LGU-provided building unit values and annual depreciation schedule.
     */
    public static function getBuildingSchedule(): array
    {
        $rates = BuildingSmvRate::query()->orderBy('structural_type')->get();
        if ($rates->isEmpty()) {
            return [];
        }

        return $rates->map(fn (BuildingSmvRate $rate) => [
            'structural_type' => $rate->structural_type,
            'unit_value' => (float) $rate->unit_value,
            'annual_depreciation_pct' => (float) $rate->annual_depreciation_pct,
            'maximum_depreciation_pct' => (float) $rate->maximum_depreciation_pct,
        ])->all();
    }

    public static function getDefaultBuildingSchedule(): array
    {
        return [
            [
                'structural_type' => 'Type I - Reinforced Concrete',
                'unit_value' => 15000.00,
                'annual_depreciation_pct' => 1.0,
                'maximum_depreciation_pct' => 80.0,
            ],
            [
                'structural_type' => 'Type II - Semi-Concrete',
                'unit_value' => 10000.00,
                'annual_depreciation_pct' => 1.5,
                'maximum_depreciation_pct' => 80.0,
            ],
            [
                'structural_type' => 'Type III - Strong Wood',
                'unit_value' => 7000.00,
                'annual_depreciation_pct' => 2.5,
                'maximum_depreciation_pct' => 80.0,
            ],
            [
                'structural_type' => 'Type IV - Light Materials / Nipa / Bamboo',
                'unit_value' => 3000.00,
                'annual_depreciation_pct' => 5.0,
                'maximum_depreciation_pct' => 80.0,
            ],
        ];
    }

    public static function getDefaultModifierSchedule(): array
    {
        return [
            ['key' => 'urban_proximity', 'label' => 'Urban proximity', 'group_name' => 'Location & access', 'min_pct' => 20, 'max_pct' => 40, 'default_pct' => 20],
            ['key' => 'major_road_access', 'label' => 'Major road access', 'group_name' => 'Location & access', 'min_pct' => 20, 'max_pct' => 40, 'default_pct' => 30],
            ['key' => 'commercial_zone', 'label' => 'Commercial zone', 'group_name' => 'Location & access', 'min_pct' => 20, 'max_pct' => 40, 'default_pct' => 40],
            ['key' => 'remote_landlocked', 'label' => 'Remote / landlocked', 'group_name' => 'Location & access', 'min_pct' => -50, 'max_pct' => -20, 'default_pct' => -35],
            ['key' => 'regular_flooding', 'label' => 'Regular flooding', 'group_name' => 'Flooding & hazards', 'min_pct' => -50, 'max_pct' => -20, 'default_pct' => -35],
            ['key' => 'steep_slope', 'label' => 'Steep slope', 'group_name' => 'Flooding & hazards', 'min_pct' => -50, 'max_pct' => -20, 'default_pct' => -30],
            ['key' => 'fault_line', 'label' => 'Fault-line exposure', 'group_name' => 'Flooding & hazards', 'min_pct' => -50, 'max_pct' => -20, 'default_pct' => -40],
            ['key' => 'flat_lot', 'label' => 'Flat lot', 'group_name' => 'Topography & parcel shape', 'min_pct' => 0, 'max_pct' => 100, 'default_pct' => 10],
            ['key' => 'regular_shape', 'label' => 'Regular-shaped lot', 'group_name' => 'Topography & parcel shape', 'min_pct' => 0, 'max_pct' => 100, 'default_pct' => 10],
            ['key' => 'elevated_lot', 'label' => 'Elevated lot', 'group_name' => 'Topography & parcel shape', 'min_pct' => 0, 'max_pct' => 100, 'default_pct' => 10],
            ['key' => 'depressed_swampy', 'label' => 'Depressed / swampy parcel', 'group_name' => 'Topography & parcel shape', 'min_pct' => -100, 'max_pct' => 0, 'default_pct' => -25],
            ['key' => 'manual_adjustment', 'label' => 'Manual adjustment', 'group_name' => 'Manual', 'min_pct' => -100, 'max_pct' => 100, 'default_pct' => 0],
        ];
    }

    public static function getModifierSchedule(): array
    {
        $rules = SmvModifierRule::query()
            ->where(function ($query) {
                $query->where('is_active', true)->orWhere('key', 'manual_adjustment');
            })
            ->orderBy('sort_order')
            ->get();

        return $rules->map(fn (SmvModifierRule $rule) => [
            'key' => $rule->key,
            'label' => $rule->label,
            'group' => $rule->group_name,
            'min' => (float) $rule->min_pct,
            'max' => (float) $rule->max_pct,
            'percent' => (float) $rule->default_pct,
        ])->all();
    }

    /**
     * Find the scheduled building rate, including legacy material names.
     */
    private function getBuildingScheduleEntry(string $structuralType): ?array
    {
        $type = strtolower(trim($structuralType));
        $aliases = [
            'concrete' => 'type i - reinforced concrete',
            'semi-concrete' => 'type ii - semi-concrete',
            'wood' => 'type iii - strong wood',
            'strong wood' => 'type iii - strong wood',
            'light materials' => 'type iv - light materials / nipa / bamboo',
            'nipa' => 'type iv - light materials / nipa / bamboo',
            'bamboo' => 'type iv - light materials / nipa / bamboo',
        ];
        $type = $aliases[$type] ?? $type;

        foreach (self::getBuildingSchedule() as $entry) {
            if (strtolower($entry['structural_type']) === $type) {
                return $entry;
            }
        }

        return null;
    }

    private function getSuggestedBuildingDepreciation(string $structuralType, int $yearBuilt): ?float
    {
        $schedule = $this->getBuildingScheduleEntry($structuralType);
        if (!$schedule || $yearBuilt <= 0) {
            return null;
        }

        $age = max(0, now()->year - $yearBuilt);

        return min(
            (float) $schedule['maximum_depreciation_pct'],
            round($age * (float) $schedule['annual_depreciation_pct'], 2),
        );
    }

    /**
     * Automatic lookup of plant/tree price value by species and age.
     */
    public function getPlantUnitValue(
        string $plantKind,
        float|int $ageYears,
        ?string $bearingStatus = null
    ): array
    {
        $schedule = self::getPlantSchedule();
        if (!$schedule) {
            throw ValidationException::withMessages([
                'items' => 'No plant and tree rates are configured in the SMV.',
            ]);
        }
        $kindLower = strtolower(trim($plantKind));
        $age = max(0.0, (float) $ageYears);
        $aliases = [
            'abaca' => 'banana',
            'calamansi' => 'citrus',
            'pili' => 'fruit trees (other)',
            'papaya' => 'banana',
            'pineapple' => 'banana',
            'jackfruit' => 'fruit trees (other)',
            'lanzones' => 'fruit trees (other)',
            'rambutan' => 'fruit trees (other)',
            'guava' => 'fruit trees (other)',
            'santol' => 'fruit trees (other)',
            'guyabano' => 'fruit trees (other)',
            'narra' => 'timber / mahogany',
            'mahogany' => 'timber / mahogany',
            'gmelina' => 'timber / mahogany',
        ];
        $kindLower = $aliases[$kindLower] ?? $kindLower;

        // Find best matching species entry
        $matched = null;
        foreach ($schedule as $entry) {
            $spLower = strtolower($entry['species']);
            if ($spLower === $kindLower || str_contains($spLower, $kindLower) || str_contains($kindLower, $spLower)) {
                $matched = $entry;
                break;
            }
        }

        if (!$matched) {
            $matched = $schedule[count($schedule) - 1]; // Fallback to Fruit Trees (Other)
        }

        // Find corresponding age bracket
        $brackets = $matched['brackets'];
        $selectedBracket = $brackets[count($brackets) - 1]; // Default to highest age bracket

        foreach ($brackets as $b) {
            if ($age >= $b['min_age'] && $age <= $b['max_age']) {
                $selectedBracket = $b;
                break;
            }
        }

        if ($bearingStatus && in_array($bearingStatus, ['Bearing', 'Non-bearing', 'N/A'], true)) {
            $matchingBrackets = array_values(array_filter(
                $brackets,
                fn (array $bracket) => $bracket['bearing_status'] === $bearingStatus
            ));

            if ($matchingBrackets) {
                usort($matchingBrackets, function (array $a, array $b) use ($age): int {
                    $distance = fn (array $bracket) => $age < $bracket['min_age']
                        ? $bracket['min_age'] - $age
                        : ($age > $bracket['max_age'] ? $age - $bracket['max_age'] : 0);

                    return $distance($a) <=> $distance($b);
                });
                $selectedBracket = $matchingBrackets[0];
            }
        }

        return [
            'species' => $plantKind,
            'age_years' => $age,
            'unit_value' => (float) $selectedBracket['unit_value'],
            'bearing_status' => $selectedBracket['bearing_status'],
            'age_bracket' => "{$selectedBracket['min_age']}-{$selectedBracket['max_age']} years",
            'unit' => $matched['unit'],
        ];
    }

    /**
     * Look up standard SMV base unit value.
     */
    public function getSmvUnitValue(string $barangay, string $classification, ?string $subClassification = null): float
    {
        $smv = filled($subClassification)
            ? SmvUnitValue::query()
                ->where('barangay', $barangay)
                ->where('classification', $classification)
                ->where('sub_classification', $subClassification)
                ->orderByDesc('revision_year')
                ->first()
            : null;

        if ($smv) {
            return (float) $smv->unit_value;
        }

        // Standard fallback defaults based on classification if specific SMV not seeded
        return match ($classification) {
            'Residential' => 3500.00,
            'Commercial' => 12000.00,
            'Agricultural' => 850.00,
            'Industrial' => 15000.00,
            'Special' => 5000.00,
            default => 2000.00,
        };
    }

    /**
     * Determine Assessment Level % from actual use and item type, never land classification.
     */
    public function getAssessmentLevelPct(string $itemType, string $actualUse, float $marketValue): float
    {
        $normalizedItemType = $itemType === 'Plants & Trees' ? 'Plants/Trees' : $itemType;
        $matchingRules = AssessmentLevelRule::query()
            ->where('item_type', $normalizedItemType)
            ->where('actual_use', $actualUse)
            ->where(function ($query) use ($marketValue) {
                $query->whereNull('minimum_market_value')
                    ->orWhere('minimum_market_value', '<=', $marketValue);
            })
            ->where(function ($query) use ($marketValue) {
                $query->whereNull('maximum_market_value')
                    ->orWhere('maximum_market_value', '>=', $marketValue);
            })
            ->get();

        if ($matchingRules->isEmpty() && $actualUse !== '*') {
            $matchingRules = AssessmentLevelRule::query()
                ->where('item_type', $normalizedItemType)
                ->where('actual_use', '*')
                ->where(function ($query) use ($marketValue) {
                    $query->whereNull('minimum_market_value')
                        ->orWhere('minimum_market_value', '<=', $marketValue);
                })
                ->where(function ($query) use ($marketValue) {
                    $query->whereNull('maximum_market_value')
                        ->orWhere('maximum_market_value', '>=', $marketValue);
                })
                ->get();
        }

        if ($matchingRules->count() === 1) {
            return (float) $matchingRules->first()->assessment_level_pct;
        }

        if ($matchingRules->count() > 1) {
            throw ValidationException::withMessages([
                'items' => "Multiple assessment levels match {$normalizedItemType} actual use '{$actualUse}' and market value {$marketValue}.",
            ]);
        }

        throw ValidationException::withMessages([
            'items' => "No assessment level is configured for {$normalizedItemType} actual use '{$actualUse}'.",
        ]);
    }

    /**
     * Calculate single assessment item details.
     */
    public function calculateItem(array $itemData, string $barangay = ''): array
    {
        $itemType = Arr::get($itemData, 'item_type', 'Land');
        $classification = Arr::get($itemData, 'classification', 'Residential');
        $actualUse = Arr::get($itemData, 'actual_use', 'Residential');
        $areaSqm = (float) Arr::get($itemData, 'area_sqm', 0);
        $unitValue = (float) Arr::get($itemData, 'unit_value', 0);
        $adjustmentPct = (float) Arr::get($itemData, 'adjustment_factor_pct', 0);
        $details = Arr::get($itemData, 'details', []);

        if ($itemType === 'Plants/Trees' || $itemType === 'Plants & Trees') {
            $itemType = 'Plants/Trees';
            $plantKind = Arr::get($details, 'plant_kind', Arr::get($itemData, 'plant_kind', 'Coconut'));
            $ageYears = (float) Arr::get($details, 'age_years', Arr::get($itemData, 'age_years', 0));
            $quantityTrees = (float) Arr::get($details, 'quantity_trees', Arr::get($itemData, 'quantity_trees', $areaSqm > 0 ? $areaSqm : 1));

            $isOther = strcasecmp(trim($plantKind), 'Other') === 0;
            $manualUnitValue = (bool) Arr::get($details, 'manual_unit_value', false);
            $bearingStatus = Arr::get($details, 'bearing_status', Arr::get($details, 'fruit_classification'));
            $plantPricing = $isOther
                ? null
                : $this->getPlantUnitValue($plantKind, $ageYears, $bearingStatus);
            if ($plantPricing && ! $manualUnitValue) {
                $unitValue = $plantPricing['unit_value'];
            }

            $details['plant_kind'] = $plantKind;
            $details['age_years'] = $ageYears;
            $details['quantity_trees'] = $quantityTrees;
            if ($plantPricing) {
                $details['age_bracket'] = Arr::get($details, 'age_bracket', $plantPricing['age_bracket']);
                $details['bearing_status'] = $plantPricing['bearing_status'];
                unset($details['stage'], $details['is_bearing'], $details['fruit_classification']);
                $details['unit'] = $plantPricing['unit'];
                $details['standard_unit_value'] = $plantPricing['unit_value'];
            }

            $baseMarketValue = round($quantityTrees * $unitValue, 2);
            $marketValue = round($baseMarketValue * (1 + ($adjustmentPct / 100)), 2);
            $areaSqm = $quantityTrees; // Store count in area_sqm column for compatibility
        } elseif ($itemType === 'Land') {
            if ($unitValue <= 0 && !empty($barangay)) {
                $unitValue = $this->getSmvUnitValue(
                    $barangay,
                    $classification,
                    Arr::get($details, 'sub_classification'),
                );
            }
            $baseMarketValue = round($areaSqm * $unitValue, 2);
            $marketValue = round($baseMarketValue * (1 + ($adjustmentPct / 100)), 2);
        } elseif ($itemType === 'Building') {
            $structuralType = (string) Arr::get($details, 'structural_type', '');
            $buildingSchedule = $this->getBuildingScheduleEntry($structuralType);
            $floorValuations = Arr::get($details, 'floor_valuations', []);
            if ($floorValuations === null) {
                $floorValuations = [];
            }
            if ($floorValuations !== [] && !is_array($floorValuations)) {
                throw ValidationException::withMessages([
                    'items' => 'Building floor valuations must be provided as a list.',
                ]);
            }

            if ($floorValuations !== []) {
                $numberOfStoreys = (int) Arr::get($details, 'number_of_storeys', 0);
                if ($numberOfStoreys < 1) {
                    throw ValidationException::withMessages([
                        'items' => 'A valid number of storeys is required for per-floor valuation.',
                    ]);
                }
                $floorNumbers = [];
                $floorAreaTotal = 0.0;
                $baseMarketValue = 0.0;

                foreach ($floorValuations as $floorValuation) {
                    if (!is_array($floorValuation)) {
                        throw ValidationException::withMessages([
                            'items' => 'Each building floor valuation must be an object.',
                        ]);
                    }
                    $floorNumber = filter_var(Arr::get($floorValuation, 'floor'), FILTER_VALIDATE_INT);
                    $floorArea = (float) Arr::get($floorValuation, 'area_sqm', 0);
                    $floorUnitValue = (float) Arr::get($floorValuation, 'unit_value', 0);
                    if (
                        $floorNumber === false
                        || $floorNumber < 1
                        || $floorNumber > $numberOfStoreys
                        || isset($floorNumbers[$floorNumber])
                        || $floorArea <= 0
                        || $floorUnitValue <= 0
                    ) {
                        throw ValidationException::withMessages([
                            'items' => 'Each building floor valuation needs a unique valid floor number, positive area, and positive unit value.',
                        ]);
                    }

                    $floorNumbers[$floorNumber] = true;
                    $floorAreaTotal += $floorArea;
                    $baseMarketValue += $floorArea * $floorUnitValue;
                }

                if (count($floorNumbers) !== $numberOfStoreys) {
                    throw ValidationException::withMessages([
                        'items' => 'Provide an area and unit value for every building storey.',
                    ]);
                }

                if (abs($floorAreaTotal - $areaSqm) > 0.01) {
                    throw ValidationException::withMessages([
                        'items' => 'The sum of floor areas must match the building total floor area.',
                    ]);
                }

                $baseMarketValue = round($baseMarketValue, 2);
                $unitValue = round($baseMarketValue / $areaSqm, 2);
                $details['unit_value_source'] = 'per_floor_valuation';
            } else {
                if ($buildingSchedule && !(bool) Arr::get($details, 'manual_unit_value', false)) {
                    $unitValue = (float) $buildingSchedule['unit_value'];
                    $details['unit_value_source'] = 'structural_type_schedule';
                }

                if ($unitValue <= 0 && !empty($barangay)) {
                    $unitValue = $this->getSmvUnitValue($barangay, $classification);
                }
                $baseMarketValue = round($areaSqm * $unitValue, 2);
            }

            $yearBuilt = (int) Arr::get($details, 'year_built', 0);
            $details['structural_type'] = $structuralType;
            if ($yearBuilt > 0) {
                $details['age_years'] = max(0, now()->year - $yearBuilt);
                if (!(bool) Arr::get($details, 'manual_depreciation', false)) {
                    $suggestedDepreciation = $this->getSuggestedBuildingDepreciation($structuralType, $yearBuilt);
                    if ($suggestedDepreciation !== null) {
                        $details['depreciation_pct'] = $suggestedDepreciation;
                    }
                }
            }
            $depreciationPct = min(
                80.0,
                max(0.0, (float) Arr::get($details, 'depreciation_pct', 0)),
            );
            $details['depreciation_pct'] = $depreciationPct;
            $marketValue = round($baseMarketValue * (1 - ($depreciationPct / 100)), 2);
        } else {
            // Machinery
            $acquisitionCost = (float) Arr::get($details, 'acquisition_cost', $areaSqm * $unitValue);
            $depreciationPct = (float) Arr::get($details, 'depreciation_pct', 0);
            $baseMarketValue = round($acquisitionCost, 2);
            $marketValue = round($baseMarketValue * (1 - ($depreciationPct / 100)), 2);
        }

        $assessmentLevelPct = $this->getAssessmentLevelPct($itemType, $actualUse, $marketValue);

        $assessedValue = round($marketValue * ($assessmentLevelPct / 100), 2);

        return [
            'item_type' => $itemType,
            'classification' => $classification,
            'actual_use' => $actualUse,
            'area_sqm' => $areaSqm,
            'unit_value' => $unitValue,
            'base_market_value' => $baseMarketValue,
            'adjustment_factor_pct' => $adjustmentPct,
            'market_value' => $marketValue,
            'assessment_level_pct' => $assessmentLevelPct,
            'assessed_value' => $assessedValue,
            'details' => $details,
        ];
    }

    /**
     * Calculate 5-year annual tax increase projections.
     */
    public function calculateYearlyProjections(
        float $baseMarketValue,
        float $baseAssessedValue,
        float $annualIncreasePct,
        int $startYear,
        int $years = 5
    ): array {
        $projections = [];
        $currMv = $baseMarketValue;
        $currAv = $baseAssessedValue;
        $annualRate = max(-50.0, min(100.0, $annualIncreasePct));

        for ($i = 0; $i < $years; $i++) {
            $year = $startYear + $i;
            if ($i > 0 && $annualRate != 0) {
                $factor = 1 + ($annualRate / 100.0);
                $currMv = round($currMv * $factor, 2);
                $currAv = round($currAv * $factor, 2);
            }

            $basicTax = round($currAv * 0.01, 2); // 1.0% Basic Real Property Tax
            $sefTax = round($currAv * 0.01, 2);   // 1.0% Special Education Fund
            $totalTax = round($basicTax + $sefTax, 2); // 2.0% Total Annual Tax
            $quarterly = round($totalTax / 4, 2);

            $prevTotalTax = $i > 0 ? $projections[$i - 1]['total_annual_tax'] : $totalTax;
            $increaseAmount = $i > 0 ? round($totalTax - $prevTotalTax, 2) : 0.0;

            $projections[] = [
                'year' => $year,
                'escalation_pct' => $i === 0 ? 0.0 : $annualRate,
                'cumulative_factor_pct' => $baseMarketValue > 0 ? round((($currMv - $baseMarketValue) / $baseMarketValue) * 100, 2) : 0.0,
                'market_value' => $currMv,
                'assessed_value' => $currAv,
                'basic_tax' => $basicTax,
                'sef_tax' => $sefTax,
                'total_annual_tax' => $totalTax,
                'quarterly_installment' => $quarterly,
                'annual_increase_amount' => $increaseAmount,
            ];
        }

        return $projections;
    }

    /**
     * Compute comprehensive totals & automatic valuation summary for assessment items.
     */
    public function computeTotals(array $items, bool $isTaxable = true, array $options = []): array
    {
        $totalBaseMarketValue = 0.0;
        $totalMarketValue = 0.0;
        $totalAssessedValue = 0.0;
        $calculatedItems = [];

        $breakdown = [
            'land' => ['count' => 0, 'base_mv' => 0.0, 'market_value' => 0.0, 'assessed_value' => 0.0, 'area_sqm' => 0.0],
            'building' => ['count' => 0, 'base_mv' => 0.0, 'market_value' => 0.0, 'assessed_value' => 0.0, 'area_sqm' => 0.0],
            'machinery' => ['count' => 0, 'base_mv' => 0.0, 'market_value' => 0.0, 'assessed_value' => 0.0, 'units' => 0.0],
            'plants_trees' => ['count' => 0, 'base_mv' => 0.0, 'market_value' => 0.0, 'assessed_value' => 0.0, 'total_trees' => 0.0],
        ];

        $barangay = Arr::get($options, 'barangay', '');

        foreach ($items as $item) {
            $calc = $this->calculateItem($item, $barangay);
            $calculatedItems[] = $calc;

            $totalBaseMarketValue += $calc['base_market_value'];
            $totalMarketValue += $calc['market_value'];
            if ($isTaxable) {
                $totalAssessedValue += $calc['assessed_value'];
            }

            $type = $calc['item_type'];
            if ($type === 'Land') {
                $breakdown['land']['count']++;
                $breakdown['land']['base_mv'] += $calc['base_market_value'];
                $breakdown['land']['market_value'] += $calc['market_value'];
                $breakdown['land']['assessed_value'] += $isTaxable ? $calc['assessed_value'] : 0.0;
                $breakdown['land']['area_sqm'] += $calc['area_sqm'];
            } elseif ($type === 'Building') {
                $breakdown['building']['count']++;
                $breakdown['building']['base_mv'] += $calc['base_market_value'];
                $breakdown['building']['market_value'] += $calc['market_value'];
                $breakdown['building']['assessed_value'] += $isTaxable ? $calc['assessed_value'] : 0.0;
                $breakdown['building']['area_sqm'] += $calc['area_sqm'];
            } elseif ($type === 'Plants/Trees' || $type === 'Plants & Trees') {
                $breakdown['plants_trees']['count']++;
                $breakdown['plants_trees']['base_mv'] += $calc['base_market_value'];
                $breakdown['plants_trees']['market_value'] += $calc['market_value'];
                $breakdown['plants_trees']['assessed_value'] += $isTaxable ? $calc['assessed_value'] : 0.0;
                $breakdown['plants_trees']['total_trees'] += (float) Arr::get($calc['details'], 'quantity_trees', $calc['area_sqm']);
            } else {
                $breakdown['machinery']['count']++;
                $breakdown['machinery']['base_mv'] += $calc['base_market_value'];
                $breakdown['machinery']['market_value'] += $calc['market_value'];
                $breakdown['machinery']['assessed_value'] += $isTaxable ? $calc['assessed_value'] : 0.0;
                $breakdown['machinery']['units'] += $calc['area_sqm'];
            }
        }

        $totalBaseMarketValue = round($totalBaseMarketValue, 2);
        $totalMarketValue = round($totalMarketValue, 2);
        $totalAssessedValue = round($totalAssessedValue, 2);
        $totalAdjustmentsValue = round($totalMarketValue - $totalBaseMarketValue, 2);

        $effectiveAssessmentLevelPct = $totalMarketValue > 0
            ? round(($totalAssessedValue / $totalMarketValue) * 100, 2)
            : 0.0;

        // Standard RPT Tax Computation Summary
        $basicTaxRatePct = 1.00; // 1% Basic Real Property Tax
        $sefRatePct = 1.00;      // 1% Special Education Fund
        $basicTaxAmount = round($totalAssessedValue * ($basicTaxRatePct / 100), 2);
        $sefTaxAmount = round($totalAssessedValue * ($sefRatePct / 100), 2);
        $totalAnnualTax = round($basicTaxAmount + $sefTaxAmount, 2);
        $quarterlyInstallment = round($totalAnnualTax / 4, 2);

        // Prompt payment discount (10% standard LGC prompt discount for full advance payment)
        $promptPaymentDiscountPct = 10.0;
        $promptDiscountAmount = round($totalAnnualTax * ($promptPaymentDiscountPct / 100), 2);
        $discountedTotalTax = round($totalAnnualTax - $promptDiscountAmount, 2);

        // Yearly tax escalation / annual increase projections
        $annualIncreasePct = (float) Arr::get($options, 'annual_tax_increase_pct', 0.0);
        $annualIncreaseEnabled = (bool) Arr::get($options, 'annual_tax_increase_enabled', false);
        $startYear = (int) Arr::get($options, 'effective_year', date('Y'));

        $yearlyProjections = $this->calculateYearlyProjections(
            $totalMarketValue,
            $totalAssessedValue,
            $annualIncreaseEnabled ? $annualIncreasePct : 0.0,
            $startYear,
            5
        );

        return [
            'items' => $calculatedItems,
            'total_base_market_value' => $totalBaseMarketValue,
            'total_adjustments_value' => $totalAdjustmentsValue,
            'total_market_value' => $totalMarketValue,
            'total_assessed_value' => $totalAssessedValue,
            'effective_assessment_level_pct' => $effectiveAssessmentLevelPct,
            'is_taxable' => $isTaxable,
            'valuation_summary' => [
                'total_base_market_value' => $totalBaseMarketValue,
                'total_adjustments_value' => $totalAdjustmentsValue,
                'total_market_value' => $totalMarketValue,
                'total_assessed_value' => $totalAssessedValue,
                'effective_assessment_level_pct' => $effectiveAssessmentLevelPct,
                'breakdown' => [
                    'land' => [
                        'count' => $breakdown['land']['count'],
                        'base_mv' => round($breakdown['land']['base_mv'], 2),
                        'market_value' => round($breakdown['land']['market_value'], 2),
                        'assessed_value' => round($breakdown['land']['assessed_value'], 2),
                        'area_sqm' => round($breakdown['land']['area_sqm'], 2),
                    ],
                    'building' => [
                        'count' => $breakdown['building']['count'],
                        'base_mv' => round($breakdown['building']['base_mv'], 2),
                        'market_value' => round($breakdown['building']['market_value'], 2),
                        'assessed_value' => round($breakdown['building']['assessed_value'], 2),
                        'area_sqm' => round($breakdown['building']['area_sqm'], 2),
                    ],
                    'machinery' => [
                        'count' => $breakdown['machinery']['count'],
                        'base_mv' => round($breakdown['machinery']['base_mv'], 2),
                        'market_value' => round($breakdown['machinery']['market_value'], 2),
                        'assessed_value' => round($breakdown['machinery']['assessed_value'], 2),
                        'units' => round($breakdown['machinery']['units'], 2),
                    ],
                    'plants_trees' => [
                        'count' => $breakdown['plants_trees']['count'],
                        'base_mv' => round($breakdown['plants_trees']['base_mv'], 2),
                        'market_value' => round($breakdown['plants_trees']['market_value'], 2),
                        'assessed_value' => round($breakdown['plants_trees']['assessed_value'], 2),
                        'total_trees' => round($breakdown['plants_trees']['total_trees'], 2),
                    ],
                ],
            ],
            'tax_summary' => [
                'is_taxable' => $isTaxable,
                'basic_tax_rate_pct' => $basicTaxRatePct,
                'basic_tax_amount' => $basicTaxAmount,
                'sef_tax_rate_pct' => $sefRatePct,
                'sef_tax_amount' => $sefTaxAmount,
                'total_annual_tax' => $totalAnnualTax,
                'quarterly_installment' => $quarterlyInstallment,
                'prompt_discount_pct' => $promptPaymentDiscountPct,
                'prompt_discount_amount' => $promptDiscountAmount,
                'discounted_annual_tax' => $discountedTotalTax,
            ],
            'annual_tax_increase' => [
                'enabled' => $annualIncreaseEnabled,
                'rate_pct' => $annualIncreasePct,
                'start_year' => $startYear,
                'projections' => $yearlyProjections,
            ],
        ];
    }
}
