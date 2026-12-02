<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => 'sometimes|in:sms,news',
        ]);

        $services = CustomService::query()
            ->where('is_active', true)
            ->when(
                isset($data['platform']),
                fn ($query) => $query->where(
                    'platform',
                    $data['platform']
                )
            )
            ->orderBy('sort_order')
            ->orderBy('sell_price')
            ->orderBy('id')
            ->get([
                'id',
                'code',
                'platform',
                'name',
                'website_domain',
                'description',
                'sell_price',
                'min_quantity',
                'max_quantity',
                'sort_order',
            ]);

        return response()->json([
            'data' => $services,
        ]);
    }
}
