<?php

namespace Tests\Feature\SeoAutomation;

use App\Models\User;
use App\Services\SeoAutomation\AutomationRuntime;
use App\Services\SeoAutomation\RuntimeStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RuntimeTest extends TestCase
{
    private string $dir;

    private RuntimeStore $store;

    private AutomationRuntime $runtime;

    private const API = '/api/admin/seo/automation';

    private const TOPIC = 'cách xây dựng lịch nội dung';

    private const MOCK = 'mock-test-only-credential';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
        Http::preventStrayRequests();
        DB::statement('create table seo_articles (slug text, title text, heading text, status text, version integer, sections text)');
        $this->dir = realpath(sys_get_temp_dir()).'/fast7-'.bin2hex(random_bytes(8));
        mkdir($this->dir.'/verified', 0700, true);
        $key = $this->dir.'/mock.json';
        file_put_contents($key, json_encode(['groq' => ['api_key' => self::MOCK]]));
        chmod($key, 0600);
        config(['seo_automation.terms' => true, 'seo_automation.rpm' => 1, 'seo_automation.candidates' => [], 'seo_automation.directory' => $this->dir, 'seo_automation.credentials' => $key,
            'seo_automation.enabled' => true, 'seo_automation.generation_enabled' => true,
            'seo_automation.groq.free_plan_confirmed' => true, 'seo_automation.tpm' => 12000,
            'seo_automation.groq.free_plan_verified_until' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)]);
        $this->store = new RuntimeStore(fn () => ['generation_allowed' => true, 'writes_allowed' => true, 'status' => 'normal']);
        app()->instance(RuntimeStore::class, $this->store);
        $this->runtime = app(AutomationRuntime::class);
        $this->seedTopic();
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            File::deleteDirectory($this->dir);
        }
        parent::tearDown();
    }

    private function seedTopic(string $topic = self::TOPIC, string $url = 'https://noscam.vn/guide', ?string $target = null): void
    {
        $row = ['keys' => [$topic], 'impressions' => 105, 'position' => 10, 'clicks' => 2];
        Cache::put('monitoring:gsc-performance:28', ['checked_at' => now()->toIso8601String(),
            'result' => ['days' => 28, 'has_finalized_data' => true, 'groups' => [
                'query' => ['available' => true, 'data' => [$row]],
                'query_page' => ['available' => true, 'data' => []]]]]);
        file_put_contents($this->dir.'/verified/'.hash('sha256', $topic).'.json', json_encode([
            'topic' => $topic, 'low_risk' => true, 'overlap_checked' => true, 'verified_at' => gmdate('c'),
            'target' => $target, 'version' => $target ? 1 : null,
            'sources' => [['verified' => true, 'url' => $url, 'evidence' => 'Ví dụ kiểm thử nội bộ']]]));
    }

    private function tick(): string
    {
        $s = $this->store->read();
        $s['next'] = 0;
        $this->store->save($s);

        return $this->runtime->run();
    }

    private function fakeStages(): void
    {
        $seq = Http::sequence();
        foreach ([['outline' => ['Ý chính']], ['title' => 'Lịch nội dung tháng', 'heading' => 'Lịch', 'description' => 'Bài thử',
            'sections' => array_fill(0, 4, ['Thử', 'Ví dụ']), 'claims' => [['Ví dụ', 'https://noscam.vn/guide']]], ['issues' => []]] as $result) {
            $seq->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode($result)]]],
                'usage' => ['total_tokens' => 100]], 200, ['X-RateLimit-Remaining-Tokens' => '0', 'X-RateLimit-Reset-Tokens' => '2m3s']);
        }
        Http::fake(['api.groq.com/*' => $seq]);
    }

    public function test_three_stages_and_duplicate_protection(): void
    {
        $this->fakeStages();
        $this->assertSame('planner', $this->runtime->run());
        $this->assertGreaterThan(time() + 120, $this->store->read()['next']);
        $this->assertSame('rate_wait', $this->runtime->run());
        $this->assertSame('writer', $this->tick());
        $this->assertSame('manual_review', $this->tick());
        $this->assertSame('awaiting_evidence', $this->tick());
        Http::assertSentCount(3);
        $this->assertSame(array_values(config('seo_automation.groq.roles')), Http::recorded()->map(fn ($pair) => $pair[0]['model'])->all());
        $this->assertCount(1, $this->store->read()['drafts']);
        $this->assertStringNotContainsString(self::MOCK, file_get_contents($this->dir.'/runtime.json'));
        Sanctum::actingAs(new User(['role' => 'admin']));
        $this->getJson(self::API)->assertOk()->assertJsonPath('quota.tokens', 300)->assertDontSee(self::MOCK);
        $this->getJson(self::API.'/drafts/'.hash('sha256', self::TOPIC))->assertOk()->assertJsonPath('inspection.factual_accuracy_verified', false);
        $this->assertSame(0, DB::table('seo_articles')->count());
    }

    public function test_permissions_and_pause(): void
    {
        Http::fake();
        $this->getJson(self::API)->assertUnauthorized();
        foreach (['user', 'moderator'] as $role) {
            Sanctum::actingAs(new User(['role' => $role]));
            $this->postJson(self::API.'/pause')->assertForbidden();
            $this->getJson(self::API)->assertForbidden();
        }
        Sanctum::actingAs(new User(['role' => 'admin']));
        $this->postJson(self::API.'/pause')->assertOk()->assertJsonPath('paused', true);
        $this->artisan('seo:automation')->expectsOutput('disabled')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_expiry_and_untrusted_sources(): void
    {
        Http::fake();
        $this->seedTopic(self::TOPIC, 'https://noscam.vn.example.org/');
        $this->assertSame('awaiting_evidence', $this->runtime->run());
        $this->seedTopic('hạn chế tài khoản');
        $this->assertSame('awaiting_evidence', $this->runtime->run());
        $this->assertSame('manual_review', $this->runtime->status()['queue'][0]['action']);
        $this->seedTopic();
        config(['seo_automation.groq.free_plan_verified_until' => gmdate('c', time() - 60)]);
        $this->assertSame('blocked', $this->runtime->run());
        Http::assertNothingSent();
    }

    public function test_unsafe_credential_fails_closed(): void
    {
        Http::fake();
        chmod(config('seo_automation.credentials'), 0644);
        $this->assertSame('error_generation', $this->runtime->run());
        $this->assertTrue($this->store->paused());
        Http::assertNothingSent();
    }

    public function test_daily_cap_and_failed_request(): void
    {
        Http::fake(['api.groq.com/*' => Http::response(self::MOCK, 429, ['Retry-After' => '600'])]);
        $s = $this->store->read();
        $s['daily'] = ['day' => now('Asia/Ho_Chi_Minh')->toDateString(), 'new' => 3, 'update' => 0];
        $this->store->save($s);
        $this->assertSame('awaiting_evidence', $this->runtime->run());
        $s['daily']['new'] = 0;
        $this->store->save($s);
        $this->assertSame('error_generation', $this->runtime->run());
        $this->assertSame('disabled', $this->runtime->run());
        Http::assertSentCount(1);
        $this->assertStringNotContainsString(self::MOCK, json_encode($this->runtime->status()));
    }

    public function test_concurrent_run_is_blocked(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Busy');
        $this->store->exclusive(fn () => $this->runtime->run());
    }

    public function test_critical_storage_blocks_writes(): void
    {
        $store = new RuntimeStore(fn () => ['writes_allowed' => false]);
        $this->expectException(\RuntimeException::class);
        $store->save([]);
    }

    public function test_update_cap_and_five_latest_observed_versions(): void
    {
        $this->fakeStages();
        $slug = 'cach-xay-dung-lich-noi-dung';
        $this->seedTopic(self::TOPIC, 'https://noscam.vn/guide', $slug);
        DB::table('seo_articles')->insert(['slug' => $slug, 'title' => self::TOPIC, 'heading' => self::TOPIC, 'version' => 1, 'status' => 'published', 'sections' => '[]']);
        $s = $this->store->read();
        $s['daily'] = ['day' => now('Asia/Ho_Chi_Minh')->toDateString(), 'new' => 0, 'update' => 5];
        $this->store->save($s);
        $this->assertSame('awaiting_evidence', $this->runtime->run());
        $this->assertSame('review_update', $this->runtime->status()['queue'][0]['action']);
        $s['daily']['update'] = 0;
        $this->store->save($s);
        $this->assertSame('planner', $this->tick());
        $this->assertSame('writer', $this->tick());
        $this->assertSame('manual_review', $this->tick());
        $this->assertSame($slug, $this->runtime->status()['drafts'][0]['target']);
        config(['seo_automation.generation_enabled' => false]);
        foreach (range(2, 7) as $v) {
            DB::table('seo_articles')->update(['version' => $v]);
            $this->runtime->run();
        }
        $this->assertSame([7, 6, 5, 4, 3], array_keys($this->store->read()['versions'][$slug]));
        $this->assertSame('published', DB::table('seo_articles')->value('status'));
    }

    public function test_expired_records_are_pruned_even_when_cache_missing(): void
    {
        Http::fake();
        Cache::forget('monitoring:gsc-performance:28');
        $s = $this->store->read();
        $old = time() - 31 * 86400;
        $s['raw'] = [['time' => time() - 8 * 86400]];
        $s['history'] = [['time' => $old, 'event' => 'expired']];
        $s['researched'] = time() - 15 * 86400;
        $s['queue'] = [['topic' => 'old']];
        $s['drafts'] = [['created_at' => $old, 'status' => 'rejected'], ['created_at' => $old, 'status' => 'manual_review']];
        $this->store->save($s);
        $this->assertSame('error_gsc', $this->runtime->run());
        $s = $this->store->read();
        $this->assertEmpty($s['raw']);
        $this->assertEmpty($s['queue']);
        $this->assertCount(1, $s['history']);
        $this->assertCount(1, $s['drafts']);
        Http::assertNothingSent();
    }

    public function test_corrupt_state_never_generates(): void
    {
        Http::fake();
        file_put_contents($this->dir.'/runtime.json', '{}');
        $this->artisan('seo:automation')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_tpm_and_tool_overlap_prevent_calls(): void
    {
        Http::fake();
        config(['seo_automation.tpm' => 5]);
        $this->assertSame('prompt_limit', $this->runtime->run());
        config(['seo_automation.tpm' => 12000]);
        $this->seedTopic('tinh ty le tuong tac');
        $this->assertSame('awaiting_evidence', $this->runtime->run());
        Http::assertNothingSent();
    }

    public function test_research_candidates_merge_with_cache_without_duplicates(): void
    {
        Http::fake();
        config(['seo_automation.generation_enabled' => false, 'seo_automation.candidates' => [['title' => self::TOPIC], ['title' => 'bảo mật facebook']]]);
        $this->assertSame('research', $this->runtime->run());
        $this->assertCount(2, $this->runtime->status()['queue']);
        $this->assertSame('gsc', $this->runtime->status()['queue'][0]['origin']);
        Http::assertNothingSent();
    }

    public function test_disabled_command_leaves_state_untouched(): void
    {
        Http::fake();
        config(['seo_automation.enabled' => false]);
        $this->artisan('seo:automation')->expectsOutput('disabled')->assertSuccessful();
        $this->assertFileDoesNotExist($this->dir.'/runtime.json');
        Http::assertNothingSent();
    }

    public function test_automatic_internal_evidence_without_topic_file(): void
    {
        $this->fakeStages();
        $cache = Cache::get('monitoring:gsc-performance:28');
        $cache['result']['groups']['query']['data'][0]['keys'] = ['cách đo lường hiệu quả mạng xã hội'];
        Cache::put('monitoring:gsc-performance:28', $cache);
        $this->assertSame('planner', $this->runtime->run());
        $this->assertSame('writer', $this->tick());
        $this->assertSame('rejected', $this->tick());
        $d = array_values($this->store->read()['drafts'])[0];
        $this->assertCount(2, $d['evidence']);
        $this->assertContains('unsupported_claim_source', $d['inspection']['issues']);
    }

    public function test_unknown_request_is_not_replayed(): void
    {
        Http::fake();
        $s = $this->store->read();
        $s['work'] = ['inflight' => true, 'started' => time() - 20 * 86400, 'id' => hash('sha256', self::TOPIC), 'stage' => 'writer'];
        $this->store->save($s);
        $this->assertSame('error_generation', $this->runtime->run());
        $this->assertTrue($this->store->read()['work']['uncertain']);
        $this->assertSame('disabled', $this->runtime->run());
        Http::assertNothingSent();
    }
}
