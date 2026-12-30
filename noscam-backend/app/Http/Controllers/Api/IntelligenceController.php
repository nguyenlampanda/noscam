<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\IntelligenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntelligenceController extends Controller
{
    private function admin(Request $request): void
    {
        $role = $request->user()?->role;

        if ($role instanceof \BackedEnum) {
            $role = $role->value;
        }

        abort_unless($role === 'admin', 403);
    }

    public function publicIndex()
    {
        return response()->json(
            DB::table('intelligence_notices')
                ->where('status', 'approved')
                ->whereNotNull('published_at')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->select([
                    'id', 'title', 'summary', 'source_url',
                    'source_key', 'category', 'published_at',
                ])->paginate(8)->through(function ($item) {
                    $item->published_at = \Carbon\Carbon::parse(
                        $item->published_at,
                        config('app.timezone')
                    )->toIso8601String();

                    return $item;
                })
        );
    }

    public function index(Request $request, IntelligenceService $service)
    {
        $this->admin($request);

        $data = $request->validate([
            'status' => 'nullable|in:pending,approved,rejected',
        ]);

        return response()->json([
            'sources' => $service->sources(),
            'notices' => DB::table('intelligence_notices')
                ->where('status', $data['status'] ?? 'pending')
                ->orderByDesc('id')->paginate(20),
            'pending' => DB::table('intelligence_notices')
                ->where('status', 'pending')->count(),
        ]);
    }

    public function toggle(Request $request, string $key)
    {
        $this->admin($request);
        abort_unless(isset(IntelligenceService::SOURCES[$key]), 404);

        $data = $request->validate([
            'enabled' => 'required|boolean',
            'permission_confirmed' => 'required_if:enabled,true|boolean',
        ]);

        if ($data['enabled']) {
            abort_unless(
                $request->boolean('permission_confirmed'),
                422,
                'Cần xác nhận quyền sử dụng nguồn.'
            );
        }

        DB::table('intelligence_sources')->where('key', $key)->update([
            'enabled' => $data['enabled'],
            'updated_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function sync(Request $request, string $key, IntelligenceService $service)
    {
        $this->admin($request);
        abort_unless(isset(IntelligenceService::SOURCES[$key]), 404);

        return response()->json($service->sync($key));
    }

    public function history(Request $request, IntelligenceService $service)
    {
        $this->admin($request);

        return response()->json(['added' => $service->importHistory()]);
    }

    public function review(Request $request, int $id)
    {
        $this->admin($request);

        $data = $request->validate([
            'status' => 'required|in:approved,rejected',
            'title' => 'required_if:status,approved|nullable|string|max:180',
            'summary' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($request, $data, $id) {
            $row = DB::table('intelligence_notices')
                ->where('id', $id)->lockForUpdate()->first();

            abort_unless($row, 404);

            $update = [
                'status' => $data['status'],
                'reviewed_by' => $request->user()->id,
                'updated_at' => now(),
                'published_at' => $data['status'] === 'approved'
                    ? ($row->published_at ?? now()) : null,
            ];

            if ($data['status'] === 'approved') {
                $update['title'] = $data['title'];
                $update['summary'] = $data['summary'] ?? null;
            }

            DB::table('intelligence_notices')->where('id', $id)->update($update);
        });

        return response()->json(['ok' => true]);
    }
}
