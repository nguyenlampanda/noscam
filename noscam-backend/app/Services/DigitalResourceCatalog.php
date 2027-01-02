<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DigitalResourceCatalog
{
    public function __construct(private DigitalResourceProvider $provider) {}

    public function sync(): int
    {
        $result = Cache::lock('digital-resources:trungtammmo:catalog', 90)->get(function () {
            $catalog = $this->provider->catalog();
            $products = $catalog['products'] ?? null;
            if (! is_array($products) || ! array_is_list($products)
                || ! is_bool($catalog['sales_open'] ?? null)
                || (isset($catalog['total']) && (int) $catalog['total'] !== count($products))) {
                throw new RuntimeException('Danh mục nguồn không đầy đủ hoặc không hợp lệ.');
            }

            $now = now();
            $rows = [];
            foreach ($products as $product) {
                if (! is_array($product)) {
                    throw new RuntimeException('Sản phẩm nguồn không hợp lệ.');
                }
                $id = $product['product_id'] ?? null;
                $name = $product['name'] ?? null;
                $price = filter_var($product['price'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (! is_string($id) || trim($id) === '' || strlen($id) > 100
                    || ! is_string($name) || trim($name) === '' || $price === false
                    || ($product['currency'] ?? 'VND') !== 'VND' || isset($rows[$id])) {
                    throw new RuntimeException('Sản phẩm nguồn không hợp lệ; chưa cập nhật danh mục.');
                }
                $stock = filter_var($product['available_stock'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                $rows[$id] = [
                    'provider' => 'trungtammmo',
                    'product_id' => $id,
                    'name' => mb_substr($name, 0, 255),
                    'category' => DigitalOfficialPricing::category($name, mb_substr((string) ($product['category_key'] ?? 'other'), 0, 100)),
                    'source_category' => mb_substr((string) ($product['category_key'] ?? 'other'), 0, 100),
                    'source_description' => is_string($product['description'] ?? null) ? mb_substr($product['description'], 0, 12000) : null,
                    'source_url' => is_string($product['url'] ?? null) && str_starts_with($product['url'], 'https://trungtammmo.vn/') ? mb_substr($product['url'], 0, 1000) : null,
                    'cost_vnd' => $price,
                    'stock' => $stock === false ? null : $stock,
                    'available' => $catalog['sales_open'] && ($product['in_stock'] ?? false) === true
                        && ($product['sellable'] ?? true) === true && $stock !== 0,
                    'requires_note' => ($product['requires_note'] ?? false) === true,
                    'synced_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::transaction(function () use ($rows) {
                DB::table('digital_provider_resources')->where('provider', 'trungtammmo')->update(['available' => false]);
                foreach (array_chunk(array_values($rows), 100) as $chunk) {
                    DB::table('digital_provider_resources')->upsert($chunk, ['provider', 'product_id'], [
                        'name', 'category', 'source_category', 'source_description', 'source_url', 'cost_vnd', 'stock', 'available', 'requires_note', 'synced_at', 'updated_at',
                    ]);
                }
            });

            return count($rows);
        });

        if ($result === false) {
            throw new RuntimeException('Đang đồng bộ danh mục; vui lòng thử lại sau.');
        }

        return $result;
    }

    /** Official pricing references are candidates, not a confirmation of equivalent entitlement. */
    public static function reference(string $name, string $category): ?array
    {
        return DigitalOfficialPricing::reference($name, $category);
    }
}
