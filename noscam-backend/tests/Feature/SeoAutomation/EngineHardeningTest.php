<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Ai\AiOrchestrator;
use App\Services\SeoAutomation\Ai\GroqProvider;
use App\Services\SeoAutomation\Safety\CircuitBreaker;
use App\Services\SeoAutomation\Safety\QuotaLedger;
use App\Services\SeoAutomation\Safety\ResourceGuard;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class EngineHardeningTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().
            '/noscam-seo-hardening-'.
            bin2hex(random_bytes(8));

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function ledger(): QuotaLedger
    {
        return new QuotaLedger($this->directory);
    }

    public function test_config_has_no_api_secret(): void
    {
        $this->assertNull(
            config('seo_automation.groq.api_key')
        );

        $this->assertFalse(
            config('seo_automation.enabled')
        );

        $this->assertFalse(
            config('seo_automation.auto_publish_enabled')
        );
    }

    public function test_execution_lock_is_exclusive(): void
    {
        $this->ledger()->exclusive(function () {
            $this->expectException(
                RuntimeException::class
            );

            $this->expectExceptionMessage(
                'execution is busy'
            );

            $this->ledger()->exclusive(
                fn () => true
            );
        });
    }

    public function test_execution_lock_releases_on_error(): void
    {
        try {
            $this->ledger()->exclusive(
                function () {
                    throw new RuntimeException(
                        'Mock interruption'
                    );
                }
            );
        } catch (RuntimeException $error) {
            $this->assertSame(
                'Mock interruption',
                $error->getMessage()
            );
        }

        $this->assertTrue(
            $this->ledger()->exclusive(
                fn () => true
            )
        );
    }

    public function test_recovery_requires_confirmation(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'requires confirmation'
        );

        $this->ledger()->recoverInterrupted(
            $reservation['id'],
            false
        );
    }

    public function test_recovery_preserves_usage(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $state = $this->ledger()->recoverInterrupted(
            $reservation['id'],
            true
        );

        $this->assertSame(1, $state['requests']);
        $this->assertSame(4000, $state['tokens']);
        $this->assertNull($state['active']);
    }

    public function test_recovery_cannot_interrupt_active_execution(): void
    {
        $reservation = $this->ledger()->reserve(4000);

        $this->ledger()->exclusive(
            function () use ($reservation) {
                $this->expectException(
                    RuntimeException::class
                );

                $this->expectExceptionMessage(
                    'execution is busy'
                );

                $this->ledger()->recoverInterrupted(
                    $reservation['id'],
                    true
                );
            }
        );
    }

    public function test_high_cpu_load_blocks_generation(): void
    {
        $guard = new ResourceGuard();

        $healthy = $guard->evaluate(
            100000000000,
            50000000000,
            1073741824
        );

        $result = $guard->applyCpuGuard(
            $healthy,
            0.95,
            1
        );

        $this->assertFalse(
            $result['generation_allowed']
        );

        $this->assertContains(
            'high_cpu_load',
            $result['reasons']
        );
    }

    public function test_healthy_cpu_load_is_allowed(): void
    {
        $guard = new ResourceGuard();

        $healthy = $guard->evaluate(
            100000000000,
            50000000000,
            1073741824
        );

        $result = $guard->applyCpuGuard(
            $healthy,
            0.20,
            1
        );

        $this->assertTrue(
            $result['generation_allowed']
        );
    }

    public function test_unknown_cpu_metrics_fail_closed(): void
    {
        $guard = new ResourceGuard();

        $healthy = $guard->evaluate(
            100000000000,
            50000000000,
            1073741824
        );

        $result = $guard->applyCpuGuard(
            $healthy,
            null,
            null
        );

        $this->assertFalse(
            $result['generation_allowed']
        );
    }

    public function test_excess_usage_requires_manual_review(): void
    {
        config([
            'seo_automation.enabled' => true,
            'seo_automation.generation_enabled' => true,
            'seo_automation.groq.free_plan_confirmed' => true,
            'seo_automation.groq.api_key' => 'mock-key',
        ]);

        Http::fake([
            'https://api.groq.com/*'
                => Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => 'Mock article',
                        ],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => [
                        'total_tokens' => 10000,
                    ],
                ], 200),
        ]);

        $circuit = new CircuitBreaker(
            $this->directory
        );

        $engine = new AiOrchestrator(
            new GroqProvider(),
            $this->ledger(),
            $circuit,
            fn () => [
                'generation_allowed' => true,
                'writes_allowed' => true,
            ]
        );

        try {
            $engine->generate(
                'writer',
                'Mock article',
                500
            );

            $this->fail(
                'Excess usage was accepted.'
            );
        } catch (RuntimeException $error) {
            $this->assertStringContainsString(
                'usage exceeded reservation',
                $error->getMessage()
            );
        }

        $this->assertTrue(
            $circuit->snapshot()['manual_review']
        );

        $this->assertSame(
            10000,
            $this->ledger()->snapshot()['tokens']
        );

        $this->assertNull(
            $this->ledger()->snapshot()['active']
        );

        Http::assertSentCount(1);
    }

    public function test_production_engine_is_blocked(): void
    {
        Http::fake();

        config([
            'seo_automation.enabled' => true,
            'seo_automation.generation_enabled' => true,
            'seo_automation.groq.free_plan_confirmed' => true,
            'seo_automation.groq.api_key' => 'mock-key',
        ]);

        $engine = new AiOrchestrator(
            new GroqProvider(),
            $this->ledger(),
            new CircuitBreaker($this->directory),
            fn () => [
                'generation_allowed' => true,
                'writes_allowed' => true,
            ]
        );

        $previous = app()->environment();

        app()->instance('env', 'production');

        try {
            $engine->generate(
                'writer',
                'Mock article'
            );

            $this->fail(
                'Production guard was bypassed.'
            );
        } catch (RuntimeException $error) {
            $this->assertStringContainsString(
                'runtime guards are not ready',
                $error->getMessage()
            );
        } finally {
            app()->instance('env', $previous);
        }

        Http::assertNothingSent();

        $this->assertDirectoryDoesNotExist(
            $this->directory
        );
    }
}
