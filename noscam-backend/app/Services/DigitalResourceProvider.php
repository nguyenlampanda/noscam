<?php

namespace App\Services;

use App\Exceptions\DigitalResourceRejected;
use App\Models\DigitalResourceCredential;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DigitalResourceProvider
{
    public const BASE = 'https://trungtammmo.vn/api/external/resources';

    public function configured(): bool
    {
        return $this->effectiveKey() !== '';
    }

    private function effectiveKey(): string
    {
        return trim((string) (DigitalResourceCredential::find(1)?->api_key ?? config('services.trungtammmo_resources.key')));
    }

    /** Check a candidate credential without changing stored state or making a purchase. */
    public function testKey(#[\SensitiveParameter] string $key): array
    {
        return $this->request('GET', '/balance', candidateKey: $key);
    }

    public function catalog(): array
    {
        return $this->request('GET', '/catalog');
    }

    public function product(string $id): array
    {
        return $this->request('GET', '/product', ['product_id' => $id]);
    }

    public function balance(): array
    {
        return $this->request('GET', '/balance');
    }

    public function order(string $idempotencyKey): array
    {
        return $this->request('GET', '/order', ['idempotency_key' => $idempotencyKey]);
    }

    public function status(array $codes): array
    {
        if ($codes === [] || count($codes) > 50) {
            throw new RuntimeException('Danh sách phải có từ 1 đến 50 đơn.');
        }

        return $this->request('GET', '/status', ['orders' => implode(',', $codes)]);
    }

    public function orders(int $page = 1): array
    {
        return $this->request('GET', '/orders', ['page' => max(1, $page), 'limit' => 100, 'source' => 'api']);
    }

    public function buy(string $id, int $maxPrice, string $key, ?string $note = null): array
    {
        if (! config('services.trungtammmo_resources.purchases_enabled', false)) {
            throw new RuntimeException('Chức năng mua tài nguyên chưa được bật.');
        }
        if ($id === '' || $maxPrice <= 0 || ! preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $key)) {
            throw new RuntimeException('Thông tin mua tài nguyên không hợp lệ.');
        }

        return $this->request('POST', '/order', array_filter([
            'product_id' => $id, 'max_price' => $maxPrice, 'note' => $note,
        ], fn ($value) => $value !== null), ['Idempotency-Key' => $key]);
    }

    private function request(string $method, string $path, array $data = [], array $headers = [], #[\SensitiveParameter] ?string $candidateKey = null): array
    {
        $key = $candidateKey ?? $this->effectiveKey();
        if ($key === '') {
            throw new RuntimeException('Chưa cấu hình API Key TrungTamMMO.');
        }
        // No automatic retry, redirects, or provider body in errors/logs.
        $client = Http::acceptJson()->withHeaders(array_merge([
            'x-api-key' => $key,
        ], $headers))->connectTimeout(10)->timeout($method === 'POST' ? 120 : 30)->withoutRedirecting();

        try {
            $response = $method === 'POST'
                ? $client->post(self::BASE.$path, $data)
                : $client->get(self::BASE.$path, $data);
        } catch (ConnectionException) {
            throw new RuntimeException('Không kết nối được TrungTamMMO; chưa xác định kết quả.');
        }

        if ($method === 'POST' && $path === '/order') {
            $body = $response->json();
            $noCharge = [400 => ['VALIDATION_ERROR', 'NOTE_REQUIRED'], 401 => ['MISSING_API_KEY', 'INVALID_API_KEY'], 402 => ['INSUFFICIENT_BALANCE'], 403 => ['KEY_DISABLED', 'ACCOUNT_INACTIVE'], 404 => ['PRODUCT_NOT_FOUND'], 409 => ['OUT_OF_STOCK', 'PRICE_CHANGED', 'REFUNDED'], 429 => ['RATE_LIMITED'], 503 => ['SALES_PAUSED']];
            if (is_array($body) && ($body['success'] ?? null) === false && in_array($body['code'] ?? null, $noCharge[$response->status()] ?? [], true)) {
                throw new DigitalResourceRejected('Nguồn xác nhận không có giao dịch thành công.');
            }
        }

        return $this->decode($response);
    }

    private function decode(Response $response): array
    {
        $body = $response->json();
        if (! $response->successful() || ! is_array($body) || ($body['success'] ?? null) !== true) {
            throw new RuntimeException('TrungTamMMO phản hồi không thành công (HTTP '.$response->status().').');
        }

        return $body;
    }
}
