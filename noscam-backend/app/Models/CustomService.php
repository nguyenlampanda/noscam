<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomService extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'platform',
        'name',
        'website_domain',
        'description',
        'cost_price',
        'sell_price',
        'min_quantity',
        'max_quantity',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:4',
            'sell_price' => 'decimal:4',
            'min_quantity' => 'integer',
            'max_quantity' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(CustomServiceOrder::class);
    }
}
