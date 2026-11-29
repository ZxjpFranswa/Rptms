<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PlantSmvRate extends Model
{
    use HasUuids;

    protected $table = 'smv_plant_rates';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'species',
        'description',
        'unit',
        'quantity',
        'min_age',
        'max_age',
        'unit_value',
        'bearing_status',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'min_age' => 'integer',
            'max_age' => 'integer',
            'unit_value' => 'decimal:2',
        ];
    }
}
