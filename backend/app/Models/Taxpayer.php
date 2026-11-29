<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Taxpayer extends Model
{
    use HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'owner_type',
        'corporate_name',
        'last_name',
        'first_name',
        'middle_name',
        'suffix',
        'citizenship',
        'civil_status',
        'tin',
        'address',
        'contact',
        'email',
    ];

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function taxBills(): HasMany
    {
        return $this->hasMany(TaxBill::class);
    }

    public function statementsOfAccount(): HasMany
    {
        return $this->hasMany(StatementOfAccount::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(User::class);
    }

    public function getFullNameAttribute(): string
    {
        if (($this->owner_type ?? 'Individual') !== 'Individual' && trim((string) $this->corporate_name) !== '') {
            return trim((string) $this->corporate_name);
        }

        return trim(preg_replace('/\s+/', ' ', "{$this->first_name} {$this->middle_name} {$this->last_name} {$this->suffix}"));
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
