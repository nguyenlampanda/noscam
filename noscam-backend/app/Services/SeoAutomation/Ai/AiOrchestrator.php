<?php

namespace App\Services\SeoAutomation\Ai;

use App\Services\SeoAutomation\Safety\CircuitBreaker;
use App\Services\SeoAutomation\Safety\QuotaLedger;
use Closure;
use RuntimeException;

final class AiOrchestrator
{
    public function __construct(
        private readonly AiProvider $provider,
        private readonly QuotaLedger $ledger,
        private readonly CircuitBreaker $circuit,
        private readonly Closure $resourceInspector
    ) {
    }

    public function generate(
        string $role,
        string $prompt,
        int $maxTokens = 2000
    ): array {
        if (!app()->environment('testing') && !($this->provider instanceof GroqProvider && $this->provider->runtimeReady())) {
            throw new RuntimeException(
                'SEO AI runtime guards are not ready.'
            );
        }

        return $this->ledger->exclusive(
            fn () => $this->execute(
                $role,
                $prompt,
                $maxTokens
            )
        );
    }

    private function execute(
        string $role,
        string $prompt,
        int $maxTokens
    ): array {
        if (!app()->environment('testing') && !($this->provider instanceof GroqProvider && $this->provider->runtimeReady())) {
            throw new RuntimeException(
                'SEO AI runtime guards are not ready.'
            );
        }

        $config = config('seo_automation');

        if (
            $config['enabled'] !== true ||
            $config['generation_enabled'] !== true ||
            $config['provider'] !== 'groq' ||
            $config['budget_vnd'] !== 0 ||
            $config['paid_fallback'] !== false ||
            $config['groq']['free_plan_confirmed'] !== true
        ) {
            throw new RuntimeException(
                'SEO AI generation is disabled by policy.'
            );
        }

        $model = $config['groq']['roles'][$role] ?? null;

        if (
            !is_string($model) ||
            !in_array(
                $model,
                $config['groq']['allowed_models'],
                true
            )
        ) {
            throw new RuntimeException(
                'SEO AI role is not allowed.'
            );
        }

        if (
            trim($prompt) === '' ||
            strlen($prompt) > 40000 ||
            $maxTokens < 1 ||
            $maxTokens >
                $config['groq']['max_completion_tokens']
        ) {
            throw new RuntimeException(
                'Invalid SEO AI request.'
            );
        }

        $resources = ($this->resourceInspector)();

        if (
            ($resources['generation_allowed'] ?? false)
                !== true ||
            ($resources['writes_allowed'] ?? false)
                !== true
        ) {
            throw new RuntimeException(
                'SEO AI resource guard denied generation.'
            );
        }

        $this->circuit->assertAvailable();

        // Conservative estimate: input bytes + message
        // overhead + maximum completion tokens.
        $reservedTokens =
            strlen($prompt) + 256 + $maxTokens;

        $reservation = $this->ledger->reserve(
            $reservedTokens
        );

        // Recheck after reservation to close the race
        // with a previous task recording a failure.
        try {
            $this->circuit->assertAvailable();
        } catch (RuntimeException $error) {
            $this->ledger->settle(
                $reservation['id'],
                null
            );

            throw $error;
        }

        try {
            $result = $this->provider->generate(
                $model,
                $prompt,
                $maxTokens
            );
        } catch (\Throwable $error) {
            $safeError = $error instanceof RuntimeException
                ? $error
                : new RuntimeException(
                    'SEO AI provider failure.'
                );

            // Persist circuit before releasing reservation.
            // If persistence fails, keep reservation active.
            $this->circuit->recordFailure($safeError);

            $this->ledger->settle(
                $reservation['id'],
                null
            );

            throw new RuntimeException(
                'SEO AI generation failed; circuit opened.'
            );
        }

        $actualTokens = data_get(
            $result,
            'usage.total_tokens'
        );

        if (
            !is_int($actualTokens) ||
            $actualTokens <= 0
        ) {
            $actualTokens = null;
        }

        if (
            $actualTokens !== null &&
            $actualTokens > $reservedTokens
        ) {
            $this->circuit->recordFailure(
                new RuntimeException(
                    'SEO AI HTTP 422'
                )
            );
        }

        $state = $this->ledger->settle(
            $reservation['id'],
            $actualTokens
        );

        if (
            $actualTokens !== null &&
            $actualTokens > $reservedTokens
        ) {
            throw new RuntimeException(
                'SEO AI usage exceeded reservation.'
            );
        }

        $result['role'] = $role;

        $result['quota'] = [
            'day' => $state['day'],
            'requests' => $state['requests'],
            'tokens' => $state['tokens'],
        ];

        return $result;
    }
}
