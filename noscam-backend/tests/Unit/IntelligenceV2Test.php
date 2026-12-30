<?php

namespace Tests\Unit;

use App\Services\IntelligenceService;
use App\Services\IntelligenceV2Service;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class IntelligenceV2Test extends TestCase
{
    public function test_additional_source_restricts_article_paths(): void
    {
        $source = new IntelligenceService();

        $this->assertSame(
            'https://congan.cantho.gov.vn/canh-bao-toi-pham/canh-bao-123.html',
            $source->canonical('cantho_warning', '/canh-bao-toi-pham/canh-bao-123.html')
        );

        $this->assertNull(
            $source->canonical('cantho_warning', 'https://example.com/canh-bao-toi-pham/canh-bao-123.html')
        );
    }

    public function test_article_extract_masks_long_numeric_identifiers(): void
    {
        $service = new IntelligenceV2Service(new IntelligenceService());

        $html = '<article><p>'
            . str_repeat('Cảnh báo thử nghiệm về các đường dẫn giả mạo. ', 5)
            . ' Số thử nghiệm 123456789.</p></article>';

        $text = $service->extractText($html);

        $this->assertStringContainsString('[đã ẩn]', $text);
        $this->assertStringNotContainsString('123456789', $text);
    }

    public function test_missing_article_content_does_not_generate_fake_summary(): void
    {
        $this->expectException(RuntimeException::class);

        $service = new IntelligenceV2Service(new IntelligenceService());
        $service->extractText('<html><nav>Menu</nav></html>');
    }
}
