<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\WebsiteHealth;
use Illuminate\Http\Request;

class AdminWebsiteHealthController extends Controller
{
    public function index(
        Request $request,
        WebsiteHealth $health
    ) {
        abort_unless($request->user()?->isAdmin(), 403);

        return response()->json([
            'data' => $health->collect(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
