<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeclarationChange extends Model
{
    use HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'tax_declaration_id',
        'reassessment_id',
        'effective_year',
        'effective_quarter',
        'change_type',
        'status',
        'reason',
        'previous_market_value',
        'new_market_value',
        'previous_assessed_value',
        'new_assessed_value',
        'requested_by',
        'reviewed_by',
        'reviewed_at',
        'applied_at',
        'review_remarks',
    ];

    protected function casts(): array
    {
        return [
            'effective_year' => 'integer',
            'effective_quarter' => 'integer',
            'previous_market_value' => 'decimal:2',
            'new_market_value' => 'decimal:2',
            'previous_assessed_value' => 'decimal:2',
            'new_assessed_value' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function taxDeclaration(): BelongsTo
    {
        return $this->belongsTo(TaxDeclaration::class);
    }

    public function reassessment(): BelongsTo
    {
        return $this->belongsTo(Reassessment::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
