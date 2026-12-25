<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Social\SmartMappingDashboardService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SmartMappingDashboardController extends Controller
{
    public function __invoke(
        Request $request,
        SmartMappingDashboardService $dashboard
    ): JsonResponse {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ]);

        return response()->json(
            $dashboard->page((int) ($validated['page'] ?? 1))
        );
    }
}
