<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class CustomerCareUpdated implements ShouldBroadcastNow
{
    public function __construct(
        private int $userId
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('customer-care.'.$this->userId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'customer-care.updated';
    }

    public function broadcastWith(): array
    {
        return ['refresh' => true];
    }
}
