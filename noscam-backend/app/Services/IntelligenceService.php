<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class IntelligenceService
{
    public const SOURCES = [
        'hatinh' => [
            'name' => 'Trang thông tin điện tử Công an tỉnh Hà Tĩnh',
            'url' => 'https://congan.hatinh.gov.vn/an-ninh-trat-tu/canh-bao-lua-dao',
            'host' => 'congan.hatinh.gov.vn',
            'hosts' => ['congan.hatinh.gov.vn'],
            'pattern' => '~^/bai-viet/[a-z0-9-]+-[0-9]+$~D',
        ],
        'nghean' => [
            'name' => 'Trang Thông tin điện tử Công an tỉnh Nghệ An',
            'url' => 'https://congan.nghean.gov.vn/thong-tin-chuyen-de/canh-bao-toi-pham/',
            'host' => 'congan.nghean.gov.vn',
            'hosts' => ['congan.nghean.gov.vn'],
            'pattern' => '~^/thong-tin-chuyen-de/canh-bao-toi-pham/[0-9]{6}/[a-zA-Z0-9-]+-[a-fA-F0-9]{7,12}/$~D',
        ],
        'hcm_press' => [
            'name' => 'Chuyên trang Công an TP.HCM',
            'url' => 'https://congan.com.vn/vu-an/canh-giac/',
            'host' => 'congan.com.vn',
            'hosts' => ['congan.com.vn', 'www.congan.com.vn'],
            'pattern' => '~^/vu-an/(?:canh-giac|phong-chong-toi-pham-tren-khong-gian-mang)/[a-z0-9-]+_[0-9]+\.html$~D',
        ],
        'mps' => [
            'name' => 'Bộ Công an',
            'url' => 'https://www.bocongan.gov.vn/chuyen-muc/tin-an-ninh-trat-tu-1753170263',
            'host' => 'www.bocongan.gov.vn',
            'hosts' => ['www.bocongan.gov.vn', 'bocongan.gov.vn'],
            'pattern' => '~^/bai-viet/[a-z0-9-]+-[0-9]+$~D',
        ],
        'cantho_warning' => [
            'name' => 'Công an Cần Thơ - Chuyên mục cảnh báo',
            'url' => 'https://congan.cantho.gov.vn/canh-bao-toi-pham/',
            'host' => 'congan.cantho.gov.vn',
            'hosts' => ['congan.cantho.gov.vn'],
            'pattern' => '~^/canh-bao-toi-pham/[a-z0-9-]+-[0-9]+\.html$~D',
        ],
        'cantho' => [
            'name' => 'Công an TP. Cần Thơ',
            'url' => 'https://congan.cantho.gov.vn/phong-chong-toi-pham/',
            'host' => 'congan.cantho.gov.vn',
            'hosts' => ['congan.cantho.gov.vn'],
            'pattern' => '~^/phong-chong-toi-pham/[a-z0-9-]+-[0-9]+\.html$~D',
        ],
    ];

    public function canonical(string $key, string $href): ?string
    {
        $source = self::SOURCES[$key] ?? null;

        if (!$source || str_contains($href, '\\')) {
            return null;
        }

        if (str_starts_with($href, '/') && !str_starts_with($href, '//')) {
            $href = 'https://' . $source['host'] . $href;
        }

        $parts = parse_url($href);

        if (!$parts
            || ($parts['scheme'] ?? '') !== 'https'
            || !in_array(strtolower($parts['host'] ?? ''), $source['hosts'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || !preg_match($source['pattern'], $parts['path'] ?? '')
        ) {
            return null;
        }

        return 'https://' . $source['host'] . $parts['path'];
    }

    public function category(string $title): string
    {
        $title = mb_strtolower($title);

        return match (true) {
            preg_match('/ngân hàng|tài khoản ngân hàng|thẻ tín dụng/u', $title) === 1
                => 'bank',
            preg_match('/việc làm|tuyển dụng|kiếm tiền online/u', $title) === 1
                => 'job',
            preg_match('/đầu tư|chứng khoán|tiền ảo/u', $title) === 1
                => 'investment',
            preg_match('/website|đường link|ứng dụng|đường dẫn|mã qr/u', $title) === 1
                => 'website',
            preg_match('/giả danh|mạo danh|giả mạo/u', $title) === 1
                => 'impersonation',
            default => 'other',
        };
    }

    public function extract(string $key, string $html): array
    {
        if (!isset(self::SOURCES[$key])) {
            throw new RuntimeException('Unknown source');
        }

        $doc = new DOMDocument();

        $ok = $doc->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );

        if (!$ok) {
            throw new RuntimeException('Invalid HTML');
        }

        $items = [];
        $xpath = new DOMXPath($doc);

        foreach ($xpath->query('//a[@href]') as $link) {
            $url = $this->canonical(
                $key,
                trim($link->getAttribute('href'))
            );

            $title = trim(preg_replace(
                '/\s+/u',
                ' ',
                $link->textContent
            ) ?? '');

            if (!$url
                || mb_strlen($title) < 12
                || mb_strlen($title) > 240
                || !preg_match('/cảnh báo|cảnh giác|khuyến cáo|nhận diện|phòng chống/iu', $title)
                || !preg_match('/lừa đảo|giả danh|giả mạo|mạo danh|phishing|chiếm đoạt/iu', $title)
            ) {
                continue;
            }

            $items[$url] = [
                'source_key' => $key,
                'source_url' => $url,
                'url_hash' => hash('sha256', $url),
                'title_hash' => hash('sha256', mb_strtolower($title)),
                'source_title' => $title,
                'category' => $this->category($title),
            ];

            if (count($items) >= 100) {
                break;
            }
        }

        return array_values($items);
    }


    public function automaticTitle(
        string $key,
        string $url,
        string $title,
        bool $enabled
    ): ?string {
        $title = trim($title);

        if (!$enabled
            || !isset(self::SOURCES[$key])
            || $this->canonical($key, $url) !== $url
            || mb_strlen($title) < 12
            || mb_strlen($title) > 180
        ) {
            return null;
        }

        if (!preg_match(
            '/^(cảnh báo|cảnh giác|khuyến cáo|nhận diện|nâng cao cảnh giác|phòng chống|phòng ngừa)/iu',
            $title
        ) || !preg_match(
            '/lừa đảo|giả danh|giả mạo|mạo danh|phishing|chiếm đoạt/iu',
            $title
        )) {
            return null;
        }

        if (preg_match(
            '/khởi tố|bắt giữ|bắt tạm giam|truy nã|bị can|bị cáo|nghi phạm|đối tượng tên|tố cáo|số điện thoại|số tài khoản|CCCD|căn cước công dân/iu',
            $title
        ) || preg_match(
            '/https?:\/\/|www\.|@|\d(?:[\s.\-]*\d){7,}/iu',
            $title
        )) {
            return null;
        }

        if (preg_match('/\b(?:[Ôô]ng|[Bb]à|[Aa]nh|[Cc]hị)\s+\p{Lu}/u', $title)) {
            return null;
        }

        return $title;
    }

    private function officialFields(string $title): array
    {
        return [
            'title' => $title,
            'summary' => null,
            'status' => 'approved',
            'reviewed_by' => null,
            'published_at' => now(),
        ];
    }


    public static function sameHeadline(string $a, string $b): bool
    {
        $normalize = static fn ($value) => mb_strtolower(
            trim(preg_replace('/\s+/u', ' ', $value) ?? '')
        );

        return $normalize($a) !== ''
            && $normalize($a) === $normalize($b);
    }

    private function hasDuplicateHeadline(
        string $url,
        string $title
    ): bool {
        return DB::table('intelligence_notices')
            ->where('status', 'approved')
            ->whereNotNull('published_at')
            ->where('source_url', '!=', $url)
            ->where('source_title', $title)
            ->pluck('source_title')
            ->contains(fn ($old) => self::sameHeadline($old, $title));
    }

    private function storeNotice(array $item): int
    {
        return DB::transaction(function () use ($item) {
            $source = DB::table('intelligence_sources')
                ->where('key', $item['source_key'])
                ->lockForUpdate()->first();

            $title = $this->automaticTitle(
                $item['source_key'],
                $item['source_url'],
                $item['source_title'],
                (bool) ($source->enabled ?? false)
            );

            if ($title !== null && $this->hasDuplicateHeadline(
                $item['source_url'],
                $item['source_title']
            )) {
                $title = null;
            }


            $fields = $title !== null
                ? $this->officialFields($title)
                : ['status' => 'pending'];

            return DB::table('intelligence_notices')
                ->insertOrIgnore($item + $fields + [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
        });
    }

    public function publishPending(bool $dryRun = false): array
    {
        $result = [
            'eligible' => 0,
            'published' => 0,
            'held' => 0,
        ];

        DB::table('intelligence_notices')
            ->where('status', 'pending')
            ->chunkById(100, function ($rows) use (&$result, $dryRun) {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row, &$result, $dryRun) {
                        $source = DB::table('intelligence_sources')
                            ->where('key', $row->source_key)
                            ->lockForUpdate()->first();

                        $current = DB::table('intelligence_notices')
                            ->where('id', $row->id)
                            ->where('status', 'pending')
                            ->lockForUpdate()->first();

                        if (!$current) {
                            return;
                        }

                        $title = $this->automaticTitle(
                            $current->source_key,
                            $current->source_url,
                            $current->source_title,
                            (bool) ($source->enabled ?? false)
                        );

                        if ($title !== null && $this->hasDuplicateHeadline(
                            $current->source_url,
                            $current->source_title
                        )) {
                            $title = null;
                        }


                        if ($title === null
                            || $current->reviewed_by !== null
                            || filled($current->summary)
                            || filled($current->title)
                        ) {
                            $result['held']++;
                            return;
                        }

                        $result['eligible']++;

                        if (!$dryRun) {
                            $result['published'] += DB::table('intelligence_notices')
                                ->where('id', $current->id)
                                ->where('status', 'pending')
                                ->update($this->officialFields($title) + [
                                    'updated_at' => now(),
                                ]);
                        }
                    });
                }
            });

        return $result;
    }

    public function sync(string $key, int $page = 1): array
    {
        $source = self::SOURCES[$key] ?? null;

        if (!$source) {
            throw new RuntimeException('Unknown source');
        }

        if ($page < 1 || $page > 182 || ($page > 1 && $key !== 'cantho')) {
            throw new RuntimeException('Unsupported archive page');
        }

        $url = $source['url'];

        if ($page > 1) {
            $url = rtrim($url, '/') . '/page-' . $page . '/';
        }

        $lock = Cache::lock('intelligence:sync:' . $key, 120);

        if (!$lock->get()) {
            return ['result' => 'busy', 'added' => 0];
        }

        try {
            $row = DB::table('intelligence_sources')->where('key', $key)->first();

            if (!$row || !$row->enabled) {
                return ['result' => 'disabled', 'added' => 0];
            }

            try {
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'stream' => true,
                ])
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->withHeaders([
                        'User-Agent' => 'NoScamVN/1.0 (+https://noscam.vn)',
                        'Accept' => 'text/html',
                    ])
                    ->get($url);

                if (!$response->successful()) {
                    throw new RuntimeException('Source HTTP error');
                }

                $body = $response->toPsrResponse()->getBody();
                $html = '';
                $deadline = microtime(true) + 15;

                try {
                    while (!$body->eof()) {
                        $chunk = $body->read(16384);

                        if ($chunk === '' && !$body->eof()) {
                            throw new RuntimeException('Source read timeout');
                        }

                        $html .= $chunk;

                        if (strlen($html) > 2097152 || microtime(true) > $deadline) {
                            throw new RuntimeException('Source limit exceeded');
                        }
                    }
                } finally {
                    $body->close();
                }

                $items = $this->extract($key, $html);
                $added = 0;

                foreach ($items as $item) {
                    $added += $this->storeNotice($item);
                }

                $result = count($items) ? 'ok' : 'no_matching_items';

            } catch (\Throwable $e) {
                $result = 'error';
                $added = 0;
            }

            DB::table('intelligence_sources')
                ->where('key', $key)
                ->update([
                    'last_sync_at' => now(),
                    'last_result' => $result,
                    'last_added' => $added,
                    'updated_at' => now(),
                ]);

            return ['result' => $result, 'added' => $added];

        } finally {
            $lock->release();
        }
    }

    public function sources(): array
    {
        return DB::table('intelligence_sources')->get()
            ->filter(fn ($row) => isset(self::SOURCES[$row->key]))
            ->map(fn ($row) => [
                'key' => $row->key,
                'name' => self::SOURCES[$row->key]['name'],
                'url' => self::SOURCES[$row->key]['url'],
                'enabled' => (bool) $row->enabled,
                'last_sync_at' => $row->last_sync_at
                    ? \Carbon\Carbon::parse($row->last_sync_at, config('app.timezone'))->toIso8601String()
                    : null,
                'last_added' => $row->last_added,
                'last_result' => $row->last_result,
            ])->values()->all();
    }

    public function importHistory(): int
    {
        $history = [
            [
                'mps',
                'https://www.bocongan.gov.vn/bai-viet/nang-cao-canh-giac-truoc-25-kich-ban-lua-dao-tren-khong-gian-mang-nam-2026-1788865614',
                'Nhận diện các nhóm lừa đảo trực tuyến phổ biến năm 2026',
            ],
            [
                'mps',
                'https://www.bocongan.gov.vn/bai-viet/canh-bao-thu-doan-gia-danh-co-quan-cong-an-gui-tin-nhan-phat-nguoi-kem-duong-link-gia-mao-de-lua-dao-chiem-doat-tai-san-1788945012',
                'Cảnh báo tin nhắn phạt nguội giả mạo',
            ],
            [
                'cantho',
                'https://congan.cantho.gov.vn/phong-chong-toi-pham/cong-an-thanh-pho-can-tho-canh-bao-thu-doan-gia-danh-cong-an-lua-dao-qua-dich-vu-cong-truc-tuyen-11788.html',
                'Cảnh báo giả danh công an qua dịch vụ công trực tuyến',
            ],
        ];

        $added = 0;

        foreach ($history as [$key, $url, $title]) {
            $url = $this->canonical($key, $url);

            if (!$url) {
                continue;
            }

            $added += $this->storeNotice([
                'source_key' => $key,
                'source_url' => $url,
                'source_title' => $title,
                'url_hash' => hash('sha256', $url),
                'title_hash' => hash('sha256', mb_strtolower($title)),
                'category' => $this->category($title),
            ]);
        }

        return $added;
    }
}
