<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BuildingSmvRate extends Model
{
    use HasUuids;

    protected $table = 'smv_building_rates';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'structural_type',
        'unit_value',
        'annual_depreciation_pct',
        'maximum_depreciation_pct',
    ];

    protected function casts(): array
    {
        return [
            'unit_value' => 'decimal:2',
            'annual_depreciation_pct' => 'decimal:2',
            'maximum_depreciation_pct' => 'decimal:2',
        ];
    }
}
