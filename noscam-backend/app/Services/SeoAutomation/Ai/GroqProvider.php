<?php

namespace App\Services\SeoAutomation\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class GroqProvider implements AiProvider
{
    public function __construct(private readonly bool $runtime = false) {}

    public function runtimeReady(): bool
    {
        $until = config('seo_automation.groq.free_plan_verified_until');

        return $this->runtime && (app()->environment('local', 'testing') ||
            (app()->environment('production') && config('seo_automation.production_drafts') === true
             && config('seo_automation.credentials') === '/etc/noscam-seo/ai-providers.json' && ! config('app.debug')))
            && config('seo_automation.groq.free_plan_confirmed') === true
            && config('seo_automation.terms') === true && config('seo_automation.rpm') >= 1 && config('seo_automation.tpm') > 0
            && app()->runningInConsole() && is_string($until)
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $until)
            && gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($until)) === $until
            && strtotime($until) > time() + 120;
    }

    private function credential(): string
    {
        $path = config('seo_automation.credentials');
        if (! $this->runtimeReady() || (app()->environment('production') && (fileperms(dirname($path)) & 0077)) || ! is_string($path) || realpath($path) !== $path
            || (app()->environment('testing') && ! str_starts_with($path, realpath(sys_get_temp_dir()).'/'))
            || str_starts_with($path, dirname(base_path()).'/')
            || ! is_file($path) || (fileperms($path) & 0077) || filesize($path) > 32768) {
            throw new RuntimeException('Credential unavailable.');
        }
        $key = json_decode(file_get_contents($path), true)['groq']['api_key'] ?? null;
        if (! is_string($key) || ! preg_match('/^[a-zA-Z0-9_-]{12,256}$/D', $key)) {
            throw new RuntimeException('Invalid credential.');
        }

        return $key;
    }

    public function generate(
        string $model,
        string $prompt,
        int $maxTokens = 2000
    ): array {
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

        if (($this->runtime || ! app()->environment('testing')) && ! $this->runtimeReady()) {
            throw new RuntimeException(
                'SEO AI runtime guards are not ready.'
            );
        }

        if (! in_array(
            $model,
            $config['groq']['allowed_models'],
            true
        )) {
            throw new RuntimeException(
                'SEO AI model is not allowed.'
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

        $key = $this->runtime ? $this->credential() : $config['groq']['api_key'];

        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException(
                'SEO AI credentials are unavailable.'
            );
        }

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->asJson()
                ->withoutRedirecting()
                ->connectTimeout(10)
                ->timeout($config['groq']['timeout'])
                ->post(
                    'https://api.groq.com/openai/v1/chat/completions',
                    [
                        'model' => $model,
                        'messages' => [
                            [
                                'role' => 'user',
                                'content' => $prompt,
                            ],
                        ],
                        'max_completion_tokens' => $maxTokens,
                        'stream' => false,
                    ]
                );
        } catch (\Throwable) {
            throw new RuntimeException(
                'SEO AI transport failure.'
            );
        }

        if ($this->runtime && str_contains($response->body(), $key)) {
            throw new RuntimeException('SEO AI HTTP 403');
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'SEO AI HTTP '.$response->status()
            );
        }

        if ($this->runtime && (string) $response->header('Retry-After') !== '') {
            throw new RuntimeException('SEO AI HTTP 429');
        }

        $data = $response->json();

        $content = data_get(
            $data,
            'choices.0.message.content'
        );

        $finish = data_get(
            $data,
            'choices.0.finish_reason'
        );

        if (
            ! is_string($content) ||
            trim($content) === '' || ($this->runtime && str_contains($content, $key)) ||
            $finish !== 'stop'
        ) {
            throw new RuntimeException(
                'SEO AI response is incomplete.'
            );
        }

        $limits = [];

        foreach ($response->headers() as $name => $values) {
            if (str_starts_with(
                strtolower($name),
                'x-ratelimit-'
            )) {
                $limits[strtolower($name)] = $values;
            }
        }

        return [
            'provider' => 'groq',
            'model' => $model,
            'content' => $content,
            'finish_reason' => $finish,
            'usage' => [
                'prompt_tokens' => data_get(
                    $data, 'usage.prompt_tokens'
                ),
                'completion_tokens' => data_get(
                    $data, 'usage.completion_tokens'
                ),
                'total_tokens' => data_get(
                    $data, 'usage.total_tokens'
                ),
            ],
            'rate_limits' => $limits,
        ];
    }
}
