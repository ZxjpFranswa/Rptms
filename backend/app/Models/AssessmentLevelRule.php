<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AssessmentLevelRule extends Model
{
    use HasUuids;

    protected $table = 'smv_assessment_levels';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'item_type',
        'actual_use',
        'minimum_market_value',
        'maximum_market_value',
        'assessment_level_pct',
    ];

    protected function casts(): array
    {
        return [
            'minimum_market_value' => 'decimal:2',
            'maximum_market_value' => 'decimal:2',
            'assessment_level_pct' => 'decimal:2',
        ];
    }
}
