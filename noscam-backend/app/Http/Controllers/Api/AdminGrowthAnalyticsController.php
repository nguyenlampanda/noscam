<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\GrowthAnalytics;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminGrowthAnalyticsController extends Controller
{
    public function index(
        Request $request,
        GrowthAnalytics $analytics
    ) {
        $data = $request->validate([
            'period' => [
                'sometimes',
                'string',
                Rule::in([
                    'today',
                    'yesterday',
                    '7',
                    '30',
                    '90',
                ]),
            ],
        ]);

        return response()->json([
            'data' => $analytics->summarize(
                $data['period'] ?? '7'
            ),
        ]);
    }
}
