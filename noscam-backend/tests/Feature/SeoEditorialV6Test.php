<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeoEditorialV6Test extends TestCase
{
    use RefreshDatabase;

    private string $package;

    private string $snapshot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            'sqlite',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            ':memory:',
            DB::connection()->getDatabaseName()
        );

        $this->package = (string) getenv('SEO_PACKAGE');

        $this->snapshot = (string) getenv('SEO_SNAPSHOT');

        if (
            !is_file($this->package)
            || !is_file($this->snapshot)
        ) {
            $this->markTestSkipped(
                'Editorial release fixtures are not supplied'
            );
        }

        $rows = json_decode(
            file_get_contents($this->snapshot),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        foreach ($rows as $row) {
            foreach (['sections', 'faq', 'keywords'] as $field) {
                if (
                    isset($row[$field])
                    && !is_string($row[$field])
                ) {
                    $row[$field] = json_encode(
                        $row[$field],
                        JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                        | JSON_THROW_ON_ERROR
                    );
                }
            }

            DB::table('seo_articles')->insert($row);
        }

        $this->assertSame(
            41,
            DB::table('seo_articles')->count()
        );
    }

    private function state(): array
    {
        return DB::table('seo_articles')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    private function editorialOptions(array $extra = []): array
    {
        return array_merge([
            '--package' => $this->package,
            '--snapshot' => $this->snapshot,
        ], $extra);
    }

    private function preview(): string
    {
        $before = $this->state();

        $exit = Artisan::call(
            'seo:editorial-v6',
            $this->editorialOptions()
        );

        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);

        $this->assertStringContainsString(
            'PREVIEW PASS',
            $output
        );

        $this->assertSame($before, $this->state());

        $this->assertSame(
            1,
            preg_match(
                '/FINGERPRINT: ([a-f0-9]{64})/',
                $output,
                $matches
            )
        );

        return $matches[1];
    }

    public function test_preview_never_changes_articles(): void
    {
        $this->preview();
    }

    public function test_apply_updates_only_expected_articles(): void
    {
        $fingerprint = $this->preview();

        $before = $this->state();

        $exit = Artisan::call(
            'seo:editorial-v6',
            $this->editorialOptions([
                '--apply' => true,
                '--expect' => $fingerprint,
            ])
        );

        $this->assertSame(
            0,
            $exit,
            Artisan::output()
        );

        $after = $this->state();

        $changed = 0;

        $protected = 0;

        foreach ($before as $index => $old) {
            $new = $after[$index];

            if ($old === $new) {
                $protected++;

                continue;
            }

            $this->assertSame(
                'published',
                $old['status']
            );

            $oldSections = json_decode(
                $old['sections'],
                true
            );

            $newSections = json_decode(
                $new['sections'],
                true
            );

            $this->assertCount(
                count($oldSections) + 3,
                $newSections
            );

            $this->assertSame(
                $oldSections,
                array_slice(
                    $newSections,
                    0,
                    count($oldSections)
                )
            );

            $this->assertSame(
                (int) $old['version'] + 1,
                (int) $new['version']
            );

            unset(
                $old['sections'],
                $old['version'],
                $old['updated_at'],
                $new['sections'],
                $new['version'],
                $new['updated_at']
            );

            $this->assertSame($old, $new);

            $changed++;
        }

        $this->assertSame(15, $changed);

        $this->assertSame(26, $protected);
    }

    public function test_apply_without_preview_is_rejected(): void
    {
        $before = $this->state();

        $exit = Artisan::call(
            'seo:editorial-v6',
            $this->editorialOptions([
                '--apply' => true,
            ])
        );

        $this->assertNotSame(0, $exit);

        $this->assertSame($before, $this->state());
    }

    public function test_wrong_fingerprint_is_rejected(): void
    {
        $before = $this->state();

        $exit = Artisan::call(
            'seo:editorial-v6',
            $this->editorialOptions([
                '--apply' => true,
                '--expect' => str_repeat('0', 64),
            ])
        );

        $this->assertNotSame(0, $exit);

        $this->assertSame($before, $this->state());
    }

    public function test_new_admin_edit_prevents_application(): void
    {
        $fingerprint = $this->preview();

        DB::table('seo_articles')
            ->where('slug', 'tang-comment-facebook')
            ->update([
                'title' => 'New admin edit',
            ]);

        $before = $this->state();

        $exit = Artisan::call(
            'seo:editorial-v6',
            $this->editorialOptions([
                '--apply' => true,
                '--expect' => $fingerprint,
            ])
        );

        $this->assertNotSame(0, $exit);

        $this->assertStringContainsString(
            'Current article changed since snapshot',
            Artisan::output()
        );

        $this->assertSame($before, $this->state());
    }

    public function test_repeated_application_is_rejected(): void
    {
        $fingerprint = $this->preview();

        $options = $this->editorialOptions([
            '--apply' => true,
            '--expect' => $fingerprint,
        ]);

        $this->assertSame(
            0,
            Artisan::call('seo:editorial-v6', $options),
            Artisan::output()
        );

        $before = $this->state();

        $this->assertNotSame(
            0,
            Artisan::call('seo:editorial-v6', $options)
        );

        $this->assertSame($before, $this->state());
    }
}
