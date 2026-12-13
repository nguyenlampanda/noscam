<?php

namespace App\Console\Commands;

use App\Models\SeoArticle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ImportSeoExpansion extends Command
{
    protected $signature = 'seo:import-expansion
        {--apply : Import missing articles as drafts}
        {--expect= : Expected preview fingerprint}';

    protected $description =
        'Safely import SEO Growth V5 expansion drafts';

    public function handle(): int
    {
        try {
            return $this->executeImport();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function executeImport(): int
    {
        $path = database_path(
            'seeders/data/seo-articles-v5.json'
        );

        $originalPath = database_path(
            'seeders/data/seo-articles.json'
        );

        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException(
                'Cannot read expansion source.'
            );
        }

        $rows = json_decode(
            $raw,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $original = json_decode(
            file_get_contents($originalPath),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (
            !is_array($rows)
            || !array_is_list($rows)
            || count($rows) !== 17
        ) {
            throw new RuntimeException(
                'Expected exactly 17 expansion records.'
            );
        }

        if (count($original) !== 24) {
            throw new RuntimeException(
                'Original article count mismatch.'
            );
        }

        $originalSlugs = array_column(
            $original,
            'slug'
        );

        if (count(array_unique($originalSlugs)) !== 24) {
            throw new RuntimeException(
                'Original source contains duplicate slugs.'
            );
        }

        $validated = [];

        foreach ($rows as $row) {
            $this->validateRow($row);

            $slug = $row['slug'];

            if (in_array(
                $slug,
                $originalSlugs,
                true
            )) {
                throw new RuntimeException(
                    "Original slug collision: {$slug}"
                );
            }

            if (isset($validated[$slug])) {
                throw new RuntimeException(
                    "Duplicate expansion slug: {$slug}"
                );
            }

            $validated[$slug] = $row;
        }

        ksort($validated);

        $apply = (bool) $this->option('apply');

        $expected = (string) $this->option('expect');

        if (
            $apply
            && !preg_match('/^[a-f0-9]{64}$/', $expected)
        ) {
            throw new RuntimeException(
                'Apply requires a valid preview fingerprint.'
            );
        }

        return DB::transaction(function () use (
            $validated,
            $originalSlugs,
            $raw,
            $apply,
            $expected
        ) {
            $originalQuery = SeoArticle::query()
                ->whereIn('slug', $originalSlugs)
                ->orderBy('slug');

            if ($apply) {
                $originalQuery->lockForUpdate();
            }

            $originalRows = $originalQuery->get();

            if ($originalRows->count() !== 24) {
                throw new RuntimeException(
                    'Database must contain all 24 original articles.'
                );
            }

            $originalSnapshot = $originalRows
                ->map(fn ($article) =>
                    $article->getRawOriginal()
                )
                ->all();

            $query = SeoArticle::query()
                ->whereIn(
                    'slug',
                    array_keys($validated)
                )
                ->orderBy('slug');

            if ($apply) {
                $query->lockForUpdate();
            }

            $existing = $query
                ->get()
                ->keyBy('slug');

            $snapshot = $existing
                ->map(fn ($article) =>
                    $article->getRawOriginal()
                )
                ->all();

            $fingerprint = hash(
                'sha256',
                json_encode([
                    'source' => hash('sha256', $raw),
                    'original' => $originalSnapshot,
                    'existing' => $snapshot,
                ], JSON_THROW_ON_ERROR)
            );

            if (
                $apply
                && !hash_equals(
                    $fingerprint,
                    $expected
                )
            ) {
                throw new RuntimeException(
                    'Preview is stale. Run preview again.'
                );
            }

            $missing = 0;
            $skipped = 0;
            $created = 0;

            foreach ($validated as $slug => $row) {
                if ($existing->has($slug)) {
                    $article = $existing->get($slug);

                    $this->line(
                        "SKIP EXISTING: {$slug}"
                        ." | {$article->status}"
                    );

                    $skipped++;

                    continue;
                }

                $missing++;

                if (!$apply) {
                    $this->line(
                        "PREVIEW CREATE DRAFT: {$slug}"
                    );

                    continue;
                }

                $article = new SeoArticle();

                $article->fill([
                    'slug' => $slug,
                    'heading' => $row['heading'],
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'category' => $row['category'],
                    'keywords' => $row['keywords'],
                    'sections' => $row['sections'],
                    'faq' => $row['faq'],
                    'status' => 'draft',
                    'published_at' => null,
                    'version' => 1,
                ]);

                $article->first_published_at = null;

                $article->saveOrFail();

                $created++;

                $this->line(
                    "CREATED DRAFT: {$slug}"
                );
            }

            $after = SeoArticle::query()
                ->whereIn('slug', $originalSlugs)
                ->orderBy('slug')
                ->get()
                ->map(fn ($article) =>
                    $article->getRawOriginal()
                )
                ->all();

            if ($after !== $originalSnapshot) {
                throw new RuntimeException(
                    'Original article integrity violation.'
                );
            }

            $this->newLine();

            $this->info(
                'Original articles preserved: 24/24'
            );

            $this->line(
                'Expansion records: 17'
            );

            $this->line(
                "Missing before import: {$missing}"
            );

            $this->line(
                "Existing skipped: {$skipped}"
            );

            $this->line(
                "Created drafts: {$created}"
            );

            $this->line(
                'Articles published: 0'
            );

            $this->line(
                "Fingerprint: {$fingerprint}"
            );

            if (!$apply) {
                $this->info(
                    'PREVIEW ONLY - NO DATABASE WRITES'
                );

                $this->line(
                    'Apply command: php artisan '
                    .'seo:import-expansion --apply '
                    ."--expect={$fingerprint}"
                );
            } else {
                $this->info(
                    'DRAFT IMPORT COMPLETE'
                );
            }

            return self::SUCCESS;
        });
    }

    private function validateRow(array $row): void
    {
        $limits = [
            'slug' => 255,
            'heading' => 255,
            'title' => 255,
            'description' => 500,
            'keywords' => 2000,
        ];

        foreach ($limits as $field => $limit) {
            $value = $row[$field] ?? null;

            if (
                !is_string($value)
                || trim($value) === ''
                || mb_strlen($value) > $limit
            ) {
                throw new RuntimeException(
                    "Invalid field: {$field}"
                );
            }
        }

        if (!preg_match(
            '/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            $row['slug']
        )) {
            throw new RuntimeException(
                'Invalid slug.'
            );
        }

        if (($row['category'] ?? null) !== 'social') {
            throw new RuntimeException(
                'Invalid expansion category.'
            );
        }

        if (($row['status'] ?? null) !== 'draft') {
            throw new RuntimeException(
                'Expansion records must be drafts.'
            );
        }

        $this->validatePairs(
            $row['sections'] ?? null,
            255,
            30000,
            'sections'
        );

        $this->validatePairs(
            $row['faq'] ?? null,
            500,
            10000,
            'faq'
        );
    }

    private function validatePairs(
        mixed $items,
        int $firstLimit,
        int $secondLimit,
        string $field
    ): void {
        if (
            !is_array($items)
            || !array_is_list($items)
            || count($items) < 1
            || count($items) > 100
        ) {
            throw new RuntimeException(
                "Invalid {$field}."
            );
        }

        foreach ($items as $pair) {
            if (
                !is_array($pair)
                || !array_is_list($pair)
                || count($pair) !== 2
                || !is_string($pair[0])
                || !is_string($pair[1])
                || trim($pair[0]) === ''
                || trim($pair[1]) === ''
                || mb_strlen($pair[0]) > $firstLimit
                || mb_strlen($pair[1]) > $secondLimit
            ) {
                throw new RuntimeException(
                    "Invalid {$field} entry."
                );
            }
        }
    }
}
