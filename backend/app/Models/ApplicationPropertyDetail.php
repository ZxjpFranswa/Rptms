<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationPropertyDetail extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'application_id',
        'pin',
        'arp_number',
        'title_type',
        'title_number',
        'title_date',
        'property_kind',
        'land_classification',
        'actual_use',
        'declared_market_value',
        'property_description',
        'total_area',
        'area_unit',
        'survey_number',
        'cadastral_lot_no',
        'block_no',
        'has_source_conflict',
        'source_conflict_notes',
    ];

    protected function casts(): array
    {
        return [
            'total_area' => 'decimal:4',
            'declared_market_value' => 'decimal:2',
            'title_date' => 'date',
            'has_source_conflict' => 'boolean',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
