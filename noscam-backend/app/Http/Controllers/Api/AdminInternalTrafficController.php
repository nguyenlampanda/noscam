<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\InternalTraffic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminInternalTrafficController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function index(
        Request $request,
        InternalTraffic $traffic
    ) {
        $this->authorizeAdmin($request);

        $ip = $traffic->normalize($request->ip());

        return response()->json([
            'data' => [
                'current_ip' => $ip,
                'current_ip_excluded' => $ip
                    ? in_array(
                        $ip,
                        $traffic->excludedIps(),
                        true
                    )
                    : false,
                'excluded_ips' => DB::table(
                    'monitoring_excluded_ips'
                )->orderByDesc('id')->get(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(
        Request $request,
        InternalTraffic $traffic
    ) {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'ip' => 'required|ip',
            'label' => 'required|string|max:120',
        ]);

        $ip = $traffic->normalize($data['ip']);

        abort_unless($ip, 422);

        DB::table('monitoring_excluded_ips')->upsert([
            [
                'ip' => $ip,
                'label' => $data['label'],
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ], ['ip'], ['label', 'updated_at']);

        return response()->json([
            'message' => 'Đã lưu IP nội bộ.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function excludeCurrent(
        Request $request,
        InternalTraffic $traffic
    ) {
        $this->authorizeAdmin($request);

        $ip = $traffic->normalize($request->ip());

        abort_unless($ip, 422);

        abort_unless(
            filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE |
                FILTER_FLAG_NO_RES_RANGE
            ),
            422,
            'IP hiện tại không phải IP công cộng.'
        );

        DB::table('monitoring_excluded_ips')->upsert([
            [
                'ip' => $ip,
                'label' => 'IP quản trị hiện tại',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ], ['ip'], ['label', 'updated_at']);

        return response()->json([
            'message' => 'Đã loại trừ IP hiện tại.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, int $id)
    {
        $this->authorizeAdmin($request);

        $deleted = DB::table('monitoring_excluded_ips')
            ->where('id', $id)
            ->delete();

        abort_unless($deleted, 404);

        return response()->json([
            'message' => 'Đã xóa IP khỏi danh sách loại trừ.',
        ])->header('Cache-Control', 'private, no-store');
    }
}
