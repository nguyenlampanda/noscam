<?php

namespace App\Services\SeoAutomation;

use App\Services\SeoAutomation\Safety\ResourceGuard;
use RuntimeException;

final class RuntimeStore
{
    public readonly string $dir;

    public function __construct(private readonly ?\Closure $probe = null)
    {
        $this->dir = config('seo_automation.directory');
    }

    public function resources(): array
    {
        return $this->probe ? ($this->probe)() : (new ResourceGuard)->inspect();
    }

    private function writable(): void
    {
        if (! ($this->resources()['writes_allowed'] ?? false) || is_link($this->dir)) {
            throw new RuntimeException('Storage blocked');
        }
        if (! is_dir($this->dir) && ! @mkdir($this->dir, 0700, true) && ! is_dir($this->dir)) {
            throw new RuntimeException('Storage unavailable');
        }
    }

    public function exclusive(\Closure $work): mixed
    {
        $this->writable();
        $lock = fopen($this->dir.'/runtime.lock', 'c');
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Busy');
            }

            return $work();
        } finally {
            fclose($lock);
        }
    }

    public function paused(): bool
    {
        clearstatcache();

        return file_exists($this->dir.'/paused');
    }

    public function pause(): void
    {
        $this->writable();
        if (! touch($this->dir.'/paused')) {
            throw new RuntimeException('Pause failed');
        }
    }

    public function read(): array
    {
        $path = $this->dir.'/runtime.json';
        if (is_link($this->dir) || is_link($path) || (!file_exists($path) && file_exists($this->dir.'/quota.json'))) {
            throw new RuntimeException('Unsafe or missing runtime state');
        }
        if (! file_exists($path)) {
            return ['schema' => 1, 'queue' => [], 'drafts' => [], 'history' => [], 'daily' => [], 'work' => null, 'next' => 0];
        }
        $s = json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        if (($s['schema'] ?? null) !== 1 || ! is_int($s['next'] ?? null) || ! array_key_exists('work', $s)) {
            throw new RuntimeException('Invalid state');
        }
        foreach (['queue', 'drafts', 'history', 'daily'] as $field) {
            if (! is_array($s[$field] ?? null)) {
                throw new RuntimeException('Invalid state');
            }
        }

        return $s;
    }

    public function save(array $s): void
    {
        $this->writable();
        $s['updated_at'] = now()->toIso8601String();
        $json = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $tmp = tempnam($this->dir, 'state-');
        if (dirname($tmp) !== $this->dir || file_put_contents($tmp, $json) !== strlen($json)
            || ! rename($tmp, $this->dir.'/runtime.json')) {
            throw new RuntimeException('State write failed');
        }
    }
}
