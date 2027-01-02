<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DigitalResourceProvider
{
    public const BASE = 'https://trungtammmo.vn/api/external/resources';

    public function configured(): bool
    {
        return trim((string) config('services.trungtammmo_resources.key')) !== '';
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

    private function request(string $method, string $path, array $data = [], array $headers = []): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Chưa cấu hình API Key TrungTamMMO.');
        }
        // No automatic retry, redirects, or provider body in errors/logs.
        $client = Http::acceptJson()->withHeaders(array_merge([
            'x-api-key' => (string) config('services.trungtammmo_resources.key'),
        ], $headers))->connectTimeout(10)->timeout($method === 'POST' ? 120 : 30)->withoutRedirecting();

        try {
            $response = $method === 'POST'
                ? $client->post(self::BASE.$path, $data)
                : $client->get(self::BASE.$path, $data);
        } catch (ConnectionException) {
            throw new RuntimeException('Không kết nối được TrungTamMMO; chưa xác định kết quả.');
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
