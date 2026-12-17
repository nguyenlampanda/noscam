<?php

namespace App\Services\SeoAutomation\Safety;

use RuntimeException;

final class CircuitBreaker
{
    public function __construct(
        private readonly string $directory
    ) {
    }

    private function path(): string
    {
        return $this->directory.'/circuit.json';
    }

    public function snapshot(): array
    {
        $path = $this->path();

        if (is_link($path)) {
            throw new RuntimeException(
                'SEO circuit state is unsafe.'
            );
        }

        if (!file_exists($path)) {
            return [
                'blocked_until' => 0,
                'manual_review' => false,
                'reason' => null,
            ];
        }

        $size = @filesize($path);

        if (
            $size === false ||
            $size < 1 ||
            $size > 8192
        ) {
            throw new RuntimeException(
                'SEO circuit state size is invalid.'
            );
        }

        try {
            $raw = file_get_contents($path);

            $state = json_decode(
                $raw,
                true,
                8,
                JSON_THROW_ON_ERROR
            );
        } catch (\Throwable) {
            throw new RuntimeException(
                'SEO circuit state is corrupted.'
            );
        }

        if (
            !is_array($state) ||
            !is_int($state['blocked_until'] ?? null) ||
            $state['blocked_until'] < 0 ||
            !is_bool($state['manual_review'] ?? null) ||
            !array_key_exists('reason', $state)
        ) {
            throw new RuntimeException(
                'SEO circuit state is invalid.'
            );
        }

        return $state;
    }

    public function assertAvailable(): void
    {
        $state = $this->snapshot();

        if ($state['manual_review']) {
            throw new RuntimeException(
                'SEO AI requires manual review.'
            );
        }

        if ($state['blocked_until'] > time()) {
            throw new RuntimeException(
                'SEO AI circuit is temporarily open.'
            );
        }
    }

    public function recordFailure(
        RuntimeException $error
    ): void {
        $message = $error->getMessage();

        $manual = false;
        $seconds = 900;
        $reason = 'provider_failure';

        if (
            preg_match(
                '/^SEO AI HTTP (\d{3})$/D',
                $message,
                $matches
            )
        ) {
            $status = (int) $matches[1];

            $reason = 'http_'.$status;

            if (in_array(
                $status,
                [401, 402, 403],
                true
            )) {
                $manual = true;
            } elseif ($status === 429) {
                $seconds = 3600;
            } elseif (
                $status >= 400 &&
                $status < 500
            ) {
                $manual = true;
            }
        }

        $previous = $this->snapshot();

        $state = [
            'blocked_until' => max(
                $previous['blocked_until'],
                time() + $seconds
            ),
            'manual_review' =>
                $manual || $previous['manual_review'],
            'reason' => $reason,
        ];

        if (
            !is_dir($this->directory) &&
            !@mkdir($this->directory, 0700, true) &&
            !is_dir($this->directory)
        ) {
            throw new RuntimeException(
                'SEO circuit directory unavailable.'
            );
        }

        if (is_link($this->directory)) {
            throw new RuntimeException(
                'SEO circuit directory is unsafe.'
            );
        }

        $temporary = tempnam(
            $this->directory,
            '.circuit-'
        );

        if ($temporary === false) {
            throw new RuntimeException(
                'SEO circuit write unavailable.'
            );
        }

        try {
            if (!chmod($temporary, 0600)) {
                throw new RuntimeException(
                    'SEO circuit permissions failed.'
                );
            }

            $json = json_encode(
                $state,
                JSON_THROW_ON_ERROR
            )."\n";

            $handle = @fopen($temporary, 'wb');

            if ($handle === false) {
                throw new RuntimeException(
                    'SEO circuit write failed.'
                );
            }

            try {
                if (
                    fwrite($handle, $json) !== strlen($json) ||
                    !fflush($handle) ||
                    !fsync($handle)
                ) {
                    throw new RuntimeException(
                        'SEO circuit write incomplete.'
                    );
                }
            } finally {
                fclose($handle);
            }

            if (!rename(
                $temporary,
                $this->path()
            )) {
                throw new RuntimeException(
                    'SEO circuit replacement failed.'
                );
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
