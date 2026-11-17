<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SmvModifierRule extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'label',
        'group_name',
        'min_pct',
        'max_pct',
        'default_pct',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_pct' => 'decimal:2',
            'max_pct' => 'decimal:2',
            'default_pct' => 'decimal:2',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
