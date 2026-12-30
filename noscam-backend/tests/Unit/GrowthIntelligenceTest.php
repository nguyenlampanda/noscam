<?php

namespace Tests\Unit;

use App\Services\IntelligenceService;
use PHPUnit\Framework\TestCase;

class GrowthIntelligenceTest extends TestCase
{
    public function test_hatinh_restricts_article_paths(): void
    {
        $service = new IntelligenceService();

        $this->assertSame(
            'https://congan.hatinh.gov.vn/bai-viet/canh-bao-mau-12345',
            $service->canonical('hatinh', '/bai-viet/canh-bao-mau-12345')
        );

        $this->assertNull(
            $service->canonical('hatinh', 'https://example.com/bai-viet/canh-bao-123')
        );

        $this->assertNull(
            $service->canonical('hatinh', '/an-ninh-trat-tu/canh-bao-lua-dao')
        );
    }

    public function test_duplicate_headline_requires_same_text(): void
    {
        $this->assertTrue(IntelligenceService::sameHeadline(
            'Cảnh báo   lừa đảo trực tuyến',
            'CẢNH BÁO lừa đảo trực tuyến'
        ));

        $this->assertFalse(IntelligenceService::sameHeadline(
            'Cảnh báo lừa đảo ngân hàng',
            'Cảnh báo lừa đảo tuyển dụng'
        ));

        $this->assertFalse(IntelligenceService::sameHeadline('', ''));
    }
}
