<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ImportSeoKnowledgeV7 extends Command
{
    protected $signature = 'seo:import-knowledge-v7
        {--apply : Insert the eight reviewed articles}
        {--approve-production : Explicit production approval}
        {--backup-dir= : Required backup directory for apply}';

    protected $description =
        'Safely import eight reviewed SEO knowledge articles';

    private const SHA256 =
        '4003a31168187acf4e7ecd50a13c52601'
        .'c411611aa32ddc8c5a141583bdc1a0e';

    private const SLUGS = [
        'kiem-tra-so-tai-khoan-ngan-hang-lua-dao',
        'kiem-tra-shop-online-uy-tin',
        'nhan-biet-instagram-gia-mao',
        'nhan-biet-facebook-lua-dao',
        'lam-gi-khi-chuyen-tien-cho-ke-lua-dao',
        'cach-bao-mat-tai-khoan-instagram',
        'phat-trien-instagram-cho-nguoi-ban-hang',
        'phat-trien-tiktok-cho-shop-online',
    ];

    private function ensure(
        bool $condition,
        string $message
    ): void {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    private function snapshot(): array
    {
        return DB::table('seo_articles')
            ->orderBy('slug')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    private function encode(mixed $value): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_PRETTY_PRINT |
            JSON_THROW_ON_ERROR
        );
    }

    public function handle(): int
    {
        try {
            return $this->executeImport();
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }

    private function executeImport(): int
    {
        $apply = (bool) $this->option('apply');

        $path = database_path(
            'seeders/data/seo-knowledge-v7.json'
        );

        $this->ensure(
            is_file($path),
            'Import package missing'
        );

        $this->ensure(
            hash_file('sha256', $path) === self::SHA256,
            'Import package SHA256 mismatch'
        );

        $articles = json_decode(
            file_get_contents($path),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->ensure(
            count($articles) === 8,
            'Expected exactly eight articles'
        );

        $actualSlugs = array_column($articles, 'slug');
        $expectedSlugs = self::SLUGS;

        sort($actualSlugs);
        sort($expectedSlugs);

        $this->ensure(
            $actualSlugs === $expectedSlugs,
            'Article allowlist mismatch'
        );

        foreach ($articles as $article) {
            $this->ensure(
                $article['status'] === 'draft',
                'Unexpected candidate status'
            );

            $this->ensure(
                $article['category'] === 'guide',
                'Unexpected article category'
            );

            foreach ([
                'slug',
                'heading',
                'title',
                'description',
                'keywords',
            ] as $field) {
                $this->ensure(
                    isset($article[$field]) &&
                    is_string($article[$field]) &&
                    trim($article[$field]) !== '',
                    'Invalid field: '.$field
                );
            }

            $this->ensure(
                count($article['sections']) === 12,
                'Unexpected section count'
            );

            $this->ensure(
                count($article['faq']) === 5,
                'Unexpected FAQ count'
            );

            foreach (['sections', 'faq'] as $field) {
                foreach ($article[$field] as $pair) {
                    $this->ensure(
                        is_array($pair) &&
                        count($pair) === 2 &&
                        is_string($pair[0]) &&
                        is_string($pair[1]) &&
                        trim($pair[0]) !== '' &&
                        trim($pair[1]) !== '',
                        'Invalid content pair'
                    );
                }
            }
        }

        $this->info('Package SHA256: PASS');
        $this->info('Article allowlist: 8/8 PASS');
        $this->info('Content validation: 8/8 PASS');

        if ($apply) {
            $driver = DB::connection()->getDriverName();

            if (app()->environment('testing')) {
                $this->ensure(
                    $driver === 'sqlite',
                    'Testing apply requires SQLite'
                );

                $expected = getenv('SEO_TEST_DATABASE');

                $this->ensure(
                    $expected &&
                    DB::connection()->getDatabaseName()
                        === $expected,
                    'Unexpected test database'
                );
            } else {
                $this->ensure(
                    app()->environment('production') &&
                    $driver === 'mysql' &&
                    $this->option('approve-production'),
                    'Production approval required'
                );
            }

            $backupDir = $this->option('backup-dir');

            $this->ensure(
                is_string($backupDir) &&
                str_starts_with($backupDir, '/') &&
                is_dir($backupDir) &&
                is_writable($backupDir),
                'Writable absolute backup directory required'
            );
        }

        DB::transaction(function () use (
            $articles,
            $apply
        ) {
            $query = DB::table('seo_articles')
                ->orderBy('slug');

            if ($apply) {
                $query->lockForUpdate();
            }

            $before = $query->get()
                ->map(fn ($row) => (array) $row)
                ->all();

            $this->ensure(
                count($before) === 41,
                'Expected exactly 41 existing articles'
            );

            foreach ($before as $row) {
                $this->ensure(
                    $row['status'] === 'published',
                    'Unexpected existing article status'
                );
            }

            $existing = array_column($before, 'slug');

            $this->ensure(
                count(array_intersect(
                    $existing,
                    self::SLUGS
                )) === 0,
                'Slug collision detected'
            );

            $this->info('Existing articles: 41/41');
            $this->info('Slug collisions: 0');

            foreach ($articles as $article) {
                $this->line(
                    'Insert candidate: '.$article['slug']
                );
            }

            if (!$apply) {
                $this->info('PREVIEW PASS');
                $this->info('Database writes: NO');

                return;
            }

            $backupPath = rtrim(
                $this->option('backup-dir'),
                '/'
            ).'/seo-articles-before-import.json';

            $this->ensure(
                !file_exists($backupPath),
                'Backup already exists; refusing overwrite'
            );

            $backup = $this->encode($before)."\n";

            $handle = fopen($backupPath, 'xb');

            $this->ensure(
                $handle !== false,
                'Cannot create backup'
            );

            chmod($backupPath, 0600);

            $written = fwrite($handle, $backup);

            fflush($handle);
            fclose($handle);

            $this->ensure(
                $written === strlen($backup) &&
                file_get_contents($backupPath) === $backup,
                'Backup integrity failed'
            );

            $this->info(
                'Backup SHA256: '
                .hash_file('sha256', $backupPath)
            );

            $timestamp = now()->format('Y-m-d H:i:s');

            foreach ($articles as $article) {
                DB::table('seo_articles')->insert([
                    'slug' => $article['slug'],
                    'heading' => $article['heading'],
                    'title' => $article['title'],
                    'description' => $article['description'],
                    'category' => $article['category'],
                    'keywords' => $article['keywords'],
                    'sections' => $this->encode(
                        $article['sections']
                    ),
                    'faq' => $this->encode(
                        $article['faq']
                    ),
                    'status' => 'published',
                    'version' => 1,
                    'first_published_at' => $timestamp,
                    'published_at' => $timestamp,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
            }

            $after = $this->snapshot();

            $this->ensure(
                count($after) === 49,
                'Unexpected final article count'
            );

            $preserved = array_values(array_filter(
                $after,
                fn ($row) => !in_array(
                    $row['slug'],
                    self::SLUGS,
                    true
                )
            ));

            $this->ensure(
                $before === $preserved,
                'Existing article data changed'
            );

            foreach ($articles as $article) {
                $saved = DB::table('seo_articles')
                    ->where('slug', $article['slug'])
                    ->first();

                $this->ensure(
                    $saved !== null &&
                    $saved->status === 'published' &&
                    (int) $saved->version === 1,
                    'Inserted article state mismatch'
                );

                foreach ([
                    'slug',
                    'heading',
                    'title',
                    'description',
                    'category',
                    'keywords',
                ] as $field) {
                    $this->ensure(
                        $saved->{$field} === $article[$field],
                        'Inserted field mismatch: '.$field
                    );
                }

                foreach (['sections', 'faq'] as $field) {
                    $this->ensure(
                        json_decode(
                            $saved->{$field},
                            true,
                            512,
                            JSON_THROW_ON_ERROR
                        ) === $article[$field],
                        'Inserted content mismatch: '.$field
                    );
                }
            }

            $this->info(
                'Existing articles: 41/41 EXACT MATCH'
            );

            $this->info('Inserted articles: 8/8 VERIFIED');
        });

        if ($apply) {
            $this->info('TRANSACTION COMMITTED');
            $this->info('Published articles: 49/49');
        }

        return self::SUCCESS;
    }
}
