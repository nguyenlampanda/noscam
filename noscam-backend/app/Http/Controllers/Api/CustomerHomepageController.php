<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerHomepageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user && $user->role === 'user', 403);

        $userId = (int) $user->id;

        // Read only: do not create a wallet during homepage access.
        $balance = DB::table('wallets')
            ->where('user_id', $userId)
            ->value('balance');

        $orders = DB::table('social_orders as o')
            ->where('o.user_id', $userId);

        $activeOrders = (clone $orders)
            ->whereIn('o.status', [
                'pending',
                'processing',
                'in_progress',
            ])
            ->count();

        $recentOrders = (clone $orders)
            ->leftJoin(
                'social_services as s',
                's.id',
                '=',
                'o.social_service_id'
            )
            ->orderByDesc('o.id')
            ->limit(5)
            ->get([
                'o.id',
                'o.code',
                'o.status',
                'o.quantity',
                'o.sell_amount',
                'o.created_at',
                's.name as service_name',
                's.platform',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'code' => $row->code,
                'status' => $row->status,
                'quantity' => (int) $row->quantity,
                'amount' => (float) $row->sell_amount,
                'created_at' => $row->created_at,
                'service_name' => $row->service_name,
                'platform' => $row->platform,
            ]);

        $frequentServices = (clone $orders)
            ->join(
                'social_services as s',
                's.id',
                '=',
                'o.social_service_id'
            )
            ->where('s.is_active', true)
            ->whereIn('o.status', [
                'completed',
                'partial',
                'processing',
                'in_progress',
            ])
            ->selectRaw("
                s.id,
                s.name,
                s.platform,
                s.category,
                COUNT(*) AS order_count,
                MAX(o.id) AS latest_order_id
            ")
            ->groupBy(
                's.id',
                's.name',
                's.platform',
                's.category'
            )
            ->orderByDesc('order_count')
            ->orderByDesc('latest_order_id')
            ->limit(6)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'platform' => $row->platform,
                'category' => $row->category,
                'order_count' => (int) $row->order_count,
                'latest_order_id' => (int) $row->latest_order_id,
            ]);

        $digitalActive = DB::table('digital_orders')
            ->where('user_id', $userId)
            ->whereIn('status', [
                'pending',
                'processing',
            ])
            ->count();

        $customActive = DB::table('custom_service_orders')
            ->where('user_id', $userId)
            ->whereIn('status', [
                'pending',
                'in_progress',
            ])
            ->count();

        return response()->json([
            'data' => [
                'wallet_balance' => (float) ($balance ?? 0),
                'currency' => 'VND',
                'active_orders' => [
                    'social' => $activeOrders,
                    'digital' => $digitalActive,
                    'custom' => $customActive,
                ],
                'recent_social_orders' => $recentOrders,
                'frequent_services' => $frequentServices,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
