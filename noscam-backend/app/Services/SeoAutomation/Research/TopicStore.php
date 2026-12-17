<?php

namespace App\Services\SeoAutomation\Research;

use RuntimeException;

final class TopicStore
{
    public function __construct(
        private readonly string $directory
    ) {
    }

    public function save(array $report): void
    {
        if (
            ($report['schema'] ?? null) !== 1 ||
            ($report['mode'] ?? null)
                !== 'research_only' ||
            ($report['auto_publish_enabled'] ?? null)
                !== false ||
            !is_array($report['topics'] ?? null) ||
            count($report['topics']) > 100
        ) {
            throw new RuntimeException(
                'Invalid SEO research report.'
            );
        }

        $json = json_encode(
            $report,
            JSON_UNESCAPED_UNICODE
            | JSON_THROW_ON_ERROR
        );

        if (strlen($json) > 2097152) {
            throw new RuntimeException(
                'SEO research storage limit exceeded.'
            );
        }

        if (
            !is_dir($this->directory) &&
            !@mkdir($this->directory, 0700, true) &&
            !is_dir($this->directory)
        ) {
            throw new RuntimeException(
                'SEO research directory unavailable.'
            );
        }

        if (is_link($this->directory)) {
            throw new RuntimeException(
                'Unsafe SEO research directory.'
            );
        }

        $path = $this->directory.'/topics.json';
        $lock = $this->directory.'/topics.lock';

        if (is_link($path) || is_link($lock)) {
            throw new RuntimeException(
                'Unsafe SEO research state.'
            );
        }

        $handle = @fopen($lock, 'c+');

        if ($handle === false) {
            throw new RuntimeException(
                'SEO research lock unavailable.'
            );
        }

        try {
            if (
                !chmod($lock, 0600) ||
                !flock($handle, LOCK_EX | LOCK_NB)
            ) {
                throw new RuntimeException(
                    'SEO research store busy.'
                );
            }

            $temporary = tempnam(
                $this->directory,
                '.topics-'
            );

            if ($temporary === false) {
                throw new RuntimeException(
                    'SEO research write unavailable.'
                );
            }

            try {
                if (
                    !chmod($temporary, 0600) ||
                    file_put_contents(
                        $temporary,
                        $json
                    ) !== strlen($json) ||
                    !rename($temporary, $path)
                ) {
                    throw new RuntimeException(
                        'SEO research write failed.'
                    );
                }
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function load(): array
    {
        $path = $this->directory.'/topics.json';

        if (
            is_link($path) ||
            !is_file($path) ||
            filesize($path) > 2097152
        ) {
            throw new RuntimeException(
                'SEO research state unavailable.'
            );
        }

        $data = json_decode(
            file_get_contents($path),
            true,
            32,
            JSON_THROW_ON_ERROR
        );

        if (
            !is_array($data) ||
            ($data['schema'] ?? null) !== 1 ||
            ($data['mode'] ?? null)
                !== 'research_only' ||
            ($data['auto_publish_enabled'] ?? null)
                !== false ||
            !is_array($data['topics'] ?? null) ||
            count($data['topics']) > 100
        ) {
            throw new RuntimeException(
                'Invalid SEO research state.'
            );
        }

        return $data;
    }
}
