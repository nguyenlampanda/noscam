<?php

namespace App\Services;

use App\Exceptions\DigitalResourceRejected;
use App\Models\DigitalOrder;
use App\Models\DigitalService;
use App\Models\User;
use App\Services\Social\WalletService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DigitalResourceCheckout
{
    public function __construct(private DigitalResourceProvider $provider, private WalletService $wallet) {}

    public static function availability(?object $row): string
    {
        if (! $row || ! $row->available || (int) $row->stock === 0 && $row->stock !== null) {
            return 'out_of_stock';
        }
        if (DigitalOfficialPricing::reviewReason($row->name) || ! $row->sell_vnd || $row->sell_vnd < $row->cost_vnd || Carbon::parse($row->synced_at)->lt(now()->subMinutes(15))
            || ! config('services.trungtammmo_resources.purchases_enabled') || ! app(DigitalResourceProvider::class)->configured()) {
            return 'unavailable';
        }

        return 'available';
    }

    public function checkout(User $user, int $serviceId, string $key, int $expectedPrice, ?string $email): DigitalOrder
    {
        $hash = hash('sha256', json_encode([$serviceId, $expectedPrice, $email], JSON_THROW_ON_ERROR));

        // User row serializes simultaneous requests with the same key before wallet debit.
        return DB::transaction(function () use ($user, $serviceId, $key, $expectedPrice, $email, $hash) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing = DigitalOrder::query()->where('user_id', $user->id)->where('idempotency_key', $key)->first();
            if ($existing) {
                if (! $existing->provider_resource_id || ! hash_equals((string) $existing->request_hash, $hash)) {
                    throw ValidationException::withMessages(['order' => 'Mã yêu cầu đã được sử dụng.']);
                }

                return $existing;
            }
            $service = DigitalService::query()->whereKey($serviceId)->lockForUpdate()->firstOrFail();
            $row = DB::table('digital_provider_resources')->where('id', $service->provider_resource_id)->lockForUpdate()->first();
            if (! $service->is_active || ! $row || self::availability($row) !== 'available' || $service->name !== $row->name) {
                throw ValidationException::withMessages(['service_id' => 'Sản phẩm hiện không thể mua.']);
            }
            if ((int) $row->sell_vnd !== $expectedPrice || (int) $service->price_vnd !== $expectedPrice) {
                throw ValidationException::withMessages(['price' => 'Giá đã thay đổi. Vui lòng tải lại.']);
            }
            if ($row->requires_note && ! $email) {
                throw ValidationException::withMessages(['email' => 'Cần email tài khoản nhận nâng cấp.']);
            }
            if (! $row->requires_note && $email) {
                throw ValidationException::withMessages(['email' => 'Sản phẩm không yêu cầu email.']);
            }
            $order = new DigitalOrder;
            $order->forceFill([
                'user_id' => $user->id, 'idempotency_key' => $key, 'request_hash' => $hash,
                'digital_service_id' => $serviceId, 'status' => 'processing', 'pricing_type' => 'fixed',
                'request_data' => $email ? ['email' => $email] : [], 'amount_vnd' => $expectedPrice,
                'payment_status' => 'paid', 'paid_at' => now(), 'provider_resource_id' => $row->id,
                'resource_product_id' => $row->product_id, 'resource_max_cost' => $row->cost_vnd,
                'resource_state' => 'queued', 'resource_request_key' => 'noscam-'.Str::uuid(),
            ])->save();
            try {
                $this->wallet->debit($user, $expectedPrice, 'order', DigitalOrder::class, $order->id, 'Thanh toán tài nguyên #'.$order->id, meta: ['source' => 'digital_order', 'payment_method' => 'wallet']);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['payment' => 'Không thể thanh toán bằng ví. Kiểm tra số dư.']);
            }

            return $order;
        }, 3);
    }

    public function process(int $id): void
    {
        Cache::lock('digital-resource-order:'.$id, 240)->get(function () use ($id) {
            $order = DigitalOrder::find($id);
            if (! $order || ! $order->provider_resource_id || $order->payment_status !== 'paid' || $order->status !== 'processing') {
                return;
            }
            $key = $order->resource_request_key;
            if (! $key) {
                $this->touch($order, 'unknown');

                return;
            }
            if ($order->resource_state !== 'queued') {
                // Once the POST may have been sent, never submit a second purchase automatically.
                try {
                    $this->apply($order, $this->provider->order($key));
                } catch (RuntimeException) {
                    $this->touch($order, 'unknown');
                }

                return;
            }
            if (! config('services.trungtammmo_resources.purchases_enabled') || ! $this->provider->configured() || $order->created_at->lt(now()->subMinutes(15))) {
                $this->refund($order);

                return;
            }
            $this->touch($order, 'queued');
            $row = DB::table('digital_provider_resources')->where('id', $order->provider_resource_id)->first();
            if (! $row || DigitalOfficialPricing::reviewReason($row->name) || ! DigitalService::whereKey($order->digital_service_id)->where('is_active', true)->where('name', $row->name)->exists()) {
                $this->refund($order);

                return;
            }
            try {
                $live = $this->provider->product($order->resource_product_id);
                $data = $live['data'] ?? [];
                if (($live['live'] ?? null) !== true || ($data['product_id'] ?? null) !== $order->resource_product_id || ($data['currency'] ?? null) !== 'VND') {
                    return; // No purchase on stale or malformed response.
                }
                $price = filter_var($data['price'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($price === false) {
                    return;
                }
                if (($data['name'] ?? null) !== $row->name || ($live['sales_open'] ?? false) !== true || ($data['sellable'] ?? false) !== true || ($data['in_stock'] ?? false) !== true || $price > $order->resource_max_cost) {
                    $this->refund($order); // Definitively no POST has been sent.

                    return;
                }
                if ((bool) ($data['requires_note'] ?? false) !== ! empty($order->request_data['email'])) {
                    $this->refund($order);

                    return;
                }
                $balance = $this->provider->balance();
                if (($balance['currency'] ?? null) !== 'VND' || ! is_int($balance['balance'] ?? null)) {
                    return;
                }
                if ($balance['balance'] < $price) {
                    $this->refund($order);

                    return;
                }
            } catch (RuntimeException) {
                // Safe to retry read-only preflight later, not a purchase.
                return;
            }
            // Persist uncertainty before leaving the process. A crash after this must only reconcile.
            $claimed = DigitalOrder::query()->whereKey($id)->where('resource_state', 'queued')->where('payment_status', 'paid')->where('status', 'processing')->update(['resource_state' => 'submitting', 'resource_checked_at' => now()]);
            if ($claimed !== 1) {
                return;
            }
            try {
                $this->apply($order, $this->provider->buy($order->resource_product_id, $order->resource_max_cost, $key, $order->request_data['email'] ?? null));
            } catch (DigitalResourceRejected $e) {
                $this->refund($order);
            } catch (RuntimeException) {
                $this->touch($order, 'unknown');
            }
        });
    }

    private function touch(DigitalOrder $order, string $state): void
    {
        DigitalOrder::query()->whereKey($order->id)->where('status', 'processing')->where('payment_status', 'paid')->update(['resource_state' => $state, 'resource_checked_at' => now()]);
    }

    private function apply(DigitalOrder $order, array $response): void
    {
        $data = $response['data'] ?? [];
        $code = $data['order_code'] ?? null;
        if (! is_string($code) || $code === '' || strlen($code) > 100 || ($data['product_id'] ?? null) !== $order->resource_product_id || ($data['currency'] ?? null) !== 'VND'
            || ($order->resource_order_code && $order->resource_order_code !== $code)) {
            $this->touch($order, 'unknown');

            return;
        }
        if (($data['status'] ?? null) === 'refunded') {
            $this->refund($order, $code);

            return;
        }
        $delivery = $data['delivery_content'] ?? null;
        DB::transaction(function () use ($order, $data, $code, $delivery) {
            $locked = DigitalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'processing' || $locked->payment_status !== 'paid') {
                return;
            }
            $locked->resource_order_code = $code;
            $locked->resource_checked_at = now();
            if (($data['status'] ?? null) === 'completed' && is_string($delivery) && trim($delivery) !== '') {
                $locked->resource_delivery = $delivery;
                $locked->resource_state = 'completed';
                $locked->status = 'completed';
                $locked->completed_at = now();
            } else {
                $locked->resource_state = ($data['status'] ?? null) === 'processing' ? 'processing' : 'unknown';
            }
            $locked->save();
        });
    }

    private function refund(DigitalOrder $order, ?string $code = null): void
    {
        DB::transaction(function () use ($order, $code) {
            $locked = DigitalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->payment_status !== 'paid' || $locked->status !== 'processing') {
                return;
            }
            $this->wallet->credit($locked->user, (float) $locked->amount_vnd, 'refund', DigitalOrder::class, $locked->id, 'Hoàn tiền tài nguyên #'.$locked->id, meta: ['source' => 'digital_order']);
            $locked->forceFill(['payment_status' => 'refunded', 'status' => 'cancelled', 'resource_state' => 'refunded', 'resource_order_code' => $code ?? $locked->resource_order_code, 'resource_checked_at' => now()])->save();
        }, 3);
    }
}
