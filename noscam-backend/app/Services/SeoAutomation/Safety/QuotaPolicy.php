<?php

namespace App\Services\SeoAutomation\Safety;

final class QuotaPolicy
{
    public function evaluate(
        int $requestsUsed,
        int $tokensUsed,
        int $reservedTokens,
        int $activeTasks
    ): array {
        $limits = config('seo_automation.limits');

        $reasons = [];

        if (
            $requestsUsed < 0 ||
            $tokensUsed < 0 ||
            $reservedTokens <= 0 ||
            $activeTasks < 0
        ) {
            return [
                'allowed' => false,
                'reasons' => ['invalid_usage_metrics'],
            ];
        }

        if (
            $requestsUsed >=
                $limits['requests_per_day']
        ) {
            $reasons[] = 'daily_request_limit';
        }

        if (
            $reservedTokens >
                $limits['tokens_per_day'] ||
            $tokensUsed >
                $limits['tokens_per_day'] -
                $reservedTokens
        ) {
            $reasons[] = 'daily_token_limit';
        }

        if (
            $activeTasks >=
                $limits['concurrency']
        ) {
            $reasons[] = 'concurrency_limit';
        }

        return [
            'allowed' => $reasons === [],
            'reasons' => $reasons,
            'remaining_requests' => max(
                0,
                $limits['requests_per_day'] -
                $requestsUsed
            ),
            'remaining_tokens' => max(
                0,
                $limits['tokens_per_day'] -
                $tokensUsed
            ),
        ];
    }
}
