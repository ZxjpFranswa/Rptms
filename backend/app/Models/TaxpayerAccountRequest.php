<?php

namespace App\Models;

use App\Enums\TaxpayerVerificationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxpayerAccountRequest extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id',
        'owner_type',
        'corporate_name',
        'last_name',
        'first_name',
        'middle_name',
        'suffix',
        'tin',
        'contact',
        'address',
        'claimed_reference',
        'id_document_type',
        'id_file_name',
        'id_original_file_name',
        'id_file_size',
        'id_mime_type',
        'id_storage_path',
        'id_sha256_hash',
        'id_version',
        'id_archived_versions',
        'privacy_consent_at',
        'status',
        'linked_taxpayer_id',
        'reviewed_by',
        'reviewed_at',
        'review_remarks',
        'suspended_by',
        'suspended_at',
        'suspension_reason',
    ];

    protected function casts(): array
    {
        return [
            'id_file_size' => 'integer',
            'id_version' => 'integer',
            'id_archived_versions' => 'array',
            'privacy_consent_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'suspended_at' => 'datetime',
            'status' => TaxpayerVerificationStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function linkedTaxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class, 'linked_taxpayer_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function suspender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }

    public function getDisplayNameAttribute(): string
    {
        if (($this->owner_type ?? 'Individual') !== 'Individual' && trim((string) $this->corporate_name) !== '') {
            return trim((string) $this->corporate_name);
        }

        $last = trim((string) $this->last_name);
        $rest = trim(preg_replace('/\s+/', ' ', "{$this->first_name} {$this->middle_name} {$this->suffix}"));

        if ($last !== '' && $rest !== '') {
            return "{$last}, {$rest}";
        }

        return $last ?: ($rest ?: trim((string) $this->corporate_name));
    }
}
