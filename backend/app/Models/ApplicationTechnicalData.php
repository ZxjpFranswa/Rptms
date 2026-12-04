<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationTechnicalData extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'application_id',
        'north_boundary',
        'south_boundary',
        'east_boundary',
        'west_boundary',
        'area_measurement',
        'survey_reference',
        'building_type',
        'building_classification',
        'building_actual_use',
        'floors',
        'building_area',
        'year_built',
        'buildings',
        'declared_building_count',
        'plants_trees',
        'declared_plants_trees_count',
        'pin_status',
        'mapping_reference',
        'ocular_inspection_date',
        'technical_verification_notes',
        'boundaries_verified',
    ];

    protected function casts(): array
    {
        return [
            'year_built' => 'integer',
            'buildings' => 'array',
            'declared_building_count' => 'integer',
            'plants_trees' => 'array',
            'declared_plants_trees_count' => 'integer',
            'ocular_inspection_date' => 'date',
            'boundaries_verified' => 'boolean',
        ];
    }

    public function effectiveBuildingCount(?string $propertyKind = null): int
    {
        if ($propertyKind !== null && strcasecmp(trim($propertyKind), 'Land') === 0) {
            return 0;
        }

        $declared = max(0, (int) ($this->declared_building_count ?? 0));
        $encoded = count($this->resolvedBuildings());
        $fallback = ($propertyKind !== null && strcasecmp(trim($propertyKind), 'Land with Improvements') === 0) ? 1 : 0;

        return max($declared, $encoded, $fallback);
    }

    public function effectivePlantsTreesCount(): int
    {
        $declared = max(0, (int) ($this->declared_plants_trees_count ?? 0));
        $encoded = is_array($this->plants_trees) ? count($this->plants_trees) : 0;

        return max($declared, $encoded);
    }

    /**
     * Return all declared buildings, falling back to the legacy single-building columns
     * for older records created before multi-building support.
     *
     * @return array<int, array{classification: ?string, actualUse: ?string, structuralType: ?string, floors: ?int, buildingArea: ?float, yearBuilt: ?int}>
     */
    public function resolvedBuildings(): array
    {
        if (is_array($this->buildings) && count($this->buildings) > 0) {
            return array_values($this->buildings);
        }

        $hasLegacy = $this->building_type !== null
            || $this->building_classification !== null
            || $this->building_actual_use !== null
            || $this->floors !== null
            || $this->building_area !== null
            || $this->year_built !== null;

        if (! $hasLegacy) {
            return [];
        }

        return [[
            'classification' => $this->building_classification,
            'actualUse' => $this->building_actual_use,
            'structuralType' => $this->building_type,
            'floors' => $this->floors !== null && $this->floors !== '' ? (int) $this->floors : null,
            'buildingArea' => $this->building_area !== null && $this->building_area !== '' ? (float) $this->building_area : null,
            'yearBuilt' => $this->year_built !== null ? (int) $this->year_built : null,
        ]];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
