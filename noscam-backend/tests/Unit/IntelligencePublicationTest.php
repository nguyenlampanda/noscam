<?php

namespace Tests\Unit;

use App\Services\IntelligenceService;
use PHPUnit\Framework\TestCase;

class IntelligencePublicationTest extends TestCase
{
    public function test_official_warning_can_publish_without_ai(): void
    {
        $service = new IntelligenceService();
        $title = 'Cảnh báo thủ đoạn giả danh công an';
        $url = 'https://www.bocongan.gov.vn/bai-viet/canh-bao-123';

        $this->assertSame(
            $title,
            $service->automaticTitle('mps', $url, $title, true)
        );
        $this->assertNull(
            $service->automaticTitle('mps', $url, $title, false)
        );
    }

    public function test_untrusted_urls_are_rejected(): void
    {
        $service = new IntelligenceService();

        $this->assertNull($service->automaticTitle(
            'mps',
            'https://example.com/bai-viet/canh-bao-123',
            'Cảnh báo lừa đảo trực tuyến',
            true
        ));
    }

    public function test_sensitive_notices_require_review(): void
    {
        $service = new IntelligenceService();
        $url = 'https://www.bocongan.gov.vn/bai-viet/canh-bao-123';

        foreach ([
            'Cảnh báo đối tượng tên Nguyễn Văn A lừa đảo',
            'Cảnh báo lừa đảo qua số tài khoản',
            'Cảnh báo lừa đảo 0900000000',
            'Khởi tố đối tượng lừa đảo',
        ] as $title) {
            $this->assertNull(
                $service->automaticTitle('mps', $url, $title, true)
            );
        }
    }
}
