<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SoaRequest extends Model
{
    use HasFactory, HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'tax_declaration_id',
        'taxpayer_id',
        'requested_by',
        'target_quarter',
        'target_year',
        'reason',
        'status',
        'statement_of_account_id',
        'processed_by',
        'processed_at',
        'clerk_remarks',
    ];

    protected function casts(): array
    {
        return [
            'target_quarter' => 'integer',
            'target_year' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function taxDeclaration(): BelongsTo
    {
        return $this->belongsTo(TaxDeclaration::class);
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function statementOfAccount(): BelongsTo
    {
        return $this->belongsTo(StatementOfAccount::class);
    }
}
