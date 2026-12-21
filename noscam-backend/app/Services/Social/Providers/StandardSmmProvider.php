<?php

namespace App\Services\Social\Providers;

use App\Services\Social\SocialProviderInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class StandardSmmProvider implements SocialProviderInterface
{
    public function __construct(
        protected string $apiUrl,
        protected string $apiKey
    ) {
    }

    protected function request(array $data): array
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException(
                'Provider chưa có API key.'
            );
        }

        // Không retry thao tác tạo đơn vì Provider có thể
        // đã nhận đơn dù phản hồi bị timeout.
        $isCreateOrder = in_array(
            $data['action'] ?? null,
            ['add', 'add_vip'],
            true
        );

        $request = Http::asForm()
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(
                $isCreateOrder && PHP_SAPI === 'cli'
                    ? 180
                    : 30
            );

        // Retry only explicitly read-only operations.
        if (in_array(
            $data['action'] ?? null,
            ['services', 'balance', 'status', 'refill_status'],
            true
        )) {
            $request = $request->retry(2, 500);
        }

        $response = $request->post(
                $this->apiUrl,
                array_merge(
                    [
                        'key' => $this->apiKey,
                    ],
                    $data
                )
            );

        $json = $response->json();

        if (
            $isCreateOrder
            && (
                !$response->successful()
                || !is_array($json)
                || !empty($json['error'])
                || (
                    empty($json['order'])
                    && empty($json['order_id'])
                    && empty($json['id'])
                )
            )
        ) {
            \Illuminate\Support\Facades\Log::warning(
                'social_provider_create_response_diagnostic',
                [
                    'driver_class' => static::class,
                    'http_status' => $response->status(),
                    'json_valid' => is_array($json),
                    'has_error' => is_array($json)
                        && array_key_exists('error', $json),
                    'has_message' => is_array($json)
                        && array_key_exists('message', $json),
                    'has_order' => !empty($json['order']),
                    'has_order_id' => !empty($json['order_id']),
                    'has_id' => !empty($json['id']),
                    'has_data' => !empty($json['data']),
                    'known_balance_error' =>
                        is_string($json['error'] ?? null)
                        && \App\Services\Social\ProviderInsufficientBalanceException::matches(
                            $json['error']
                        ),
                ]
            );
        }


        if (!is_array($json)) {
            throw new RuntimeException(
                'Provider trả về dữ liệu không hợp lệ.'
            );
        }

        // NOSCAM_CONFIRMED_INSUFFICIENT_BALANCE_V1
        if (
            $isCreateOrder
            && $response->successful()
            && is_string($json['error'] ?? null)
            && empty($json['order'])
            && empty($json['order_id'])
            && empty($json['id'])
            && empty($json['data'])
            && \App\Services\Social\ProviderInsufficientBalanceException::matches($json['error'])
        ) {
            throw new \App\Services\Social\ProviderInsufficientBalanceException(
                $json['error']
            );
        }

        if (!$response->successful()) {
            throw new RuntimeException(
                $json['error']
                    ?? $json['message']
                    ?? (
                        'Provider HTTP error: '
                        . $response->status()
                    )
            );
        }

        // API V2 có thể trả HTTP 200
        // nhưng body vẫn chứa error.
        if (!empty($json['error'])) {
            throw new RuntimeException(
                (string) $json['error']
            );
        }

        return $json;
    }

    public function balance(): array
    {
        return $this->request([
            'action' => 'balance',
        ]);
    }

    public function services(): array
    {
        return $this->request([
            'action' => 'services',
        ]);
    }

    public function createOrder(
        string $serviceId,
        string $target,
        int $quantity,
        array $options = []
    ): array {
        $payload = [
            'action' => 'add',
            'service' => $serviceId,
            'link' => $target,
            'quantity' => $quantity,
        ];

        // Các field đặc biệt như:
        // comments, reaction, video_length,
        // minutes, owner_link, note...
        foreach ($options as $key => $value) {
            if (
                $value !== null
                && $value !== ''
            ) {
                $payload[$key] = $value;
            }
        }

        return $this->request(
            $payload
        );
    }

    public function orderStatus(
        string $orderId
    ): array {
        return $this->request([
            'action' => 'status',
            'order' => $orderId,
        ]);
    }

    public function refill(
        string $orderId
    ): array {
        return $this->request([
            'action' => 'refill',
            'order' => $orderId,
        ]);
    }

    public function cancel(
        string $orderId
    ): array {
        return $this->request([
            'action' => 'cancel',
            'order' => $orderId,
        ]);
    }

    public function numericFacebookUid(
        string $link
    ): array {
        return $this->request([
            'action' => 'get_numeric_uid',
            'link' => $link,
        ]);
    }

    public function createVipOrder(
        string $serviceId,
        string $target,
        int $quantity,
        int $days,
        array $options = []
    ): array {
        return $this->request(
            array_merge(
                [
                    'action' => 'add_vip',
                    'service' => $serviceId,
                    'link' => $target,
                    'quantity' => $quantity,
                    'days' => $days,
                ],
                $options
            )
        );
    }
}
