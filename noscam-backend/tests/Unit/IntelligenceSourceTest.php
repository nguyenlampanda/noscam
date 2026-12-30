<?php

namespace Tests\Unit;

use App\Services\IntelligenceService;
use PHPUnit\Framework\TestCase;

class IntelligenceSourceTest extends TestCase
{
    public function test_only_allowlisted_article_links_are_accepted(): void
    {
        $service = new IntelligenceService();

        $this->assertNull($service->canonical(
            'mps', 'http://www.bocongan.gov.vn/bai-viet/test-123'
        ));

        $this->assertNull($service->canonical(
            'mps', 'https://127.0.0.1/bai-viet/test-123'
        ));

        $this->assertNull($service->canonical(
            'mps', 'https://evil.example/bai-viet/test-123'
        ));

        $this->assertSame(
            'https://www.bocongan.gov.vn/bai-viet/canh-bao-123',
            $service->canonical('mps', '/bai-viet/canh-bao-123?ref=test')
        );
    }

    public function test_extract_deduplicates_and_filters_notices(): void
    {
        $service = new IntelligenceService();

        $html = '
          <a href="/bai-viet/canh-bao-123">Cảnh báo lừa đảo ngân hàng</a>
          <a href="/bai-viet/canh-bao-123?ref=1">Cảnh báo lừa đảo ngân hàng</a>
          <a href="/bai-viet/thoi-tiet-456">Thông tin thời tiết hôm nay</a>
          <a href="https://evil.example/bai-viet/test-789">Cảnh báo website giả mạo</a>
        ';

        $items = $service->extract('mps', $html);

        $this->assertCount(1, $items);
        $this->assertSame('bank', $items[0]['category']);
        $this->assertSame(
            hash('sha256', 'https://www.bocongan.gov.vn/bai-viet/canh-bao-123'),
            $items[0]['url_hash']
        );
    }
}
