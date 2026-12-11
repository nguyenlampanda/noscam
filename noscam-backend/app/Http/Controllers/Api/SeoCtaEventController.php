<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\InternalTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SeoCtaEventController extends Controller
{
    public function store(
        Request $request,
        InternalTraffic $internal
    ) {
        $user = auth('sanctum')->user();

        $request->setUserResolver(fn () => $user);

        if ($internal->isInternal($request)) {
            return response()->noContent();
        }

        $data = $request->validate([
            'event_id' => ['required', 'uuid'],
            'session' => ['required', 'uuid'],
            'page' => [
                'required',
                'string',
                'max:120',
                'regex:~^/[a-z0-9-]{1,119}$~D',
            ],
            'source' => [
                'required',
                Rule::in(WebsiteVisitController::SOURCES),
            ],
            'cta' => [
                'required',
                Rule::in(['service', 'zalo', 'phone']),
            ],
            'position' => [
                'required',
                Rule::in(['top', 'pricing', 'bottom']),
            ],
        ]);

        $article = DB::table('seo_articles')
            ->where('slug', substr($data['page'], 1))
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->first(['category']);

        if (!$article) {
            abort(422, 'Invalid published SEO article.');
        }

        if (
            $data['position'] === 'pricing' &&
            $data['cta'] !== 'service'
        ) {
            abort(422, 'Invalid CTA position.');
        }

        if (
            $article->category === 'guide' &&
            $data['cta'] === 'service'
        ) {
            abort(422, 'Invalid guide CTA.');
        }

        $session = hash_hmac(
            'sha256',
            $data['session'],
            config('app.key')
        );

        $event = hash_hmac(
            'sha256',
            $session.'|'.$data['event_id'],
            config('app.key')
        );

        $knownSource = DB::table('website_page_visits')
            ->where('session_hash', $session)
            ->orderBy('first_seen_at')
            ->orderBy('id')
            ->value('source');

        DB::table('seo_cta_events')->insertOrIgnore([
            'event_hash' => $event,
            'session_hash' => $session,
            'page' => $data['page'],
            'source' => $knownSource ?? $data['source'],
            'cta' => $data['cta'],
            'position' => $data['position'],
            'created_at' => now(),
        ]);

        return response()->noContent();
    }
}
