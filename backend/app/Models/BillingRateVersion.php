<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingRateVersion extends Model
{
    use HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'effective_year',
        'basic_rate_pct',
        'sef_rate_pct',
        'monthly_penalty_pct',
        'max_penalty_months',
        'advance_discount_pct',
        'prompt_discount_pct',
        'ordinance_name',
        'change_note',
        'status',
        'changed_by',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_year' => 'integer',
            'basic_rate_pct' => 'decimal:3',
            'sef_rate_pct' => 'decimal:3',
            'monthly_penalty_pct' => 'decimal:3',
            'max_penalty_months' => 'integer',
            'advance_discount_pct' => 'decimal:3',
            'prompt_discount_pct' => 'decimal:3',
            'applied_at' => 'datetime',
        ];
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function taxBills(): HasMany
    {
        return $this->hasMany(TaxBill::class);
    }

    public function soaItems(): HasMany
    {
        return $this->hasMany(SoaItem::class);
    }
}
