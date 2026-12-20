<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromotionCode extends Model
{
    protected $fillable = [
        'code',
        'name',
        'scope',
        'discount_type',
        'discount_value',
        'min_amount',
        'max_discount',
        'max_total_uses',
        'max_uses_per_user',
        'audience',
        'service_ids',
        'starts_at',
        'ends_at',
        'is_enabled',
        'duration_seconds',
        'activated_at',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:4',
            'min_amount' => 'decimal:4',
            'max_discount' => 'decimal:4',
            'max_total_uses' => 'integer',
            'max_uses_per_user' => 'integer',
            'service_ids' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_enabled' => 'boolean',
            'duration_seconds' => 'integer',
            'activated_at' => 'immutable_datetime',
        ];
    }

    public function setCodeAttribute(string $value): void
    {
        $this->attributes['code'] = strtoupper(trim($value));
    }

    public function redemptions()
    {
        return $this->hasMany(PromotionRedemption::class);
    }
}
