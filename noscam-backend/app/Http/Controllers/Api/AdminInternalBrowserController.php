<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\InternalBrowser;
use Illuminate\Http\Request;

class AdminInternalBrowserController extends Controller
{
    public function index(
        Request $request,
        InternalBrowser $browser
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        return response()->json([
            'data' => [
                'excluded' => $browser->matches($request),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(
        Request $request,
        InternalBrowser $browser
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        return response()->json([
            'message' => 'Đã đánh dấu trình duyệt nội bộ.',
        ])->header('Cache-Control', 'private, no-store')
          ->cookie(cookie(
              InternalBrowser::COOKIE,
              $browser->issue(),
              525600,
              '/',
              null,
              app()->environment('production') || $request->isSecure(),
              true,
              false,
              'lax'
          ));
    }

    public function destroy(Request $request)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return response()->json([
            'message' => 'Đã bỏ đánh dấu trình duyệt nội bộ.',
        ])->header('Cache-Control', 'private, no-store')
          ->cookie(cookie(
              InternalBrowser::COOKIE,
              '',
              -2628000,
              '/',
              null,
              app()->environment('production') || $request->isSecure(),
              true,
              false,
              'lax'
          ));
    }
}
