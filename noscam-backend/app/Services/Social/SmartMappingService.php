<?php

namespace App\Services\Social;

use App\Models\SocialProviderService;

class SmartMappingService
{
    public function __construct(
        private SocialServiceClassifier $classifier
    ) {}

    public function suggest(
        SocialProviderService $source,
        int $limit = 10
    ): array {
        $source->loadMissing(['provider', 'service']);

        $provider = $source->provider;
        $service = $source->service;

        if (
            !$provider ||
            !$service ||
            $provider->status !== 'active'
        ) {
            return [];
        }

        $driver = (string) $provider->driver;

        $factor =
            (float) ($provider->exchange_rate_to_vnd ?: 1)
            * (float) ($provider->price_multiplier ?: 1)
            * ($driver === 'vietnamfb' ? 1000 : 1);

        $candidates = SocialProviderService::query()
            ->where('social_provider_id', $source->social_provider_id)
            ->where('id', '!=', $source->id)
            ->where('is_active', true)
            ->where('provider_availability', 'available')
            ->with('service:id,name')
            ->get();

        return $this->rank(
            $this->record($source),
            $candidates->map(
                fn ($row) => $this->record($row)
            ),
            [
                'platform' => $service->platform,
                'category' => $service->category,
                'min_quantity' => $service->min_quantity,
                'max_quantity' => $service->max_quantity,
                'sell_price_per_1000' =>
                    $service->sell_price_per_1000,
            ],
            $driver,
            $factor,
            $limit,
            true
        );
    }

    private function record(
        SocialProviderService $row
    ): array {
        $attributes = $row->getAttributes();

        return array_merge($attributes, [
            'provider_data' => $row->provider_data ?? [],
            'mapped_service_name' => $row->service?->name,
            'is_active' => (bool) $row->is_active,

            'catalog_fresh' =>
                $row->last_synced_at !== null
                && $row->last_synced_at->gte(
                    now()->subMinutes(30)
                ),

            'price_fresh' =>
                array_key_exists('price_checked_at', $attributes)
                && $row->price_checked_at !== null
                && $row->price_checked_at->gte(
                    now()->subMinutes(15)
                ),
        ]);
    }

    public function rank(
        array $source,
        iterable $candidates,
        array $service,
        string $driver,
        float $factor = 1,
        int $limit = 10,
        bool $includeMapped = false
    ): array {
        $results = [];

        if (
            !is_finite($factor) ||
            $factor <= 0 ||
            empty($source['social_provider_id']) ||
            empty($source['social_service_id'])
        ) {
            return [];
        }

        $old = $this->metadata($source);

        $platform = strtolower(
            (string) ($service['platform'] ?? '')
        );

        $category = strtolower(
            (string) ($service['category'] ?? '')
        );

        foreach ($candidates as $candidate) {
            if (
                (string) ($source['social_provider_id'] ?? '')
                    !==
                (string) ($candidate['social_provider_id'] ?? '')
                ||
                (string) ($source['id'] ?? '')
                    ===
                (string) ($candidate['id'] ?? '')
                ||
                (string) ($source['provider_service_id'] ?? '')
                    ===
                (string) ($candidate['provider_service_id'] ?? '')
                ||
                empty($candidate['is_active'])
                ||
                ($candidate['provider_availability'] ?? '')
                    !== 'available'
            ) {
                continue;
            }

            $mapped = $candidate['social_service_id'] ?? null;

            $sharedMapping =
                $mapped !== null &&
                (string) $mapped !==
                    (string) $source['social_service_id'];

            if ($sharedMapping && !$includeMapped) {
                continue;
            }

            $new = $this->metadata($candidate);

            $warnings = [];
            $reasons = ['Cùng provider'];

            if ($sharedMapping) {
                $warnings[] =
                    'Server đang được dịch vụ khác sử dụng. Không được thay đổi mapping hiện tại.';
            }

            if ($driver === 'vietnamfb') {
                $oldGroup = $this->legacyGroup($source);
                $newGroup = $this->legacyGroup($candidate);

                if (
                    $oldGroup === '' ||
                    $oldGroup !== $newGroup
                ) {
                    continue;
                }

                $reasons[] = 'Cùng nhóm server VietnamFB';
                $warnings[] =
                    'Cần xác minh thông số kênh VietnamFB Legacy';

                if (
                    $platform !== '' &&
                    $new['platform'] !== 'other' &&
                    $new['platform'] !== $platform
                ) {
                    continue;
                }
            } else {
                if (
                    $platform === '' ||
                    $category === '' ||
                    $new['platform'] !== $platform ||
                    $new['category'] !== $category ||
                    $old['platform'] !== $platform ||
                    $old['category'] !== $category
                ) {
                    continue;
                }

                $reasons[] = 'Cùng nền tảng và loại dịch vụ';
            }

            if (
                $old['type'] !== '' &&
                $new['type'] !== '' &&
                $old['type'] !== $new['type']
            ) {
                continue;
            }

            if ($old['post_counts'] !== $new['post_counts']) {
                continue;
            }

            if ($old['modes'] !== $new['modes']) {
                continue;
            }

            if (
                $old['scope'] !== [] &&
                $new['scope'] !== [] &&
                $old['scope'] !== $new['scope']
            ) {
                continue;
            }

            if ($old['scope'] !== $new['scope']) {
                $warnings[] =
                    'Chưa xác minh tương đương đối tượng tương tác';
            }

            if ($old['type'] === '' || $new['type'] === '') {
                $warnings[] = 'Thiếu thông tin loại đầu vào';
            }

            $cost = (float) (
                $candidate['cost_price_per_1000'] ?? 0
            ) * $factor;

            $oldCost = (float) (
                $source['cost_price_per_1000'] ?? 0
            ) * $factor;

            if (!is_finite($cost) || $cost <= 0) {
                continue;
            }

            $sell = (float) (
                $service['sell_price_per_1000'] ?? 0
            );

            $min = (int) ($candidate['min_quantity'] ?? 0);
            $max = (int) ($candidate['max_quantity'] ?? 0);

            $wantedMin = (int) (
                $service['min_quantity'] ?? 0
            );

            $wantedMax = (int) (
                $service['max_quantity'] ?? 0
            );

            $rangeKnown =
                $min > 0 &&
                $max >= $min &&
                $wantedMin > 0 &&
                $wantedMax >= $wantedMin;

            if (
                $rangeKnown &&
                $driver !== 'vietnamfb' &&
                (
                    $max < $wantedMin ||
                    $min > $wantedMax
                )
            ) {
                continue;
            }

            $rangeFull =
                $rangeKnown &&
                $driver !== 'vietnamfb' &&
                $min <= $wantedMin &&
                $max >= $wantedMax;

            $score = 30;

            $score += 30 * $this->similarity(
                $old['name'],
                $new['name']
            );

            $score += 15 * $this->similarity(
                $old['description'],
                $new['description']
            );

            if (
                $old['type'] !== '' &&
                $old['type'] === $new['type']
            ) {
                $score += 5;
            }

            if ($rangeFull) {
                $score += 5;
                $reasons[] = 'Đáp ứng toàn bộ min/max';
            } else {
                $warnings[] =
                    'Giới hạn số lượng chưa tương đương hoặc chưa xác minh';
            }

            if (
                $old['refill'] !== null &&
                $new['refill'] !== null &&
                $old['refill'] === $new['refill']
            ) {
                $score += 5;

                $reasons[] =
                    'Cùng trạng thái hỗ trợ refill';
            } else {
                $warnings[] =
                    'Bảo hành/refill khác hoặc chưa xác minh';
            }

            if ($oldCost > 0 && is_finite($oldCost)) {
                $score += 10 * (
                    min($cost, $oldCost)
                    / max($cost, $oldCost)
                );
            }

            if ($sell <= 0 || $cost >= $sell) {
                $warnings[] =
                    'Không có lãi gộp dương theo giá vốn hiện tại';
            } else {
                $reasons[] = 'Có lãi gộp trước chi phí khác';
            }

            if (
                empty($candidate['catalog_fresh']) ||
                empty($candidate['price_fresh'])
            ) {
                $warnings[] =
                    'Catalog hoặc giá vốn chưa được xác minh gần đây';
            }

            $results[] = [
                'id' => $candidate['id'],
                'social_provider_id' =>
                    $candidate['social_provider_id'],
                'provider_service_id' =>
                    $candidate['provider_service_id'],
                'provider_service_name' =>
                    $candidate['provider_service_name'] ?? '',
                'score' => (int) round(
                    min($warnings === [] ? 95 : 85, $score)
                ),
                'financially_eligible' => $sell > $cost,
                'cost_per_1000' => round($cost, 4),
                'old_cost_per_1000' => round($oldCost, 4),
                'mapped_service_id' => $mapped,
                'mapped_service_name' =>
                    $candidate['mapped_service_name'] ?? null,
                'is_shared_mapping' => $sharedMapping,
                'old_gross_profit_per_1000' =>
                    round($sell - $oldCost, 4),
                'suggested_sell_per_1000' =>
                    SmartMappingPricing::recommend(
                        $sell,
                        $oldCost,
                        $cost
                    ),
                'sell_per_1000' => round($sell, 4),
                'gross_profit_per_1000' =>
                    round($sell - $cost, 4),
                'min_quantity' => $min,
                'max_quantity' => $max,
                'range_verified' => $rangeFull,
                'reasons' => array_values(array_unique($reasons)),
                'warnings' => array_values(array_unique($warnings)),
                'requires_review' => true,
                'auto_replace_allowed' => false,
            ];
        }

        usort(
            $results,
            fn ($a, $b) =>
                ($b['financially_eligible'] <=> $a['financially_eligible'])
                ?: ($b['score'] <=> $a['score'])
                ?: ($a['cost_per_1000'] <=> $b['cost_per_1000'])
                ?: ($a['id'] <=> $b['id'])
        );

        return array_slice(
            $results,
            0,
            max(1, min(50, $limit))
        );
    }

    private function legacyGroup(array $row): string
    {
        $id = strtoupper(
            (string) ($row['provider_service_id'] ?? '')
        );

        return str_contains($id, ':')
            ? explode(':', $id, 2)[0]
            : '';
    }

    private function metadata(array $row): array
    {
        $data = $row['provider_data'] ?? [];

        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        $data = is_array($data) ? $data : [];

        $name = $this->normalize(
            (string) ($row['provider_service_name'] ?? '')
        );

        $description = $this->normalize(
            (string) ($data['description'] ?? $data['desc'] ?? '')
        );

        $classification = $this->classifier->classify(
            $name . ' '
        );

        $categoryText = $this->normalize(
            (string) ($data['category'] ?? '')
        );

        if ($classification['platform'] === 'other') {
            $classification['platform'] =
                $this->classifier->platform(
                    $categoryText . ' '
                    . $this->normalize(
                        (string) ($data['platform'] ?? '')
                    )
                );
        }

        if ($classification['category'] === 'other') {
            $classification['category'] =
                $this->classifier->category(
                    $categoryText . ' '
                );
        }

        $refill = array_key_exists('refill', $data)
            ? filter_var(
                $data['refill'],
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            )
            : null;

        return [
            'name' => $name,
            'description' => $description,
            'platform' => $classification['platform'],
            'category' => $classification['category'],
            'type' => $this->normalize(
                (string) ($data['type'] ?? '')
            ),
            'refill' => $refill,
            'post_counts' => $this->postCountSignature(
                (string) ($row['provider_service_name'] ?? '')
            ),
            'modes' => $this->matchingWords(
                $name,
                ['auto', 'custom', 'multi', 'random']
            ),
            'scope' => $this->matchingWords(
                $name,
                [
                    'story', 'reel', 'live', 'page',
                    'profile', 'video', 'post',
                    'channel', 'group'
                ]
            ),
        ];
    }

    private function postCountSignature(
        string $name
    ): array {
        preg_match_all(
            '/\b(?:last|latest)\s+(\d[\d,.]*)\s+(posts?|videos?|reels?|stories?)\b/iu',
            $name,
            $matches,
            PREG_SET_ORDER
        );

        $signature = [];

        foreach ($matches as $match) {
            $number = preg_replace('/[,.]/', '', $match[1]);
            $unit = strtolower($match[2]);

            $unit = match ($unit) {
                'posts' => 'post',
                'videos' => 'video',
                'reels' => 'reel',
                'stories' => 'story',
                default => $unit,
            };

            $signature[] = $number . ':' . $unit;
        }

        sort($signature);

        return array_values(array_unique($signature));
    }

    private function matchingWords(
        string $text,
        array $words
    ): array {
        return array_values(
            array_filter(
                $words,
                fn ($word) =>
                    preg_match(
                        '/\b' . preg_quote($word, '/') . '\b/u',
                        $text
                    ) === 1
            )
        );
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(strip_tags($value));

        $value = preg_replace(
            '/[^\p{L}\p{N}]+/u',
            ' ',
            $value
        ) ?? '';

        return trim($value);
    }

    private function words(string $value): array
    {
        $value = preg_replace(
            '/\b(?:server|sv|kenh|kênh)\s*\d+\b/u',
            '',
            $value
        ) ?? '';

        $parts = preg_split(
            '/\s+/u',
            trim($value),
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: [];

        return array_values(array_unique(
            array_filter(
                $parts,
                fn ($word) =>
                    mb_strlen($word) > 1 &&
                    !is_numeric($word)
            )
        ));
    }

    private function similarity(
        string $a,
        string $b
    ): float {
        $left = $this->words($a);
        $right = $this->words($b);

        $union = array_unique(
            array_merge($left, $right)
        );

        if ($left === [] || $right === [] || $union === []) {
            return 0;
        }

        return count(array_intersect($left, $right))
            / count($union);
    }
}
