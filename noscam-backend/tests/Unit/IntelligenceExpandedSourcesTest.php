<?php

namespace Tests\Unit;

use App\Services\IntelligenceService;
use PHPUnit\Framework\TestCase;

class IntelligenceExpandedSourcesTest extends TestCase
{
    public function test_nghean_source(): void
    {
        $service = new IntelligenceService();

        $url = 'https://congan.nghean.gov.vn/thong-tin-chuyen-de/canh-bao-toi-pham/202612/canh-bao-123abcd/';

        $this->assertSame(
            $url,
            $service->canonical('nghean', $url)
        );

        $this->assertNotNull(
            $service->automaticTitle(
                'nghean',
                $url,
                'Cảnh báo thủ đoạn lừa đảo trực tuyến',
                true
            )
        );

        $this->assertNull(
            $service->canonical(
                'nghean',
                'https://example.com/canh-bao-123abcd/'
            )
        );
    }

    public function test_hcm_source(): void
    {
        $service = new IntelligenceService();

        $url = 'https://congan.com.vn/vu-an/canh-giac/canh-bao-lua-dao_12345.html';

        $this->assertSame(
            $url,
            $service->canonical('hcm_press', $url)
        );

        $this->assertNull(
            $service->automaticTitle(
                'hcm_press',
                $url,
                'Cảnh báo lừa đảo trực tuyến',
                false
            )
        );

        $this->assertNull(
            $service->canonical(
                'hcm_press',
                'https://congan.com.vn/khac/tin-khac_123.html'
            )
        );
    }
}
