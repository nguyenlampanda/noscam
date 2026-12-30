<?php

namespace App\Services\CustomerCare;

use Illuminate\Support\Facades\DB;

class GrowthReminderService
{
    public function run(bool $dryRun = true, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $cutoff = now()->subDays(30);

        $ids = DB::table('growth_care_preferences as p')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->whereIn('u.role', ['customer', 'user'])
            ->where('p.enabled', true)
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('p.last_sent_at')
                    ->orWhere('p.last_sent_at', '<=', $cutoff);
            })
            ->whereExists(function ($q) use ($cutoff) {
                $q->selectRaw('1')->from('customer_care_events as e')
                    ->whereColumn('e.user_id', 'p.user_id')
                    ->where('e.event_type', 'social_order_completed')
                    ->where('e.occurred_at', '<', $cutoff);
            })
            ->whereNotExists(function ($q) use ($cutoff) {
                $q->selectRaw('1')->from('customer_care_events as e')
                    ->whereColumn('e.user_id', 'p.user_id')
                    ->where('e.occurred_at', '>=', $cutoff);
            })
            ->orderBy('p.user_id')
            ->limit($limit)
            ->pluck('p.user_id');

        $result = [
            'eligible_batch' => $ids->count(),
            'sent' => 0,
            'dry_run' => $dryRun,
        ];

        if ($dryRun) {
            return $result;
        }

        foreach ($ids as $id) {
            $result['sent'] += DB::transaction(function () use ($id, $cutoff) {
                $p = DB::table('growth_care_preferences')
                    ->where('user_id', $id)
                    ->lockForUpdate()->first();

                if (!$p || !$p->enabled ||
                    ($p->last_sent_at &&
                     \Carbon\Carbon::parse($p->last_sent_at)->gt($cutoff))) {
                    return 0;
                }

                if (!DB::table('users')->where('id', $id)
                    ->whereIn('role', ['customer', 'user'])->exists()) {
                    return 0;
                }

                $recent = DB::table('customer_care_events')
                    ->where('user_id', $id)
                    ->where('occurred_at', '>=', $cutoff)
                    ->exists();

                if ($recent) {
                    return 0;
                }

                $event = app(CustomerCareEventService::class)->record(
                    (int) $id,
                    'growth-return:'.now()->format('Y-m'),
                    'growth_return_reminder',
                    'NoScam luôn sẵn sàng hỗ trợ bạn',
                    'Nếu bạn cần sử dụng dịch vụ hoặc tra cứu cảnh báo mới, hãy ghé lại NoScam.vn. Bạn có thể tắt lời nhắc này trong phần tài khoản.',
                    'customer_account',
                    (int) $id
                );

                DB::table('growth_care_preferences')
                    ->where('user_id', $id)
                    ->update(['last_sent_at' => now(), 'updated_at' => now()]);

                return $event->wasRecentlyCreated ? 1 : 0;
            });
        }

        return $result;
    }
}
