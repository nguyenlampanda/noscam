<?php

namespace App\Services\SeoAutomation\Ai;

interface AiProvider
{
    public function generate(
        string $model,
        string $prompt,
        int $maxTokens = 2000
    ): array;
}
