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
                    'category' => mb_substr((string) ($product['category_key'] ?? 'other'), 0, 100),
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
                        'name', 'category', 'cost_vnd', 'stock', 'available', 'requires_note', 'synced_at', 'updated_at',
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
        $text = mb_strtolower($name.' '.$category);
        if (str_contains($text, 'adobe')) {
            return ['plan' => 'Creative Cloud Pro cá nhân', 'price' => '33,99 USD/tháng', 'terms' => 'Việt Nam; cam kết năm, trả theo tháng, gồm VAT', 'url' => 'https://www.adobe.com/vn_vi/creativecloud/pro/plans.html', 'checked_at' => '2027-01-02'];
        }
        if (str_contains($text, 'chatgpt') && str_contains($text, 'plus')) {
            return ['plan' => 'ChatGPT Plus', 'price' => '20 USD/tháng', 'terms' => 'Cá nhân; thanh toán hàng tháng; giá địa phương có thể khác', 'url' => 'https://help.openai.com/en/articles/6950777-what-is-chatgpt-plus', 'checked_at' => '2027-01-02'];
        }
        if (str_contains($text, 'claude') && preg_match('/\bpro\b/u', $text)) {
            return ['plan' => 'Claude Pro', 'price' => '20 USD/tháng', 'terms' => 'Cá nhân; giá Mỹ, thanh toán tháng; thuế và khu vực có thể khác', 'url' => 'https://support.claude.com/en/articles/8325606-what-is-the-pro-plan', 'checked_at' => '2027-01-02'];
        }

        return null;
    }
}
