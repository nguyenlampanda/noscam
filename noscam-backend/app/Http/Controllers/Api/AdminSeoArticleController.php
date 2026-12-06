<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SeoArticle;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminSeoArticleController extends Controller
{
    private function admin(Request $request): void
    {
        abort_unless(
            $request->user()?->isAdmin(),
            403,
            'Chỉ Admin mới có quyền quản lý SEO.'
        );
    }

    private function rules(?SeoArticle $article = null): array
    {
        $unique = Rule::unique('seo_articles', 'slug');

        if ($article) {
            $unique->ignore($article->id);
        }

        return [
            'slug' => [
                'required',
                'string',
                'max:160',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn([
                    'admin', 'api', 'app', 'assets', 'storage',
                    'home', 'exchange', 'login', 'register',
                    'wallet', 'profile', 'my-orders',
                    'my-digital-orders', 'social-services',
                    'digital-services', 'search', 'report',
                    'alerts', 'community', 'mediators',
                    'guide', 'about', 'blog', 'up',
                    'sanctum', 'broadcasting', 'digital',
                ]),
                $unique,
            ],
            'heading' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:500'],
            'category' => [
                'required',
                Rule::in(['social', 'guide', 'digital', 'blog']),
            ],
            'keywords' => ['nullable', 'string', 'max:2000'],
            'sections' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'sections.*' => ['required', 'array', 'list', 'size:2'],
            'sections.*.0' => ['required', 'string', 'max:255'],
            'sections.*.1' => ['required', 'string', 'max:30000'],
            'faq' => ['present', 'array', 'list', 'max:100'],
            'faq.*' => ['required', 'array', 'list', 'size:2'],
            'faq.*.0' => ['required', 'string', 'max:500'],
            'faq.*.1' => ['required', 'string', 'max:10000'],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $this->admin($request);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'published'])],
            'q' => ['nullable', 'string', 'max:160'],
        ]);

        $query = SeoArticle::query();

        if (!empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (!empty($data['q'])) {
            $term = $data['q'];

            $query->where(function ($q) use ($term) {
                $q->where('heading', 'like', '%'.$term.'%')
                    ->orWhere('slug', 'like', '%'.$term.'%');
            });
        }

        return response()->json(
            $query->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->paginate(30)
        );
    }

    public function show(
        Request $request,
        SeoArticle $article
    ): JsonResponse {
        $this->admin($request);

        return response()->json(['data' => $article]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->admin($request);

        $data = $request->validate($this->rules());

        $article = SeoArticle::create([
            ...$data,
            'status' => 'draft',
            'version' => 1,
        ]);

        return response()->json(['data' => $article], 201);
    }

    public function update(
        Request $request,
        SeoArticle $article
    ): JsonResponse {
        $this->admin($request);

        $data = $request->validate([
            ...$this->rules($article),
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $version = (int) $data['version'];
        unset($data['version']);

        $updated = DB::transaction(function () use (
            $article, $data, $version
        ) {
            $current = SeoArticle::query()
                ->lockForUpdate()
                ->findOrFail($article->id);

            abort_unless(
                $current->version === $version,
                409,
                'Bài viết đã thay đổi. Vui lòng tải lại.'
            );

            abort_if(
                $current->first_published_at !== null
                    && $current->slug !== $data['slug'],
                409,
                'Không được thay đổi URL của bài viết đã từng xuất bản.'
            );

            $current->fill($data);
            $current->version++;
            $current->save();

            return $current->fresh();
        });

        return response()->json(['data' => $updated]);
    }

    public function destroy(
        Request $request,
        SeoArticle $article
    ): JsonResponse {
        $this->admin($request);

        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($article, $data) {
            $current = SeoArticle::query()
                ->lockForUpdate()
                ->findOrFail($article->id);

            abort_unless(
                $current->status === 'draft',
                409,
                'Chỉ được xóa bài viết ở trạng thái nháp.'
            );

            abort_unless(
                $current->version === (int) $data['version'],
                409,
                'Bài viết đã thay đổi. Vui lòng tải lại.'
            );

            abort_if(
                $current->first_published_at !== null,
                409,
                'Không được xóa bài viết đã từng xuất bản.'
            );

            $current->delete();
        });

        return response()->json([
            'message' => 'Đã xóa bản nháp.',
        ]);
    }

    public function publish(
        Request $request,
        SeoArticle $article
    ): JsonResponse {
        $this->admin($request);

        abort_unless(
            config('seo.publication_enabled', false),
            503,
            'Hệ thống xuất bản SEO chưa được kích hoạt.'
        );

        return $this->changePublication(
            $request, $article, true
        );
    }

    public function unpublish(
        Request $request,
        SeoArticle $article
    ): JsonResponse {
        $this->admin($request);

        return $this->changePublication(
            $request, $article, false
        );
    }

    private function changePublication(
        Request $request,
        SeoArticle $article,
        bool $publish
    ): JsonResponse {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $updated = DB::transaction(function () use (
            $article, $data, $publish
        ) {
            $current = SeoArticle::query()
                ->lockForUpdate()
                ->findOrFail($article->id);

            abort_unless(
                $current->version === (int) $data['version'],
                409,
                'Bài viết đã thay đổi. Vui lòng tải lại.'
            );

            $target = $publish ? 'published' : 'draft';

            if ($current->status === $target) {
                return $current;
            }

            if ($publish) {
                validator(
                    $current->only([
                        'slug', 'heading', 'title',
                        'description', 'category',
                        'keywords', 'sections', 'faq',
                    ]),
                    $this->rules($current)
                )->validate();
            }

            if ($publish && $current->first_published_at === null) {
                $current->first_published_at = now();
            }

            $current->status = $target;
            $current->published_at = $publish ? now() : null;
            $current->version++;
            $current->save();

            return $current->fresh();
        });

        return response()->json(['data' => $updated]);
    }

}
