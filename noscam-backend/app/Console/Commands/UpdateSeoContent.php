<?php

namespace App\Console\Commands;

use App\Models\SeoArticle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UpdateSeoContent extends Command
{
    protected $signature = 'seo:update-content
        {--apply : Apply reviewed content}
        {--expect= : Expected preview fingerprint}';

    protected $description =
        'Preview or safely update existing SEO article content';

    private const FIELDS = [
        'heading',
        'title',
        'description',
        'keywords',
        'sections',
        'faq',
    ];

    public function handle(): int
    {
        try {
            $source = database_path(
                'seeders/data/seo-articles.json'
            );

            $raw = file_get_contents($source);

            if ($raw === false) {
                throw new RuntimeException(
                    'Cannot read SEO source'
                );
            }

            $rows = json_decode(
                $raw,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (
                !is_array($rows)
                || !array_is_list($rows)
                || count($rows) !== 24
            ) {
                throw new RuntimeException(
                    'Expected exactly 24 source articles'
                );
            }

            $sourceRows = [];

            foreach ($rows as $row) {
                validator($row, [
                    'slug' => [
                        'required', 'string', 'max:255',
                        'regex:/^[a-z0-9-]+$/',
                    ],
                    'category' => [
                        'required', 'in:social,guide,digital',
                    ],
                    'heading' => [
                        'required', 'string', 'max:255',
                    ],
                    'title' => [
                        'required', 'string', 'max:255',
                    ],
                    'description' => [
                        'required', 'string', 'max:500',
                    ],
                    'keywords' => [
                        'required', 'string', 'max:2000',
                    ],
                    'sections' => [
                        'required', 'array', 'list',
                        'min:1', 'max:100',
                    ],
                    'sections.*' => [
                        'required', 'array', 'list', 'size:2',
                    ],
                    'sections.*.0' => [
                        'required', 'string', 'max:255',
                    ],
                    'sections.*.1' => [
                        'required', 'string', 'max:30000',
                    ],
                    'faq' => [
                        'required', 'array', 'list',
                        'min:1', 'max:100',
                    ],
                    'faq.*' => [
                        'required', 'array', 'list', 'size:2',
                    ],
                    'faq.*.0' => [
                        'required', 'string', 'max:500',
                    ],
                    'faq.*.1' => [
                        'required', 'string', 'max:10000',
                    ],
                ])->validate();

                $slug = $row['slug'];

                if (isset($sourceRows[$slug])) {
                    throw new RuntimeException(
                        "Duplicate source slug: {$slug}"
                    );
                }

                $sourceRows[$slug] = $row;
            }

            ksort($sourceRows);

            $apply = (bool) $this->option('apply');
            $expect = $this->option('expect');

            if (
                $apply
                && (
                    !is_string($expect)
                    || !preg_match('/^[a-f0-9]{64}$/', $expect)
                )
            ) {
                throw new RuntimeException(
                    'Apply requires a reviewed preview fingerprint'
                );
            }

            return DB::transaction(function () use (
                $sourceRows,
                $raw,
                $apply,
                $expect
            ) {
                $query = SeoArticle::query()
                    ->whereIn('slug', array_keys($sourceRows))
                    ->orderBy('slug');

                if ($apply) {
                    $query->lockForUpdate();
                }

                $articles = $query->get();

                if ($articles->count() !== 24) {
                    throw new RuntimeException(
                        'Database article inventory mismatch'
                    );
                }

                $snapshot = [];
                $changes = [];

                foreach ($articles as $article) {
                    $row = $sourceRows[$article->slug];

                    if ($article->category !== $row['category']) {
                        throw new RuntimeException(
                            "Category mismatch: {$article->slug}"
                        );
                    }

                    $snapshot[] = $article->getRawOriginal();

                    $data = [];

                    foreach (self::FIELDS as $field) {
                        $data[$field] = $row[$field];
                    }

                    $article->fill($data);

                    if ($article->isDirty(self::FIELDS)) {
                        $changes[] = $article;
                    }
                }

                $fingerprint = hash(
                    'sha256',
                    json_encode([
                        'source' => hash('sha256', $raw),
                        'database' => $snapshot,
                    ], JSON_THROW_ON_ERROR)
                );

                if (
                    $apply
                    && !hash_equals($fingerprint, $expect)
                ) {
                    throw new RuntimeException(
                        'Preview expired: source or database changed'
                    );
                }

                $this->line(
                    'Mode: '.($apply ? 'APPLY' : 'PREVIEW')
                );

                foreach ($changes as $article) {
                    $fields = array_keys(
                        $article->getDirty()
                    );

                    $this->line(implode(' | ', [
                        $article->slug,
                        'Version: '.$article->version,
                        'Fields: '.implode(', ', $fields),
                    ]));

                    if ($apply) {
                        $article->version++;
                        $article->saveOrFail();
                    }
                }

                $this->line('Articles checked: 24');
                $this->line(
                    'Articles changed: '.count($changes)
                );
                $this->line(
                    'Articles unchanged: '.(24-count($changes))
                );
                $this->line(
                    'Fingerprint: '.$fingerprint
                );
                $this->line(
                    'Database written: '.(
                        $apply && count($changes) > 0
                            ? 'YES'
                            : 'NO'
                    )
                );

                $this->info('SEO CONTENT UPDATE: PASS');

                return self::SUCCESS;
            }, 3);

        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
