<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Safety\QuotaLedger;
use DateTimeImmutable;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

final class QuotaLedgerTest extends TestCase
{
    private string $directory;

    private string $date =
        '2026-12-16T12:00:00+07:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().
            '/noscam-seo-quota-test-'.
            bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function ledger(): QuotaLedger
    {
        return new QuotaLedger(
            $this->directory,
            fn () => new DateTimeImmutable($this->date)
        );
    }

    public function test_reservation_is_persistent(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $state = $this->ledger()->snapshot();

        $this->assertSame(1, $state['requests']);
        $this->assertSame(4000, $state['tokens']);
        $this->assertSame(
            $reservation,
            $state['active']
        );
    }

    public function test_second_task_is_blocked(): void
    {
        $this->ledger()->reserve(4000);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'concurrency_limit'
        );

        $this->ledger()->reserve(4000);
    }

    public function test_actual_tokens_are_reconciled(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $state = $this->ledger()->settle(
            $reservation['id'],
            1800
        );

        $this->assertSame(1, $state['requests']);
        $this->assertSame(1800, $state['tokens']);
        $this->assertNull($state['active']);
    }

    public function test_unknown_usage_keeps_reservation(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $state = $this->ledger()->settle(
            $reservation['id'],
            null
        );

        $this->assertSame(4000, $state['tokens']);
        $this->assertNull($state['active']);
    }

    public function test_zero_usage_keeps_reservation(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $state = $this->ledger()->settle(
            $reservation['id'],
            0
        );

        $this->assertSame(4000, $state['tokens']);
    }

    public function test_actual_usage_can_exceed_reservation(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $state = $this->ledger()->settle(
            $reservation['id'],
            4500
        );

        $this->assertSame(4500, $state['tokens']);
    }

    public function test_wrong_reservation_is_rejected(): void
    {
        $this->ledger()->reserve(4000);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('mismatch');

        $this->ledger()->settle(
            str_repeat('a', 32),
            100
        );
    }

    public function test_double_settlement_is_rejected(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $this->ledger()->settle(
            $reservation['id'],
            1000
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('mismatch');

        $this->ledger()->settle(
            $reservation['id'],
            1000
        );
    }

    public function test_daily_request_limit_persists(): void
    {
        config([
            'seo_automation.limits.requests_per_day' => 2,
        ]);

        for ($i = 0; $i < 2; $i++) {
            $reservation = $this->ledger()->reserve(100);

            $this->ledger()->settle(
                $reservation['id'],
                50
            );
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'daily_request_limit'
        );

        $this->ledger()->reserve(100);
    }

    public function test_daily_token_limit_persists(): void
    {
        $reservation = $this->ledger()->reserve(60000);

        $this->ledger()->settle(
            $reservation['id'],
            60000
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'daily_token_limit'
        );

        $this->ledger()->reserve(1);
    }

    public function test_new_vietnam_day_resets_quota(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $this->ledger()->settle(
            $reservation['id'],
            2000
        );

        $this->date = '2026-12-17T00:01:00+07:00';

        $state = $this->ledger()->snapshot();

        $this->assertSame('2026-12-17', $state['day']);
        $this->assertSame(0, $state['requests']);
        $this->assertSame(0, $state['tokens']);
    }

    public function test_midnight_does_not_clear_active_task(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $this->date = '2026-12-17T00:01:00+07:00';

        $state = $this->ledger()->snapshot();

        $this->assertSame(
            $reservation,
            $state['active']
        );

        $settled = $this->ledger()->settle(
            $reservation['id'],
            2000
        );

        $this->assertSame(
            '2026-12-17', $settled['day']
        );

        $this->assertSame(1, $settled['requests']);
        $this->assertSame(2000, $settled['tokens']);
    }

    public function test_corrupted_state_fails_closed(): void
    {
        $this->ledger()->reserve(4000);

        file_put_contents(
            $this->directory.'/quota.json',
            '{broken-json'
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('corrupted');

        $this->ledger()->reserve(100);
    }

    public function test_state_file_is_private(): void
    {
        $this->ledger()->reserve(4000);

        clearstatcache();

        $this->assertSame(
            0600,
            fileperms(
                $this->directory.'/quota.json'
            ) & 0777
        );
    }

    public function test_real_file_lock_blocks_reservation(): void
    {
        $this->ledger()->snapshot();

        $handle = fopen(
            $this->directory.'/quota.lock',
            'c+'
        );

        $this->assertTrue(
            flock($handle, LOCK_EX | LOCK_NB)
        );

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('busy');

            $this->ledger()->reserve(100);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function test_clock_rollback_is_blocked(): void
    {
        $reservation = $this->ledger()->reserve(100);

        $this->ledger()->settle(
            $reservation['id'],
            50
        );

        $this->date = '2026-12-15T12:00:00+07:00';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'clock moved backwards'
        );

        $this->ledger()->reserve(100);
    }
}
