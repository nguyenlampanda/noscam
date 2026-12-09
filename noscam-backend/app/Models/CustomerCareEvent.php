<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerCareEvent extends Model
{
    protected $fillable = [
        'user_id',
        'event_key',
        'event_type',
        'subject_type',
        'subject_id',
        'title',
        'message',
        'is_notification',
        'occurred_at',
        'read_at',
    ];

    protected $hidden = [
        'user_id',
        'event_key',
    ];

    protected function casts(): array
    {
        return [
            'is_notification' => 'boolean',
            'occurred_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }
}
