<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromotionRedemption extends Model
{
    protected $fillable = [
        'promotion_code_id',
        'user_id',
        'code_snapshot',
        'scope',
        'reference_type',
        'reference_id',
        'original_amount',
        'discount_amount',
        'bonus_amount',
        'paid_amount',
        'rule_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'original_amount' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'bonus_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'rule_snapshot' => 'array',
        ];
    }

    public function promotion()
    {
        return $this->belongsTo(
            PromotionCode::class,
            'promotion_code_id'
        );
    }
}
