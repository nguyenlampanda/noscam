<?php

namespace App\Services\SeoAutomation;

use App\Http\Controllers\Api\AdminSeoArticleController;
use App\Http\Controllers\Api\PublicFreeToolsController;
use App\Http\Controllers\Api\PublicTopicHubController;
use App\Models\SeoArticle;
use App\Services\SeoAutomation\Content\ContentPipeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManualPublication
{
    private const TABLE = 'seo_automation_revisions';

    public function __construct(private RuntimeStore $store, private ContentPipeline $pipeline) {}

    public static function digest(array $draft): string
    {
        return hash('sha256', json_encode([$draft['id'], $draft['target'], $draft['version'], $draft['body'], $draft['evidence'] ?? [], $draft['review'], $draft['inspection'], $draft['created_at']], JSON_THROW_ON_ERROR));
    }

    // If a process stopped after DB commit, the revision ledger wins over the file projection.
    public static function reconcile(array &$state): void
    {
        if (config('seo_automation.manual_publish') !== true || empty($state['drafts'])) {
            return;
        }
        foreach (DB::table(self::TABLE)->whereIn('draft', array_keys($state['drafts']))->get(['draft', 'version', 'rolled_back_at']) as $revision) {
            $state['drafts'][$revision->draft]['status'] = $revision->rolled_back_at ? 'rolled_back' : 'published';
            $state['drafts'][$revision->draft]['published_version'] = $revision->version;
        }
    }

    public function apply(string $id, string $action, int $actor, string $digest): array
    {
        abort_unless(config('seo_automation.manual_publish') === true && config('seo.publication_enabled') === true, 403);

        return $this->store->exclusive(function () use ($id, $action, $actor, $digest) {
            $s = $this->store->read();
            self::reconcile($s);
            abort_unless(isset($s['drafts'][$id]), 404);
            $d = &$s['drafts'][$id];
            abort_unless($d['id'] === $id && $actor > 0, 409);
            abort_unless(hash_equals(self::digest($d), $digest), 409);
            if ($action === 'rollback') {
                abort_unless($d['status'] === 'published', 409);
                DB::transaction(fn () => $this->restore($id, $actor));
                $d['status'] = 'rolled_back';
            } elseif ($action === 'reject') {
                abort_unless(in_array($d['status'], ['manual_review', 'approved'], true), 409);
                $d['status'] = 'rejected';
                $d['rejected_at'] = time();
            } else {
                abort_if($this->store->paused() || empty($d['evidence']) || $d['created_at'] < time() - 14 * 86400 || $d['created_at'] > time(), 409);
                if ($action === 'approve') {
                    abort_unless($d['status'] === 'manual_review', 409);
                    $d['approval'] = ['digest' => $digest, 'by' => $actor, 'at' => time()];
                    $d['status'] = 'approved';
                } else {
                    abort_unless($action === 'publish' && $d['status'] === 'approved' && ($d['approval']['digest'] ?? null) === $digest, 409);
                    $d['published_version'] = DB::transaction(fn () => $this->publish($d, $actor));
                    $d['status'] = 'published';
                }
            }
            $s['history'][] = ['event' => $action, 'time' => time(), 'id' => $id, 'admin' => $actor];
            $this->store->save($s);

            return $d;
        });
    }

    private function publish(array $d, int $actor): int
    {
        abort_if(DB::table(self::TABLE)->where('draft', $d['id'])->exists(), 409);
        $target = $d['target'];
        $day = now('Asia/Ho_Chi_Minh')->toDateString();
        $kind = $target ? 'update' : 'new';
        abort_if(DB::table(self::TABLE)->where(compact('day', 'kind'))->count() >= ($target ? 5 : 3), 429);
        $article = $target ? SeoArticle::where('slug', $target)->lockForUpdate()->first() : new SeoArticle;
        abort_if($target && (! $article || $article->version !== $d['version'] || $article->status !== 'published'), 409);
        $before = $target ? $article->getRawOriginal() : null;
        $body = $d['body'];
        $slug = $target ?: Str::slug($body['title']);
        abort_if(in_array('/'.$slug, array_merge(PublicFreeToolsController::paths(), PublicTopicHubController::paths()), true), 409);
        $others = SeoArticle::query()->when($target, fn ($q) => $q->where('slug', '!=', $target))->get(['slug', 'heading', 'title'])->toArray();
        $inspection = $this->pipeline->inspect($body, $others, ['ready_for_generation' => true, 'risk' => 'low_risk_verified', 'sources' => $d['evidence']]);
        // Only a human can resolve risk and semantic flags. Structural errors block publication.
        abort_if(array_diff($inspection['issues'], ['risk_review_required', 'content_overlap_review']), 422);
        $data = ['slug' => $slug, 'category' => $article->category ?? 'blog', 'keywords' => $article->keywords,
            'heading' => $body['heading'], 'title' => $body['title'], 'description' => $body['description'],
            'sections' => $body['sections'], 'faq' => $body['faq'] ?? []];
        validator($data, app(AdminSeoArticleController::class)->rules($target ? $article : null))->validate();
        $article->fill($data);
        $article->status = 'published';
        $article->published_at ??= now();
        $article->first_published_at ??= now();
        $article->version = ($article->version ?? 0) + 1;
        abort_unless($this->store->resources()['writes_allowed'] && ! $this->store->paused(), 409);
        $article->saveOrFail();
        $article->refresh();
        DB::table(self::TABLE)->insert(['draft' => $d['id'], 'article_id' => $article->id, 'approved_by' => $d['approval']['by'], 'published_by' => $actor,
            'day' => $day, 'kind' => $kind, 'version' => $article->version, 'snapshot' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'published' => json_encode($article->getRawOriginal(), JSON_THROW_ON_ERROR), 'created_at' => now()]);

        return $article->version;
    }

    private function restore(string $id, int $actor): void
    {
        $r = DB::table(self::TABLE)->where('draft', $id)->lockForUpdate()->first();
        abort_if(! $r || $r->rolled_back_at, 409);
        $a = SeoArticle::lockForUpdate()->find($r->article_id);
        abort_if(! $a || $a->version !== $r->version || $a->getRawOriginal() !== json_decode($r->published, true, 32, JSON_THROW_ON_ERROR), 409);
        if ($r->snapshot) {
            $old = json_decode($r->snapshot, true, 32, JSON_THROW_ON_ERROR);
            abort_if($old['slug'] !== $a->slug, 409);
            $a->setRawAttributes($old);
        } else {
            $a->status = 'draft';
            $a->published_at = null;
        }
        $a->version = $r->version + 1;
        abort_unless($this->store->resources()['writes_allowed'], 409);
        $a->saveOrFail();
        DB::table(self::TABLE)->where('id',$r->id)->update(['rolled_back_by' => $actor, 'rolled_back_at' => now()]);
    }
}
