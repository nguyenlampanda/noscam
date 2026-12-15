<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\InternalTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class WebsiteVisitController extends Controller
{
    public const PAGES = [
        '/',
        '/social-services',
        '/digital-services',
        '/search',
        '/report',
        '/alerts',
        '/community',
        '/mediators',
        '/guide',
        '/about',
        '/blog',
        '/exchange',
        '/login',
        '/register',
        '/article',
    ];

    public const SOURCES = [
        'direct',
        'google',
        'google_organic',
        'paid_search',
        'facebook',
        'tiktok',
        'instagram',
        'youtube',
        'bing',
        'other',
        'paid_social',
        'zalo',
    ];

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
            'session' => ['required', 'uuid'],
            'page' => [
                'required',
                'string',
                'max:120',
                function ($attribute, $value, $fail) {
                    if (in_array($value, self::PAGES, true)) {
                        return;
                    }

                    if (
                        !preg_match(
                            '~^/[a-z0-9-]{1,119}$~D',
                            $value
                        ) ||
                        !DB::table('seo_articles')
                            ->where('slug', substr($value, 1))
                            ->where('status', 'published')
                            ->whereNotNull('published_at')
                            ->where('published_at', '<=', now())
                            ->exists()
                    ) {
                        $fail('Invalid public page.');
                    }
                },
            ],
            'source' => ['required', Rule::in(self::SOURCES)],
            'event' => ['required', Rule::in(['view', 'heartbeat'])],
        ]);

        $session = hash_hmac(
            'sha256',
            $data['session'],
            config('app.key')
        );

        $page = $data['page'];

        $key = 'monitoring:visit:'.hash(
            'sha256',
            $session.'|'.$page.'|'.$data['event']
        );

        if (!Cache::add($key, true, 10)) {
            return response()->noContent();
        }

        $now = now();

        DB::table('website_page_visits')->insertOrIgnore([
            'session_hash' => $session,
            'page' => $page,
            'source' => $data['source'],
            'views' => 0,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ]);

        $query = DB::table('website_page_visits')
            ->where('session_hash', $session)
            ->where('page', $page);

        if ($data['event'] === 'view') {
            $query->increment('views', 1, [
                'last_seen_at' => $now,
            ]);
        } else {
            $query->update([
                'last_seen_at' => $now,
            ]);
        }

        return response()->noContent();
    }
}
