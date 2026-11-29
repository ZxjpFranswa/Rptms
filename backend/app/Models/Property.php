<?php

namespace App\Models;

use App\Enums\ExemptionClaimStatus;
use App\Enums\PropertyRecordStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Property extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'pin',
        'arp_number',
        'taxpayer_id',
        'declared_owner_name',
        'property_kind',
        'barangay',
        'street',
        'sitio_purok',
        'municipality',
        'province',
        'zip',
        'title_type',
        'title_number',
        'title_date',
        'survey_number',
        'cadastral_lot_no',
        'block_no',
        'declared_classification',
        'declared_actual_use',
        'declared_market_value',
        'property_description',
        'total_area',
        'area_unit',
        'north_boundary',
        'south_boundary',
        'east_boundary',
        'west_boundary',
        'record_status',
        'taxability_status',
        'exemption_claim_status',
        'origin_application_id',
        'approved_by',
        'activated_at',
    ];

    protected function casts(): array
    {
        return [
            'title_date' => 'date',
            'declared_market_value' => 'decimal:2',
            'total_area' => 'decimal:4',
            'activated_at' => 'datetime',
            'record_status' => PropertyRecordStatus::class,
            'exemption_claim_status' => ExemptionClaimStatus::class,
        ];
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function originApplication(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'origin_application_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'property_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class, 'property_id');
    }

    public function latestAssessment(): HasOne
    {
        return $this->hasOne(Assessment::class, 'property_id')->latestOfMany();
    }
}
