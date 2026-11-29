<?php

namespace App\Models;

use App\Enums\DocumentUploadStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ApplicationDocument extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'application_id',
        'type',
        'upload_status',
        'file_name',
        'original_file_name',
        'file_size',
        'mime_type',
        'storage_path',
        'uploaded_at',
        'uploaded_by',
        'verified_by',
        'verified_at',
        'rejection_remarks',
        'review_remarks',
        'document_ref_no',
        'issued_date',
        'is_certified_true_copy',
        'sha256_hash',
        'version',
        'is_current',
    ];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'verified_at' => 'datetime',
            'issued_date' => 'date',
            'is_certified_true_copy' => 'boolean',
            'is_current' => 'boolean',
            'version' => 'integer',
            'upload_status' => DocumentUploadStatus::class,
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
