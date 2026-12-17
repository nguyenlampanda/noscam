<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Safety\ResourceGuard;
use App\Services\SeoAutomation\Safety\QuotaPolicy;
use Tests\TestCase;

final class SafetyGuardsTest extends TestCase
{
    private const GB = 1073741824;

    private function resource(
        int $free,
        ?int $ram = self::GB
    ): array {
        return (new ResourceGuard())->evaluate(
            100 * self::GB,
            $free * self::GB,
            $ram
        );
    }

    public function test_healthy_resources(): void
    {
        $result = $this->resource(50);

        $this->assertSame(
            'normal', $result['status']
        );

        $this->assertTrue(
            $result['generation_allowed']
        );

        $this->assertTrue(
            $result['writes_allowed']
        );
    }

    public function test_disk_warning(): void
    {
        $result = $this->resource(25);

        $this->assertSame(
            'warning', $result['status']
        );

        $this->assertTrue(
            $result['generation_allowed']
        );
    }

    public function test_disk_pauses_generation(): void
    {
        $result = $this->resource(20);

        $this->assertFalse(
            $result['generation_allowed']
        );
    }

    public function test_critical_disk_blocks_writes(): void
    {
        $result = $this->resource(10);

        $this->assertFalse(
            $result['generation_allowed']
        );

        $this->assertFalse(
            $result['writes_allowed']
        );
    }

    public function test_low_absolute_disk_space(): void
    {
        $result = (new ResourceGuard())->evaluate(
            2 * self::GB,
            self::GB,
            self::GB
        );

        $this->assertFalse(
            $result['generation_allowed']
        );

        $this->assertFalse(
            $result['writes_allowed']
        );
    }

    public function test_low_ram_blocks_generation(): void
    {
        $result = $this->resource(
            50, 128 * 1024 * 1024
        );

        $this->assertFalse(
            $result['generation_allowed']
        );
    }

    public function test_unknown_ram_fails_closed(): void
    {
        $result = $this->resource(50, null);

        $this->assertFalse(
            $result['generation_allowed']
        );
    }

    public function test_unknown_disk_fails_closed(): void
    {
        $result = (new ResourceGuard())->evaluate(
            null, null, self::GB
        );

        $this->assertFalse(
            $result['generation_allowed']
        );

        $this->assertFalse(
            $result['writes_allowed']
        );
    }

    public function test_valid_quota(): void
    {
        $result = (new QuotaPolicy())->evaluate(
            5, 10000, 4000, 0
        );

        $this->assertTrue($result['allowed']);
    }

    public function test_request_limit(): void
    {
        $result = (new QuotaPolicy())->evaluate(
            30, 10000, 4000, 0
        );

        $this->assertFalse($result['allowed']);

        $this->assertContains(
            'daily_request_limit',
            $result['reasons']
        );
    }

    public function test_token_reservation_limit(): void
    {
        $result = (new QuotaPolicy())->evaluate(
            10, 59000, 4000, 0
        );

        $this->assertFalse($result['allowed']);

        $this->assertContains(
            'daily_token_limit',
            $result['reasons']
        );
    }

    public function test_exact_token_boundary(): void
    {
        $result = (new QuotaPolicy())->evaluate(
            10, 56000, 4000, 0
        );

        $this->assertTrue($result['allowed']);
    }

    public function test_concurrency_limit(): void
    {
        $result = (new QuotaPolicy())->evaluate(
            10, 10000, 4000, 1
        );

        $this->assertFalse($result['allowed']);
    }

    public function test_invalid_metrics(): void
    {
        $result = (new QuotaPolicy())->evaluate(
            -1, 0, 4000, 0
        );

        $this->assertFalse($result['allowed']);
    }
}
