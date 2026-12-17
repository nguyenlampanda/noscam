<?php

namespace Tests\Feature\SeoAutomation;

use App\Http\Controllers\Api\PublicFreeToolsController;
use App\Http\Controllers\Api\PublicSeoController;
use App\Http\Controllers\Api\PublicTopicHubController;
use App\Models\SeoArticle;
use App\Models\User;
use App\Services\SeoAutomation\Ai\GroqProvider;
use App\Services\SeoAutomation\ManualPublication;
use App\Services\SeoAutomation\Research\EvidenceCollector;
use App\Services\SeoAutomation\Research\SourceResearch;
use App\Services\SeoAutomation\RuntimeStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class FinalRuntimeTest extends TestCase
{
    private RuntimeStore $store;

    private string $dir;

    private string $id;

    private string $url;

    private array $draft;

    private string $quote;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        foreach (['2026_12_06_220000', '2026_12_06_223000', '2026_12_17_000001'] as $date) {
            (require glob(database_path("migrations/$date*.php"))[0])->up();
        }
        $this->dir = realpath(sys_get_temp_dir()).'/fast8-'.bin2hex(random_bytes(10));
        mkdir($this->dir, 0700);
        config(['seo_automation.directory' => $this->dir, 'seo.publication_enabled' => true, 'seo_automation.manual_publish' => true]);
        $this->store = new RuntimeStore(fn () => ['writes_allowed' => true, 'generation_allowed' => true]);
        app()->instance(RuntimeStore::class, $this->store);
        $user = new User(['role' => 'admin']);
        $user->id = 17;
        Sanctum::actingAs($user);
        $this->id = hash('sha256', 'fixture');
        $this->url = '/api/admin/seo/automation/drafts/'.$this->id;
        $this->quote = str_repeat('Dữ liệu kiểm thử nguồn nội bộ. ', 6);
        $this->draft = ['id' => $this->id, 'target' => null, 'version' => null, 'topic' => 'Lịch nội dung', 'status' => 'manual_review', 'review' => [],
            'inspection' => ['issues' => []], 'evidence' => [['url' => 'https://noscam.vn/guide', 'evidence' => $this->quote]], 'created_at' => time(),
            'body' => ['title' => 'Lịch nội dung theo tháng', 'description' => 'Tổng hợp', 'heading' => 'Hướng dẫn',
                'sections' => array_fill(0, 4, ['Bước', str_repeat('Nội dung mẫu. ', 40)]), 'faq' => [], 'claims' => [['Mẫu', 'https://noscam.vn/guide']]]];
        $this->save();
    }

    private function save(): void
    {
        $s = $this->store->read();
        $s['drafts'][$this->id] = $this->draft;
        $this->store->save($s);
    }

    private function act(string $action, int $status = 200): void
    {
        $this->postJson($this->url.'/'.$action, ['confirmed' => true, 'digest' => ManualPublication::digest($this->draft)])->assertStatus($status);
    }

    private function article(string $slug = 'bai-goc'): SeoArticle
    {
        $a = new SeoArticle(['title' => 'Ban đầu', 'heading' => 'Cũ', 'slug' => $slug, 'description' => 'Mô tả', 'category' => 'guide', 'keywords' => 'A,B',
            'sections' => [['Cũ', 'Bản đầu']], 'faq' => [['Hỏi', 'Đáp']], 'status' => 'published', 'version' => 4, 'published_at' => now()->subDay()]);
        $a->first_published_at = $a->published_at;
        $a->save();

        return $a->refresh();
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            File::deleteDirectory($this->dir);
        }
        parent::tearDown();
    }

    public function test_manual_publication_and_rollback_never_delete_new_article(): void
    {
        $this->act('publish', 409);
        $this->act('approve');
        $this->assertSame(0, SeoArticle::count());
        $this->act('publish');
        $this->assertSame('published', SeoArticle::first()->status);
        $this->act('publish', 409);
        $this->act('rollback');
        $this->assertSame('draft', SeoArticle::first()->status);
        $this->assertNotNull(SeoArticle::first()->first_published_at);
        $this->act('rollback', 409);
    }

    public function test_update_restores_original_fields_keeps_slug_and_advances_version(): void
    {
        $a = $this->article();
        $this->draft['target'] = $a->slug;
        $this->draft['version'] = 4;
        $this->save();
        $this->act('approve');
        $this->act('publish');
        $this->assertSame(5, $a->fresh()->version);
        $this->assertSame('bai-goc', $a->fresh()->slug);
        $this->act('rollback');
        $this->assertSame(6, $a->fresh()->version);
        $this->assertSame(array_diff_key($a->getRawOriginal(), array_flip(['updated_at', 'version'])), array_diff_key($a->fresh()->getRawOriginal(), array_flip(['updated_at', 'version'])));
    }

    public function test_concurrent_edit_blocks_publish_and_rollback(): void
    {
        $a = $this->article();
        $this->draft['target'] = $a->slug;
        $this->draft['version'] = 3;
        $this->save();
        $this->act('approve');
        $this->act('publish', 409);
        $this->draft['version'] = 4;
        $this->save();
        $this->act('approve');
        $this->act('publish');
        $a->refresh()->increment('version');
        $this->act('rollback', 409);
    }

    public function test_flag_evidence_auth_and_digest(): void
    {
        config(['seo_automation.manual_publish' => false]);
        $this->act('approve', 403);
        config(['seo_automation.manual_publish' => true]);
        $this->postJson($this->url.'/approve', [])->assertUnprocessable();
        $this->act('approve');
        $s = $this->store->read();
        $s['drafts'][$this->id]['body']['title'] = 'Khác';
        $this->store->save($s);
        $this->act('publish', 409);
        $this->draft['evidence'] = [];
        $this->save();
        $this->act('approve', 409);
        Sanctum::actingAs(new User(['role' => 'moderator']));
        $this->act('approve', 403);
    }

    public function test_slug_collision_and_tool_protection(): void
    {
        $this->article('lich-noi-dung-theo-thang');
        $this->act('approve');
        $this->act('publish', 422);
        $this->draft['body']['title'] = 'Tính tỷ lệ tương tác';
        $this->save();
        $this->act('approve');
        $this->act('publish', 409);
        $this->assertSame(1, SeoArticle::count());
    }

    public function test_real_laravel_sitemap_with_controlled_inventory(): void
    {
        for ($i = 1; $i <= 49; $i++) {
            $this->article('mau-'.$i);
        }
        $xml = simplexml_load_string(app(PublicSeoController::class)->sitemap()->getContent());
        $this->assertCount(70, $xml->url);
        $this->assertCount(4, PublicTopicHubController::paths());
        $this->assertCount(7, PublicFreeToolsController::paths());
        $urls = [];
        foreach ($xml->url as $u) {
            $urls[] = (string) $u->loc;
        }
        $this->assertCount(70, array_unique($urls));
        foreach (array_merge(PublicFreeToolsController::paths(), PublicTopicHubController::paths()) as $path) {
            $this->assertContains('https://noscam.vn'.$path, $urls);
        }
    }

    public function test_production_requires_explicit_free_terms_and_limits(): void
    {
        $env = app()->environment();
        try {
            app()->instance('env', 'production');
            $provider = new GroqProvider(true);
            config(['app.debug' => false, 'seo_automation.credentials' => '/etc/noscam-seo/ai-providers.json',
                'seo_automation.production_drafts' => true, 'seo_automation.rpm' => 1, 'seo_automation.tpm' => 5000,
                'seo_automation.groq.free_plan_verified_until' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600), 'seo_automation.terms' => false, 'seo_automation.groq.free_plan_confirmed' => false]);
            $this->assertFalse($provider->runtimeReady());
            config(['seo_automation.terms' => true]);
            $this->assertFalse($provider->runtimeReady());
            config(['seo_automation.groq.free_plan_confirmed' => true]);
            $this->assertTrue($provider->runtimeReady());
            config(['seo_automation.production_drafts' => false]);
            $this->assertFalse($provider->runtimeReady());
        } finally {
            app()->instance('env', $env);
        }
        Http::assertNothingSent();
    }

    private function collect(string $url, string $ip, int $status, string $body): array
    {
        config(['seo_automation.fetch' => true]);
        $topic = 'tương tác instagram';
        $task = ['evaluation' => ['topic' => $topic, 'cluster' => 'instagram'], 'research' => (new SourceResearch)->plan(['cluster' => 'instagram'])];
        file_put_contents($this->dir.'/source-library.json', json_encode([['url' => $url, 'topics' => ['tuong-tac-instagram'], 'quote' => $this->quote, 'approved_at' => gmdate('c')]]));
        $cache = [];
        $collector = new EvidenceCollector(fn () => [$ip], fn () => [$status, 'text/html', $body]);

        return $collector->collect($task, [], $cache);
    }

    public function test_sources_require_matching_approved_quote_public_dns_and_no_challenge(): void
    {
        $url = 'https://help.instagram.com/123';
        foreach ([[$url, '127.0.0.1', 200], [$url, '169.254.169.254', 200], [$url, '10.0.0.1', 200], [$url, '8.8.8.8', 403], [$url, '8.8.8.8', 302], ['https://help.instagram.com.evil.invalid/', '8.8.8.8', 200]] as [$u,$ip,$status]) {
            $this->assertSame([], $this->collect($u, $ip, $status, $this->quote));
        }
        foreach (['CAPTCHA'.$this->quote, 'unrelated', str_repeat('a', 131073).$this->quote] as $body) {
            $this->assertSame([], $this->collect($url, '8.8.8.8', 200, $body));
        }
        $this->assertCount(2, $this->collect($url, '8.8.8.8', 200, $this->quote));
        Http::assertNothingSent();
    }

    public function test_publication_caps_ignore_retries_and_rollback(): void
    {
        foreach (['new' => 3, 'update' => 5] as $kind => $limit) {
            for ($i = 1; $i <= $limit; $i++) {
                DB::table('seo_automation_revisions')->insert([
                    'draft' => hash('sha256', $kind.$i), 'article_id' => $i, 'approved_by' => 17, 'published_by' => 17, 'kind' => $kind,
                    'day' => now('Asia/Ho_Chi_Minh')->toDateString(), 'version' => 1, 'published' => '{}', 'created_at' => now(), 'rolled_back_at' => now(),
                ]);
            }
            if ($kind === 'update') {
                $this->draft['target'] = $this->article()->slug;
                $this->draft['version'] = 4;
            }
            $this->save();
            $this->act('approve');
            $this->act('publish', 429);
        }
    }

    public function test_reject_and_pause_block_publication(): void
    {
        $this->act('reject');
        $this->act('approve', 409);
        $this->save();
        $this->act('approve');
        $this->store->pause();
        $this->act('publish', 409);
        $this->assertSame(0, SeoArticle::count());
    }

    public function test_commit_survives_stale_file_projection(): void
    {
        $this->act('approve');
        $previous = $this->store->read();
        $this->act('publish');
        $this->store->save($previous);
        $this->getJson($this->url)->assertOk()->assertJsonPath('status', 'published');
        $this->act('reject', 409);
        $this->act('rollback');
        $this->assertSame('draft', SeoArticle::first()->status);
    }

    public function test_unreviewed_official_content_is_cached_but_never_verified(): void
    {
        config(['seo_automation.fetch' => true]);
        $evaluation = ['topic' => 'phát triển kênh telegram', 'cluster' => 'telegram'];
        $task = ['evaluation' => $evaluation, 'research' => (new SourceResearch)->plan($evaluation)];
        $cache = [];
        $calls = 0;
        $collector = new EvidenceCollector(fn () => ['8.8.8.8'], function () use (&$calls) {
            $calls++;

            return [200, 'text/plain', $this->quote];
        });
        $this->assertSame([], $collector->collect($task, [], $cache));
        $this->assertSame([], $collector->collect($task, [], $cache));
        $this->assertCount(1, $cache);
        $this->assertSame(1, $calls);
        Http::assertNothingSent();
    }
}
