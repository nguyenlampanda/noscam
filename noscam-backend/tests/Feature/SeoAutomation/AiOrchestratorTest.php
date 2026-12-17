<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Ai\AiOrchestrator;
use App\Services\SeoAutomation\Ai\GroqProvider;
use App\Services\SeoAutomation\Safety\CircuitBreaker;
use App\Services\SeoAutomation\Safety\QuotaLedger;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class AiOrchestratorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().
            '/noscam-seo-engine-test-'.
            bin2hex(random_bytes(8));

        Http::preventStrayRequests();

        config([
            'seo_automation.enabled' => true,
            'seo_automation.generation_enabled' => true,
            'seo_automation.groq.free_plan_confirmed' => true,
            'seo_automation.groq.api_key' => 'mock-key',
        ]);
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

    private function circuit(): CircuitBreaker
    {
        return new CircuitBreaker($this->directory);
    }

    private function engine(
        bool $resources = true
    ): AiOrchestrator {
        return new AiOrchestrator(
            new GroqProvider(),
            $this->ledger(),
            $this->circuit(),
            fn () => [
                'generation_allowed' => $resources,
                'writes_allowed' => $resources,
            ]
        );
    }

    private function fakeSuccess(
        ?int $tokens = 124
    ): void {
        Http::fake([
            'https://api.groq.com/*'
                => Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => 'Mock SEO article',
                        ],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => [
                        'total_tokens' => $tokens,
                    ],
                ], 200),
        ]);
    }

    private function expectFailure(
        callable $callback,
        string $message
    ): void {
        try {
            $callback();

            $this->fail(
                'Expected SEO AI rejection.'
            );
        } catch (RuntimeException $error) {
            $this->assertStringContainsString(
                $message,
                $error->getMessage()
            );
        }
    }

    public function test_success_reconciles_quota(): void
    {
        $this->fakeSuccess();

        $result = $this->engine()->generate(
            'writer', 'Mock article', 500
        );

        $this->assertSame(
            'openai/gpt-oss-120b',
            $result['model']
        );

        $this->assertSame(
            'writer', $result['role']
        );

        $this->assertSame(
            124, $result['quota']['tokens']
        );

        $this->assertSame(
            1, $result['quota']['requests']
        );

        $this->assertNull(
            $this->ledger()->snapshot()['active']
        );

        Http::assertSentCount(1);
    }

    public function test_all_roles_map_correctly(): void
    {
        $this->fakeSuccess();

        $roles = [
            'planner' => 'openai/gpt-oss-20b',
            'writer' => 'openai/gpt-oss-120b',
            'reviewer' => 'qwen/qwen3.8-27b',
        ];

        foreach ($roles as $role => $model) {
            $result = $this->engine()->generate(
                $role, 'Mock article', 500
            );

            $this->assertSame(
                $model, $result['model']
            );

            Http::assertSent(
                fn ($request) =>
                    $request['model'] === $model
            );
        }

        Http::assertSentCount(3);
    }

    public function test_disabled_policy_sends_nothing(): void
    {
        Http::fake();

        config([
            'seo_automation.enabled' => false,
        ]);

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'disabled'
        );

        Http::assertNothingSent();

        $this->assertSame(
            0, $this->ledger()->snapshot()['requests']
        );
    }

    public function test_unknown_role_sends_nothing(): void
    {
        Http::fake();

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'unknown', 'Mock article'
            ),
            'role is not allowed'
        );

        Http::assertNothingSent();
    }

    public function test_resource_guard_sends_nothing(): void
    {
        Http::fake();

        $this->expectFailure(
            fn () => $this->engine(false)->generate(
                'writer', 'Mock article'
            ),
            'resource guard'
        );

        Http::assertNothingSent();

        $this->assertSame(
            0, $this->ledger()->snapshot()['requests']
        );
    }

    public function test_quota_guard_sends_nothing(): void
    {
        Http::fake();

        $reservation = $this->ledger()->reserve(
            60000
        );

        $this->ledger()->settle(
            $reservation['id'],
            60000
        );

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'daily_token_limit'
        );

        Http::assertNothingSent();
    }

    public function test_active_task_sends_nothing(): void
    {
        Http::fake();

        $this->ledger()->reserve(4000);

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'concurrency_limit'
        );

        Http::assertNothingSent();
    }

    public function test_unknown_usage_keeps_tokens(): void
    {
        $this->fakeSuccess(null);

        $result = $this->engine()->generate(
            'planner', 'Mock article', 500
        );

        $this->assertSame(
            strlen('Mock article') + 256 + 500,
            $result['quota']['tokens']
        );
    }

    public function test_http_429_opens_circuit(): void
    {
        Http::fake([
            'https://api.groq.com/*'
                => Http::response([], 429),
        ]);

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'circuit opened'
        );

        $state = $this->circuit()->snapshot();

        $this->assertSame(
            'http_429', $state['reason']
        );

        $this->assertFalse(
            $state['manual_review']
        );

        $this->assertGreaterThan(
            time() + 3500,
            $state['blocked_until']
        );

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'planner', 'Another article'
            ),
            'temporarily open'
        );

        Http::assertSentCount(1);

        $this->assertNull(
            $this->ledger()->snapshot()['active']
        );
    }

    public function test_http_403_requires_manual_review(): void
    {
        Http::fake([
            'https://api.groq.com/*'
                => Http::response([], 403),
        ]);

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'circuit opened'
        );

        $this->assertTrue(
            $this->circuit()->snapshot()['manual_review']
        );

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'planner', 'Another article'
            ),
            'manual review'
        );

        Http::assertSentCount(1);
    }

    public function test_http_500_opens_circuit(): void
    {
        Http::fake([
            'https://api.groq.com/*'
                => Http::response([], 500),
        ]);

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'circuit opened'
        );

        $state = $this->circuit()->snapshot();

        $this->assertSame(
            'http_500', $state['reason']
        );

        $this->assertGreaterThan(
            time() + 800,
            $state['blocked_until']
        );

        Http::assertSentCount(1);
    }

    public function test_transport_failure_opens_circuit(): void
    {
        Http::fake([
            'https://api.groq.com/*'
                => Http::failedConnection(),
        ]);

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'circuit opened'
        );

        $this->assertSame(
            'provider_failure',
            $this->circuit()->snapshot()['reason']
        );

        $this->assertSame(
            1, $this->ledger()->snapshot()['requests']
        );

        $this->assertNull(
            $this->ledger()->snapshot()['active']
        );
    }

    public function test_corrupted_circuit_fails_closed(): void
    {
        Http::fake();

        $this->ledger()->snapshot();

        file_put_contents(
            $this->directory.'/circuit.json',
            '{broken-json'
        );

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article'
            ),
            'corrupted'
        );

        Http::assertNothingSent();
    }

    public function test_invalid_prompt_sends_nothing(): void
    {
        Http::fake();

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', ''
            ),
            'Invalid SEO AI request'
        );

        Http::assertNothingSent();
    }

    public function test_excess_usage_is_accounted(): void
    {
        $this->fakeSuccess(10000);

        $this->expectFailure(
            fn () => $this->engine()->generate(
                'writer', 'Mock article', 500
            ),
            'usage exceeded reservation'
        );

        $this->assertSame(
            10000,
            $this->ledger()->snapshot()['tokens']
        );

        Http::assertSentCount(1);
    }
}
