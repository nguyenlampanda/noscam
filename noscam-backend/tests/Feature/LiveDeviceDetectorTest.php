<?php

namespace Tests\Feature;

use App\Services\Monitoring\LiveDeviceDetector;
use Tests\TestCase;

class LiveDeviceDetectorTest extends TestCase
{
    public function test_samsung_model_from_client_hints(): void
    {
        $result = app(LiveDeviceDetector::class)->detect(
            'Mozilla/5.0 (Linux; Android 10; K) Chrome/131.0.0.0 Mobile Safari/537.36',
            [
                'model' => 'SM-S928B',
                'platform_version' => '15.0.0',
                'pwa' => true,
            ]
        );

        $this->assertSame('Samsung', $result['device_brand']);
        $this->assertSame('Galaxy S24 Ultra', $result['device_model']);
        $this->assertSame('Android', $result['device_os']);
        $this->assertSame('15.0.0', $result['os_version']);
        $this->assertSame('Chrome', $result['browser_name']);
        $this->assertTrue($result['is_pwa']);
    }

    public function test_iphone_is_not_given_a_guessed_model(): void
    {
        $result = app(LiveDeviceDetector::class)->detect(
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_2 like Mac OS X) Version/18.2 Mobile Safari/604.1'
        );

        $this->assertSame('Apple', $result['device_brand']);
        $this->assertSame('iPhone', $result['device_model']);
        $this->assertSame('iOS', $result['device_os']);
        $this->assertSame('Safari', $result['browser_name']);
    }

    public function test_windows_edge(): void
    {
        $result = app(LiveDeviceDetector::class)->detect(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
            ['platform_version' => '15.0.0']
        );

        $this->assertSame('Windows', $result['device_os']);
        $this->assertSame('11', $result['os_version']);
        $this->assertSame('Edge', $result['browser_name']);
    }

    public function test_mac_chrome(): void
    {
        $result = app(LiveDeviceDetector::class)->detect(
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/131.0.0.0 Safari/537.36'
        );

        $this->assertSame('Apple', $result['device_brand']);
        $this->assertSame('Mac', $result['device_model']);
        $this->assertSame('macOS', $result['device_os']);
        $this->assertSame('Chrome', $result['browser_name']);
    }

    public function test_facebook_browser(): void
    {
        $result = app(LiveDeviceDetector::class)->detect(
            'Mozilla/5.0 (iPhone) Mobile [FBAN/FBIOS;FBAV/490.0;]'
        );

        $this->assertSame('Facebook', $result['browser_name']);
    }

    public function test_zalo_browser(): void
    {
        $result = app(LiveDeviceDetector::class)->detect(
            'Mozilla/5.0 Android Mobile Chrome/130.0 Zalo/24.1'
        );

        $this->assertSame('Zalo', $result['browser_name']);
    }

    public function test_unknown_device_does_not_invent_model(): void
    {
        $result = app(LiveDeviceDetector::class)->detect('');

        $this->assertSame('unknown', $result['device']);
        $this->assertNull($result['device_brand']);
        $this->assertNull($result['device_model']);
    }

    public function test_invalid_model_is_ignored(): void
    {
        $result = app(LiveDeviceDetector::class)->detect(
            'Mozilla/5.0 Android Mobile Chrome/130.0',
            ['model' => '<script>alert(1)</script>']
        );

        $this->assertNull($result['device_model']);
    }
}
