<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomServiceOrder extends Model
{
    protected $fillable = [
        'code',
        'user_id',
        'custom_service_id',
        'platform',
        'service_name',
        'website_domain',
        'published_url',
        'target',
        'quantity',
        'unit_price',
        'unit_cost',
        'sell_amount',
        'cost_amount',
        'profit_amount',
        'refunded_amount',
        'status',
        'idempotency_key',
        'request_hash',
        'recipient_consent_at',
        'admin_note',
        'processed_by',
        'completed_at',
        'cancelled_at',
    ];

    protected $hidden = [
        'request_hash',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'sell_amount' => 'decimal:4',
            'cost_amount' => 'decimal:4',
            'profit_amount' => 'decimal:4',
            'refunded_amount' => 'decimal:4',
            'recipient_consent_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(
            CustomService::class,
            'custom_service_id'
        )->withTrashed();
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'processed_by'
        );
    }
}
