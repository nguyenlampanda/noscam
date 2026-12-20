<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerSocialOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $options = is_array($this->order_options)
            ? $this->order_options
            : [];

        $promotion = $this->resource->exists
            ? $this->resource->promotionRedemption
            : null;

        $comments = $options['comments'] ?? null;
        $reaction = $options['reaction'] ?? null;

        $rawError = mb_strtolower(
            trim((string) $this->provider_error)
        );

        $errorCode = null;

        if ($rawError !== '') {
            $errorCode = match (true) {
                in_array(rtrim($rawError, '.'), [
                    'url không hợp lệ',
                    'link không hợp lệ',
                    'invalid url',
                    'invalid link',
                    'liên kết không hợp lệ',
                ], true) => 'invalid_target',

                in_array($this->status, [
                    'cancelled', 'canceled', 'failed',
                ], true) => 'order_failed',

                default => 'order_review',
            };
        }

        return [
            'id' => $this->id,
            'code' => $this->code,
            'social_service_id' => $this->social_service_id,
            'target' => $this->target,
            'quantity' => $this->quantity,
            'sell_amount' => $this->sell_amount,
            'has_promotion' => $promotion !== null,
            'promotion_code' => $promotion?->code_snapshot,
            'original_amount' => $promotion
                ? $promotion->original_amount : $this->sell_amount,
            'discount_amount' => $promotion
                ? $promotion->discount_amount : '0.0000',
            'status' => $this->status,
            'customer_error_code' => $errorCode,
            'start_count' => $this->start_count,
            'remains' => $this->remains,
            'refunded_amount' => $this->refunded_amount,
            'order_options' => [
                'comments' => is_string($comments)
                    ? $comments : null,
                'reaction' => is_string($reaction)
                    ? $reaction : null,
            ],
            'submitted_at' => $this->submitted_at,
            'completed_at' => $this->completed_at,
            'last_synced_at' => $this->last_synced_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'service' => $this->relationLoaded('service')
                && $this->service
                ? $this->service->only([
                    'id',
                    'code',
                    'name',
                    'platform',
                    'category',
                ])
                : null,
        ];
    }
}
