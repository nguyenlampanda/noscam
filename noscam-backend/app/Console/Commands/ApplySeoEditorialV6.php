<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ApplySeoEditorialV6 extends Command
{
    protected $signature = 'seo:editorial-v6
        {--package= : Editorial package JSON}
        {--snapshot= : Original production snapshot JSON}
        {--apply : Apply validated editorial changes}
        {--expect= : Expected preview fingerprint}';

    protected $description =
        'Preview or safely apply the NoScam V6 editorial upgrade';

    private const TARGETS = [
        'tang-comment-facebook',
        'tang-comment-instagram',
        'tang-comment-tiktok',
        'tang-like-threads',
        'tang-like-twitter',
        'tang-luu-instagram',
        'tang-luu-tiktok',
        'tang-repost-instagram',
        'tang-repost-threads',
        'tang-repost-tiktok',
        'tang-share-facebook',
        'tang-share-instagram',
        'tang-share-tiktok',
        'tang-thanh-vien-facebook',
        'tang-view-twitter',
    ];

    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    private function readJson(string $path): array
    {
        $this->ensure(
            is_file($path) && is_readable($path),
            'Missing or unreadable input: '.$path
        );

        $data = json_decode(
            file_get_contents($path),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->ensure(is_array($data), 'Invalid JSON input');

        return $data;
    }

    private function normalize(array $row): array
    {
        foreach (['sections', 'faq', 'keywords'] as $field) {
            if (
                isset($row[$field])
                && is_string($row[$field])
            ) {
                $decoded = json_decode($row[$field], true);

                if (json_last_error() === JSON_ERROR_NONE) {
                    $row[$field] = $decoded;
                }
            }
        }

        ksort($row);

        return $row;
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    private function encode(mixed $value): string
    {
        return json_encode(
            $this->canonicalize($value),
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR
        );
    }

    private function fingerprint(array $row): string
    {
        return hash('sha256', $this->encode($row));
    }

    public function handle(): int
    {
        try {
            return $this->executeEditorial();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function executeEditorial(): int
    {
        $packagePath = (string) $this->option('package');
        $snapshotPath = (string) $this->option('snapshot');

        $apply = (bool) $this->option('apply');

        $expect = (string) $this->option('expect');

        if ($apply) {
            $this->ensure(
                preg_match('/^[a-f0-9]{64}$/D', $expect) === 1,
                'Apply requires a valid preview fingerprint'
            );
        }

        $package = $this->readJson($packagePath);

        $snapshot = $this->readJson($snapshotPath);

        $this->ensure(
            ($package['version'] ?? null) === 1,
            'Unsupported package version'
        );

        $this->ensure(
            ($package['allowed_fields'] ?? null) === ['sections'],
            'Unexpected allowed fields'
        );

        $this->ensure(
            hash_equals(
                (string) ($package['source_sha256'] ?? ''),
                hash_file('sha256', $snapshotPath)
            ),
            'Snapshot fingerprint mismatch'
        );

        $this->ensure(
            count($snapshot) === 41,
            'Unexpected snapshot catalog count'
        );

        $this->ensure(
            ($package['expected_updates'] ?? null) === 15,
            'Unexpected update count'
        );

        $changes = $package['changes'] ?? [];

        $this->ensure(
            is_array($changes) && count($changes) === 15,
            'Expected exactly 15 changes'
        );

        $targetSlugs = array_column($changes, 'slug');

        $expectedSlugs = self::TARGETS;

        sort($targetSlugs);
        sort($expectedSlugs);

        $this->ensure(
            $targetSlugs === $expectedSlugs,
            'Editorial target list mismatch'
        );

        $original = [];

        foreach ($snapshot as $row) {
            $slug = $row['slug'] ?? '';

            $this->ensure(
                is_string($slug)
                && $slug !== ''
                && !isset($original[$slug]),
                'Invalid snapshot slug'
            );

            $original[$slug] = $this->normalize($row);
        }

        $plan = [];

        foreach ($changes as $change) {
            $slug = $change['slug'];

            $this->ensure(
                isset($original[$slug]),
                'Missing original article: '.$slug
            );

            $before = $original[$slug];

            $this->ensure(
                $before['status'] === 'published',
                'Target is not published: '.$slug
            );

            $this->ensure(
                ($change['changed_fields'] ?? null) === ['sections'],
                'Unexpected changed fields: '.$slug
            );

            $this->ensure(
                hash_equals(
                    (string) $change['before_sha256'],
                    $this->fingerprint($before)
                ),
                'Original content fingerprint mismatch: '.$slug
            );

            $additions = $change['new_sections'] ?? [];

            $this->ensure(
                is_array($additions)
                && count($additions) === 3,
                'Expected three new sections: '.$slug
            );

            $sections = $before['sections'];

            $this->ensure(
                is_array($sections),
                'Invalid original sections: '.$slug
            );

            $headings = [];

            foreach ($sections as $section) {
                $this->ensure(
                    is_array($section)
                    && count($section) === 2
                    && is_string($section[0])
                    && is_string($section[1]),
                    'Invalid original section: '.$slug
                );

                $headings[] = mb_strtolower(
                    trim($section[0])
                );
            }

            foreach ($additions as $section) {
                $this->ensure(
                    is_array($section)
                    && count($section) === 2
                    && is_string($section[0])
                    && is_string($section[1])
                    && trim($section[0]) !== ''
                    && trim($section[1]) !== '',
                    'Invalid new section: '.$slug
                );

                $heading = mb_strtolower(trim($section[0]));

                $this->ensure(
                    !in_array($heading, $headings, true),
                    'Duplicate heading: '.$slug
                );

                $headings[] = $heading;

                $sections[] = $section;
            }

            $after = $before;

            $after['sections'] = $sections;

            $this->ensure(
                hash_equals(
                    (string) $change['after_sha256'],
                    $this->fingerprint($after)
                ),
                'New content fingerprint mismatch: '.$slug
            );

            $plan[$slug] = [
                'before' => $before,
                'after' => $after,
            ];
        }

        ksort($plan);

        return DB::transaction(function () use (
            $apply,
            $expect,
            $plan,
            $packagePath,
            $snapshotPath,
            $original
        ) {
            $query = DB::table('seo_articles')
                ->orderBy('id');

            if ($apply) {
                $query->lockForUpdate();
            }

            $rows = $query->get();

            $this->ensure(
                $rows->count() === 41,
                'Current catalog count changed'
            );

            $current = [];

            foreach ($rows as $row) {
                $current[$row->slug] = $this->normalize(
                    (array) $row
                );
            }

            $published = count(array_filter(
                $current,
                fn ($row) => $row['status'] === 'published'
            ));

            $drafts = count(array_filter(
                $current,
                fn ($row) => $row['status'] === 'draft'
            ));

            $this->ensure(
                $published === 39 && $drafts === 2,
                'Current publication catalog changed'
            );

            foreach ($original as $slug => $before) {
                $this->ensure(
                    isset($current[$slug]),
                    'Missing current article: '.$slug
                );

                $this->ensure(
                    $this->fingerprint($current[$slug])
                    === $this->fingerprint($before),
                    'Current article changed since snapshot: '.$slug
                );
            }

            $fingerprint = hash(
                'sha256',
                $this->encode([
                    'package' => hash_file(
                        'sha256',
                        $packagePath
                    ),
                    'snapshot' => hash_file(
                        'sha256',
                        $snapshotPath
                    ),
                    'plan' => $plan,
                    'current' => $current,
                ])
            );

            foreach ($plan as $slug => $item) {
                $this->line(
                    $slug.' | sections: '
                    .count($item['before']['sections'])
                    .' -> '
                    .count($item['after']['sections'])
                );
            }

            $this->info('Catalog: 41/39/2 PASS');

            $this->info('Protected articles: 26');

            $this->line('FINGERPRINT: '.$fingerprint);

            if (!$apply) {
                $this->info('PREVIEW PASS');

                $this->line('Database writes: NONE');

                return self::SUCCESS;
            }

            $this->ensure(
                hash_equals($fingerprint, $expect),
                'Stale or invalid preview fingerprint'
            );

            foreach ($plan as $slug => $item) {
                $before = $item['before'];

                $updated = DB::table('seo_articles')
                    ->where('id', $before['id'])
                    ->where('slug', $slug)
                    ->where('status', 'published')
                    ->update([
                        'sections' => json_encode(
                            $item['after']['sections'],
                            JSON_UNESCAPED_UNICODE
                            | JSON_UNESCAPED_SLASHES
                            | JSON_THROW_ON_ERROR
                        ),
                        'version' => (int) $before['version'] + 1,
                        'updated_at' => now(),
                    ]);

                $this->ensure(
                    $updated === 1,
                    'Unexpected update result: '.$slug
                );
            }

            $verified = DB::table('seo_articles')
                ->orderBy('id')
                ->get();

            $this->ensure(
                $verified->count() === 41,
                'Post-update catalog mismatch'
            );

            foreach ($verified as $row) {
                $slug = $row->slug;

                $actual = $this->normalize((array) $row);

                $this->ensure(
                    isset($current[$slug]),
                    'Unexpected post-update article'
                );

                if (!isset($plan[$slug])) {
                    $this->ensure(
                        $this->fingerprint($actual)
                        === $this->fingerprint($current[$slug]),
                        'Protected article changed: '.$slug
                    );

                    continue;
                }

                $expected = $plan[$slug]['after'];

                $this->ensure(
                    (int) $actual['version']
                    === (int) $current[$slug]['version'] + 1,
                    'Version mismatch: '.$slug
                );

                unset(
                    $actual['version'],
                    $actual['updated_at'],
                    $expected['version'],
                    $expected['updated_at']
                );

                $this->ensure(
                    $this->fingerprint($actual)
                    === $this->fingerprint($expected),
                    'Post-update content mismatch: '.$slug
                );
            }

            $this->info('Updated articles: 15/15');

            $this->info('Protected articles: 26/26');

            $this->info('Publication identity: PRESERVED');

            return self::SUCCESS;
        });
    }
}
