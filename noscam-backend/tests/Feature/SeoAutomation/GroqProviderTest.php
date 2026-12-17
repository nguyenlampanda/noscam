<?php

namespace Tests\Feature\SeoAutomation;

use App\Services\SeoAutomation\Ai\GroqProvider;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class GroqProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'seo_automation.enabled' => true,
            'seo_automation.generation_enabled' => true,
            'seo_automation.groq.free_plan_confirmed' => true,
            'seo_automation.groq.api_key' => 'mock-key',
        ]);
    }

    private function generate(): array
    {
        return (new GroqProvider())->generate(
            'openai/gpt-oss-20b',
            'Mock SEO test',
            100
        );
    }

    public function test_generation_disabled(): void
    {
        config(['seo_automation.enabled' => false]);

        Http::fake();

        try {
            $this->generate();
            $this->fail('Disabled policy was bypassed.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(
                'disabled', $e->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_paid_fallback_is_blocked(): void
    {
        config(['seo_automation.paid_fallback' => true]);

        Http::fake();

        try {
            $this->generate();
            $this->fail('Paid fallback was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(
                'disabled', $e->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_unconfirmed_free_plan_is_blocked(): void
    {
        config([
            'seo_automation.groq.free_plan_confirmed' => false,
        ]);

        Http::fake();

        try {
            $this->generate();
            $this->fail('Unconfirmed plan was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(
                'disabled', $e->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_unknown_model_is_blocked(): void
    {
        Http::fake();

        try {
            (new GroqProvider())->generate(
                'unknown-paid-model',
                'Mock test'
            );

            $this->fail('Unknown model was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(
                'not allowed', $e->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_successful_response(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions'
                => Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => 'Mock SEO content',
                        ],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => [
                        'prompt_tokens' => 80,
                        'completion_tokens' => 44,
                        'total_tokens' => 124,
                    ],
                ], 200, [
                    'x-ratelimit-remaining-requests' => '99',
                ]),
        ]);

        $result = $this->generate();

        $this->assertSame('groq', $result['provider']);
        $this->assertSame(
            'Mock SEO content', $result['content']
        );
        $this->assertSame(
            124, $result['usage']['total_tokens']
        );

        Http::assertSentCount(1);
    }

    public function test_rate_limit_does_not_retry(): void
    {
        Http::fake([
            'https://api.groq.com/*'
                => Http::response([], 429),
        ]);

        try {
            $this->generate();
            $this->fail('HTTP 429 was accepted.');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'SEO AI HTTP 429', $e->getMessage()
            );
        }

        Http::assertSentCount(1);
    }

    public function test_truncated_response_is_rejected(): void
    {
        Http::fake([
            'https://api.groq.com/*'
                => Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => 'Incomplete content',
                        ],
                        'finish_reason' => 'length',
                    ]],
                ], 200),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'SEO AI response is incomplete.'
        );

        $this->generate();
    }
}
