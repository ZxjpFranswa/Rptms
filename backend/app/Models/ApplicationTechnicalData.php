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
        'plants_trees',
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
            'plants_trees' => 'array',
            'ocular_inspection_date' => 'date',
            'boundaries_verified' => 'boolean',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
