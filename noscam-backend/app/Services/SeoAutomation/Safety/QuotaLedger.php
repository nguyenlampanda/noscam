<?php

namespace App\Services\SeoAutomation\Safety;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class QuotaLedger
{
    public function __construct(
        private readonly string $directory,
        private readonly ?Closure $clock = null
    ) {
    }

    private function now(): DateTimeImmutable
    {
        $now = $this->clock !== null
            ? ($this->clock)()
            : new DateTimeImmutable('now');

        return $now->setTimezone(
            new DateTimeZone('Asia/Ho_Chi_Minh')
        );
    }

    private function ensureDirectory(): void
    {
        if (
            !is_dir($this->directory) &&
            !@mkdir($this->directory, 0700, true) &&
            !is_dir($this->directory)
        ) {
            throw new RuntimeException(
                'SEO quota directory unavailable.'
            );
        }

        if (
            is_link($this->directory) ||
            !is_writable($this->directory)
        ) {
            throw new RuntimeException(
                'SEO quota directory is unsafe.'
            );
        }
    }

    private function freshState(string $day): array
    {
        return [
            'schema' => 1,
            'day' => $day,
            'requests' => 0,
            'tokens' => 0,
            'active' => null,
        ];
    }

    private function loadState(): array
    {
        $path = $this->directory.'/quota.json';

        $day = $this->now()->format('Y-m-d');

        if (is_link($path)) {
            throw new RuntimeException(
                'SEO quota state is unsafe.'
            );
        }

        if (!file_exists($path)) {
            return $this->freshState($day);
        }

        $size = @filesize($path);

        if (
            $size === false ||
            $size < 1 ||
            $size > 65536
        ) {
            throw new RuntimeException(
                'SEO quota state size is invalid.'
            );
        }

        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException(
                'SEO quota state cannot be read.'
            );
        }

        try {
            $state = json_decode(
                $raw,
                true,
                16,
                JSON_THROW_ON_ERROR
            );
        } catch (\Throwable) {
            throw new RuntimeException(
                'SEO quota state is corrupted.'
            );
        }

        if (
            !is_array($state) ||
            ($state['schema'] ?? null) !== 1 ||
            !is_string($state['day'] ?? null) ||
            !preg_match(
                '/^\d{4}-\d{2}-\d{2}$/D',
                $state['day']
            ) ||
            !is_int($state['requests'] ?? null) ||
            !is_int($state['tokens'] ?? null) ||
            $state['requests'] < 0 ||
            $state['tokens'] < 0 ||
            !array_key_exists('active', $state)
        ) {
            throw new RuntimeException(
                'SEO quota state is invalid.'
            );
        }

        if ($state['active'] !== null) {
            $active = $state['active'];

            if (
                !is_array($active) ||
                !is_string($active['id'] ?? null) ||
                !preg_match(
                    '/^[a-f0-9]{32}$/D',
                    $active['id']
                ) ||
                !is_int($active['reserved'] ?? null) ||
                $active['reserved'] <= 0 ||
                $active['reserved'] > $state['tokens'] ||
                $state['requests'] < 1
            ) {
                throw new RuntimeException(
                    'SEO quota reservation is invalid.'
                );
            }
        }

        if ($state['day'] > $day) {
            throw new RuntimeException(
                'SEO quota clock moved backwards.'
            );
        }

        // Do not reset a reservation that crosses midnight.
        if (
            $state['day'] < $day &&
            $state['active'] === null
        ) {
            return $this->freshState($day);
        }

        return $state;
    }

    private function saveState(array $state): void
    {
        $path = $this->directory.'/quota.json';

        $temporary = tempnam(
            $this->directory,
            '.quota-'
        );

        if ($temporary === false) {
            throw new RuntimeException(
                'SEO quota temporary file unavailable.'
            );
        }

        try {
            if (!chmod($temporary, 0600)) {
                throw new RuntimeException(
                    'SEO quota permissions failed.'
                );
            }

            $json = json_encode(
                $state,
                JSON_THROW_ON_ERROR
            )."\n";

            $handle = @fopen($temporary, 'wb');

            if ($handle === false) {
                throw new RuntimeException(
                    'SEO quota write failed.'
                );
            }

            try {
                if (
                    fwrite($handle, $json) !== strlen($json) ||
                    !fflush($handle) ||
                    !fsync($handle)
                ) {
                    throw new RuntimeException(
                        'SEO quota write incomplete.'
                    );
                }
            } finally {
                fclose($handle);
            }

            if (!rename($temporary, $path)) {
                throw new RuntimeException(
                    'SEO quota atomic replacement failed.'
                );
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function locked(Closure $callback): mixed
    {
        $this->ensureDirectory();

        $path = $this->directory.'/quota.lock';

        if (is_link($path)) {
            throw new RuntimeException(
                'SEO quota lock is unsafe.'
            );
        }

        $handle = @fopen($path, 'c+');

        if ($handle === false) {
            throw new RuntimeException(
                'SEO quota lock unavailable.'
            );
        }

        try {
            if (!chmod($path, 0600)) {
                throw new RuntimeException(
                    'SEO quota lock permissions failed.'
                );
            }

            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException(
                    'SEO quota ledger is busy.'
                );
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function reserve(int $tokens): array
    {
        return $this->locked(function () use ($tokens) {
            $state = $this->loadState();

            $policy = (new QuotaPolicy())->evaluate(
                $state['requests'],
                $state['tokens'],
                $tokens,
                $state['active'] === null ? 0 : 1
            );

            if (!$policy['allowed']) {
                throw new RuntimeException(
                    'SEO quota denied: '.
                    implode(',', $policy['reasons'])
                );
            }

            $reservation = [
                'id' => bin2hex(random_bytes(16)),
                'reserved' => $tokens,
            ];

            $state['requests']++;
            $state['tokens'] += $tokens;
            $state['active'] = $reservation;

            $this->saveState($state);

            return $reservation;
        });
    }

    public function settle(
        string $id,
        ?int $actualTokens
    ): array {
        return $this->locked(
            function () use ($id, $actualTokens) {
                $state = $this->loadState();

                $active = $state['active'];

                if (
                    $active === null ||
                    !hash_equals($active['id'], $id)
                ) {
                    throw new RuntimeException(
                        'SEO quota reservation mismatch.'
                    );
                }

                // Missing or invalid usage retains reservation.
                if (
                    $actualTokens !== null &&
                    $actualTokens > 0
                ) {
                    $base = $state['tokens']
                        - $active['reserved'];

                    if (
                        $actualTokens >
                        PHP_INT_MAX - $base
                    ) {
                        throw new RuntimeException(
                            'SEO quota token overflow.'
                        );
                    }

                    $state['tokens'] =
                        $base + $actualTokens;
                }

                $state['active'] = null;

                // Conservatively charge a request crossing
                // midnight to the new day as well.
                $today = $this->now()->format('Y-m-d');

                if ($state['day'] < $today) {
                    $state = [
                        'schema' => 1,
                        'day' => $today,
                        'requests' => 1,
                        'tokens' => $actualTokens !== null
                            && $actualTokens > 0
                            ? $actualTokens
                            : $active['reserved'],
                        'active' => null,
                    ];
                }

                $this->saveState($state);

                return $state;
            }
        );
    }

    public function exclusive(
        Closure $callback
    ): mixed {
        $this->ensureDirectory();

        $path = $this->directory.'/execution.lock';

        if (is_link($path)) {
            throw new RuntimeException(
                'SEO execution lock is unsafe.'
            );
        }

        $handle = @fopen($path, 'c+');

        if ($handle === false) {
            throw new RuntimeException(
                'SEO execution lock unavailable.'
            );
        }

        try {
            if (!chmod($path, 0600)) {
                throw new RuntimeException(
                    'SEO execution permissions failed.'
                );
            }

            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException(
                    'SEO AI execution is busy.'
                );
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    // Explicit recovery only. The caller must verify
    // that the previous provider request has ended.
    public function recoverInterrupted(
        string $expectedId,
        bool $providerRequestEnded
    ): array {
        if (!$providerRequestEnded) {
            throw new RuntimeException(
                'SEO recovery requires confirmation.'
            );
        }

        return $this->exclusive(
            fn () => $this->settle(
                $expectedId,
                null
            )
        );
    }

    public function snapshot(): array
    {
        return $this->locked(
            fn () => $this->loadState()
        );
    }
}
