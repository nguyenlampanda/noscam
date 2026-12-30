<?php

namespace App\Services\CustomerCare;

use App\Models\CustomerCareEvent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class CustomerCareEventService
{
    private const TYPES = [
        'social_order_created',
        'social_order_submitted',
        'social_order_processing',
        'social_order_completed',
        'social_order_partial',
        'social_order_cancelled',
        'social_order_failed',
        'wallet_topup_completed',
        'wallet_refund_completed',
        'support_reply_received',
        'growth_return_reminder',
    ];

    private const SUBJECTS = [
        'social_order',
        'wallet_transaction',
        'chat_message',
        'customer_account',
    ];

    public function record(
        int $userId,
        string $eventKey,
        string $eventType,
        string $title,
        string $message,
        string $subjectType,
        int $subjectId,
        bool $isNotification = true,
    ): CustomerCareEvent {
        if (
            $userId < 1 ||
            $subjectId < 1 ||
            trim($eventKey) === '' ||
            mb_strlen($eventKey) > 140 ||
            !in_array($eventType, self::TYPES, true) ||
            !in_array($subjectType, self::SUBJECTS, true) ||
            trim($title) === '' ||
            mb_strlen($title) > 180 ||
            trim($message) === '' ||
            mb_strlen($message) > 2000
        ) {
            throw new InvalidArgumentException(
                'Invalid customer care event.'
            );
        }

        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'Customer care events require a transaction.'
            );
        }

        $key = $userId . ':' . $eventKey;

        $event = CustomerCareEvent::query()->firstOrCreate(
            ['event_key' => $key],
            [
                'user_id' => $userId,
                'event_type' => $eventType,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'title' => $title,
                'message' => $message,
                'is_notification' => $isNotification,
                'occurred_at' => now(),
            ]
        );

        if (
            (int) $event->user_id !== $userId ||
            $event->event_type !== $eventType ||
            $event->subject_type !== $subjectType ||
            (int) $event->subject_id !== $subjectId
        ) {
            throw new LogicException(
                'Customer care event key collision.'
            );
        }

        if ($event->wasRecentlyCreated) {
            DB::afterCommit(function () use ($userId) {
                try {
                    event(new \App\Events\CustomerCareUpdated($userId));
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        return $event;
    }
}
