<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\IntelligenceV2Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntelligenceV2Controller extends Controller
{
    private function admin(Request $request): void
    {
        $role = $request->user()?->role;

        if ($role instanceof \BackedEnum) {
            $role = $role->value;
        }

        abort_unless($role === 'admin', 403);
    }

    public function status(Request $request, IntelligenceV2Service $service)
    {
        $this->admin($request);
        return response()->json($service->status());
    }

    public function queue(Request $request, IntelligenceV2Service $service)
    {
        $this->admin($request);

        $data = $request->validate([
            'action' => 'required|in:sync_all,backfill,summary',
            'start' => 'required_if:action,backfill|nullable|integer|min:1|max:182',
            'pages' => 'required_if:action,backfill|nullable|integer|min:1|max:20',
            'ids' => 'required_if:action,summary|nullable|array|min:1|max:10',
            'ids.*' => 'integer|min:1|distinct',
        ]);

        $added = 0;

        if ($data['action'] === 'sync_all') {
            foreach (DB::table('intelligence_sources')->where('enabled', true)->pluck('key') as $key) {
                $added += $service->enqueue('sync', $key);
            }
        } elseif ($data['action'] === 'backfill') {
            abort_unless(
                DB::table('intelligence_sources')
                    ->where('key', 'cantho')->where('enabled', true)->exists(),
                422,
                'Nguồn Cần Thơ chưa được bật.'
            );

            $end = $data['start'] + $data['pages'] - 1;

            abort_if($end > 182, 422, 'Khoảng trang vượt giới hạn.');

            for ($page = $data['start']; $page <= $end; $page++) {
                $added += $service->enqueue('sync', 'cantho', $page);
            }
        } else {
            abort_unless(filled(config('intelligence.ai_key')), 422, 'Chưa cấu hình AI API.');

            $recent = DB::table('intelligence_jobs')
                ->where('kind', 'summary')
                ->where('created_at', '>=', now()->subDay())->count();

            abort_if(
                $recent + count($data['ids']) > 30,
                422, 'Đã đạt giới hạn 30 tác vụ AI trong 24 giờ.'
            );

            $ids = DB::table('intelligence_notices')
                ->where('status', 'pending')
                ->whereNull('ai_summary')
                ->whereIn('id', $data['ids'])
                ->pluck('id');

            foreach ($ids as $id) {
                $added += $service->enqueue('summary', (string) $id);
            }
        }

        return response()->json(['queued' => $added]);
    }

    public function approve(Request $request)
    {
        $this->admin($request);

        $data = $request->validate([
            'ids' => 'required|array|min:1|max:10',
            'ids.*' => 'integer|min:1|distinct',
            'confirmed' => 'accepted',
        ]);

        $count = DB::transaction(function () use ($request, $data) {
            $rows = DB::table('intelligence_notices')
                ->whereIn('id', $data['ids'])
                ->lockForUpdate()->get();

            abort_unless($rows->count() === count($data['ids']), 422);

            foreach ($rows as $row) {
                abort_unless(
                    $row->status === 'pending'
                    && mb_strlen($row->title ?: $row->source_title) <= 180,
                    422,
                    'Có bản nháp chưa sẵn sàng.'
                );
            }

            foreach ($rows as $row) {
                DB::table('intelligence_notices')->where('id', $row->id)->update([
                    'title' => $row->title ?: mb_substr($row->source_title, 0, 180),
                    'summary' => $row->summary ?: ($row->ai_summary ?: null),
                    'status' => 'approved',
                    'published_at' => now(),
                    'reviewed_by' => $request->user()->id,
                    'updated_at' => now(),
                ]);
            }

            return $rows->count();
        });

        return response()->json(['approved' => $count]);
    }
}
