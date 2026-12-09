<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\ExemptionClaimStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Application extends Model
{
    /** @use HasFactory<\Database\Factories\ApplicationFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'intake_ref',
        'transaction_type',
        'submission_channel',
        'taxpayer_id',
        'property_id',
        'taxpayer_name',
        'property_type',
        'barangay',
        'submission_date',
        'status',
        'verification_status',
        'intake_completeness',
        'last_assessor_action',
        'last_action',
        'last_actor_role',
        'remarks',
        'correction_notes',
        'tax_exempt',
        'exemption_claim_status',
        'exemption_claimed_at',
        'exemption_notes',
        'is_owner_declarant',
        'declarant_capacity',
        'declarant_name',
        'declarant_address',
        'declarant_contact',
        'representative_name',
        'representative_contact',
        'sworn_statement_no',
        'sworn_statement_date',
        'prior_record_search_confirmed',
        'checklist_version',
        'created_by',
        'reviewed_by',
        'docs_approved_by',
        'submitted_at',
        'taxpayer_submitted_at',
        'taxpayer_attested_at',
        'reviewed_at',
        'docs_approved_at',
        'approved_at',
        'rejected_at',
        'held_at',
        'hold_reason',
        'return_count',
        'return_target',
    ];

    protected function casts(): array
    {
        return [
            'submission_date' => 'date',
            'sworn_statement_date' => 'date',
            'exemption_claimed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'taxpayer_submitted_at' => 'datetime',
            'taxpayer_attested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'docs_approved_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'held_at' => 'datetime',
            'tax_exempt' => 'boolean',
            'is_owner_declarant' => 'boolean',
            'prior_record_search_confirmed' => 'boolean',
            'checklist_version' => 'integer',
            'return_count' => 'integer',
            'status' => ApplicationStatus::class,
            'exemption_claim_status' => ExemptionClaimStatus::class,
        ];
    }

    public function isUnsubmittedTaxpayerDraft(): bool
    {
        return $this->status === ApplicationStatus::Draft
            && $this->submission_channel === 'taxpayer_portal';
    }

    /**
     * Exclude private unsubmitted Taxpayer Portal drafts from staff queues, summaries,
     * assessment workspaces, and duplicate checks until formally submitted by the taxpayer.
     */
    public function scopeVisibleToStaff(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', '!=', ApplicationStatus::Draft->value)
                ->orWhereNull('submission_channel')
                ->orWhere('submission_channel', '!=', 'taxpayer_portal');
        });
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function docsApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'docs_approved_by');
    }

    public function propertyDetail(): HasOne
    {
        return $this->hasOne(ApplicationPropertyDetail::class);
    }

    public function location(): HasOne
    {
        return $this->hasOne(ApplicationLocation::class);
    }

    public function technicalData(): HasOne
    {
        return $this->hasOne(ApplicationTechnicalData::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    public function currentDocuments(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class)->where('is_current', true);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class)->orderBy('created_at');
    }

    public function assessment(): HasOne
    {
        return $this->hasOne(Assessment::class);
    }

    public function landPhotos(): HasMany
    {
        return $this->hasMany(ApplicationLandPhoto::class)->orderByDesc('created_at');
    }

    public function reassessments(): HasMany
    {
        return $this->hasMany(Reassessment::class)->orderByDesc('created_at');
    }
}
