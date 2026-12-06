<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entity;
use App\Models\Report;
use App\Models\SocialOrder;
use App\Models\SocialProvider;
use App\Services\Social\SocialOrderErrorClassifier;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now()->toDateString();
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.']);
        }
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 3660) {
            throw ValidationException::withMessages(['to' => 'Khoảng thống kê tối đa 10 năm.']);
        }
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();

        // Hide NganHangSub only from this dashboard. Never delete provider or orders.
        $excludedProviderIds = SocialProvider::query()->get(['id', 'name', 'slug'])
            ->filter(function ($provider) {
                $slug = mb_strtolower((string) $provider->slug);
                $name = preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $provider->name));
                return str_contains($slug, 'nganhangsub') || str_contains($name, 'nganhangsub');
            })->pluck('id')->all();

        // Revenue is net of refunds; completed/partial only. Other orders are pending reconciliation.
        $settled = SocialOrder::query()->whereBetween('created_at', [$start, $end])
            ->whereNotIn('social_provider_id', $excludedProviderIds)
            ->whereIn('status', ['completed', 'partial']);
        $summary = (clone $settled)->selectRaw('COUNT(*) as order_count, COALESCE(SUM(GREATEST(sell_amount - refunded_amount, 0)), 0) as revenue, COALESCE(SUM(cost_amount), 0) as cost')->first();
        $revenue = (float) $summary->revenue;
        $cost = (float) $summary->cost;
        $providers = SocialProvider::query()->whereNotIn('id', $excludedProviderIds)->orderBy('name')->get(['id', 'name', 'slug']);
        $byProvider = (clone $settled)->select('social_provider_id')
            ->selectRaw('COUNT(*) as order_count, COALESCE(SUM(GREATEST(sell_amount - refunded_amount, 0)), 0) as revenue, COALESCE(SUM(cost_amount), 0) as cost')
            ->groupBy('social_provider_id')->get()->keyBy('social_provider_id');
        $providerRows = $providers->map(function ($provider) use ($byProvider) {
            $row = $byProvider->get($provider->id);
            return [
                'id' => $provider->id,
                'name' => $provider->name,
                'slug' => $provider->slug,
                'orders' => (int) ($row->order_count ?? 0),
                'revenue' => (float) ($row->revenue ?? 0),
                'cost' => (float) ($row->cost ?? 0),
            ];
        })->values();
        $unassigned = $byProvider->get('') ?? $byProvider->get(null);
        if ($unassigned && (int) $unassigned->order_count > 0) {
            $providerRows->push(['id' => null, 'name' => 'Chưa xác định API', 'slug' => null, 'orders' => (int) $unassigned->order_count, 'revenue' => (float) $unassigned->revenue, 'cost' => (float) $unassigned->cost]);
        }
        $pendingCount = SocialOrder::query()->whereBetween('created_at', [$start, $end])
            ->whereNotIn('social_provider_id', $excludedProviderIds)
            ->whereNotIn('status', ['completed', 'partial', 'cancelled', 'failed'])->count();
        $chart = (clone $settled)->selectRaw('DATE(created_at) as day, COALESCE(SUM(GREATEST(sell_amount - refunded_amount, 0)), 0) as revenue, COALESCE(SUM(cost_amount), 0) as cost')
            ->groupBy(DB::raw('DATE(created_at)'))->orderBy('day')->get()
            ->map(fn ($row) => ['day' => $row->day, 'revenue' => (float) $row->revenue, 'cost' => (float) $row->cost]);


        // NOSCAM_REAL_OPERATIONS_V1
        // Read-only operational counters. Financial calculations stay unchanged.
        $safeCount = function (string $table, ?string $column = null, ?array $statuses = null): ?int {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                return null;
            }

            $query = DB::table($table);

            if ($column !== null) {
                if (!\Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
                    return null;
                }

                $query->whereIn($column, $statuses ?? []);
            }

            return $query->count();
        };

        $operations = [
            'reports_pending' => $safeCount('reports', 'status', ['pending']),
            'social_pending' => $safeCount(
                'social_orders',
                'status',
                ['pending', 'processing', 'in_progress']
            ),
            'social_failed' => $safeCount(
                'social_orders',
                'status',
                ['failed']
            ),
            'topups_pending' => $safeCount(
                'wallet_topups',
                'status',
                ['pending']
            ),
            'exchange_disputes_open' => $safeCount(
                'exchange_task_disputes',
                'status',
                ['pending', 'open']
            ),
            'community_posts_pending' => $safeCount(
                'community_posts',
                'status',
                ['pending']
            ),
            'community_comments_pending' => $safeCount(
                'community_comments',
                'status',
                ['pending']
            ),
            'digital_orders_pending' => $safeCount(
                'digital_orders',
                'status',
                ['pending', 'processing']
            ),
            'users_total' => $safeCount('users'),
            'exchange_campaigns_paused' => $safeCount(
                'exchange_campaigns',
                'status',
                ['paused']
            ),
            'exchange_campaigns_total' => $safeCount('exchange_campaigns'),
            'digital_orders_total' => $safeCount('digital_orders'),
            'mediators_total' => $safeCount('mediators'),
            'chat_conversations_total' => $safeCount('chat_conversations'),
            'community_posts_total' => $safeCount('community_posts'),
        ];

        // NOSCAM_PROVIDER_WALLET_OVERVIEW_V1
        // Read-only wallet monitoring & reconciliation, independent of date filters.
        $activeProviders = SocialProvider::query()
            ->where('status', 'active')
            ->whereNotIn('id', $excludedProviderIds)
            ->orderBy('id')
            ->get([
                'id',
                'name',
                'driver',
                'wallet_group',
                'wallet_balance_vnd',
                'wallet_checked_at',
                'wallet_error',
            ]);

        $activeProviderIds = $activeProviders->pluck('id')->all();

        $unsentByProvider = [];
        $unknownPriceByProvider = [];
        $unsentCountByProvider = [];
        $waitingBalanceCountByProvider = [];
        $confirmedByProvider = [];
        $unconfirmedByProvider = [];

        if (!empty($activeProviderIds)) {
            $candidateOrders = SocialOrder::query()
                ->with(['provider', 'providerService'])
                ->whereIn('social_provider_id', $activeProviderIds)
                ->whereNotIn('status', ['cancelled', 'refunded', 'failed'])
                ->get([
                    'id',
                    'social_provider_id',
                    'social_provider_service_id',
                    'social_service_id',
                    'provider_order_id',
                    'submitted_at',
                    'status',
                    'quantity',
                    'remains',
                    'cost_amount',
                    'attempts',
                    'provider_error',
                    'refunded_amount',
                    'admin_no_refund',
                ]);

            foreach ($candidateOrders as $order) {
                $pid = (int) $order->social_provider_id;
                $hasOrderId = trim((string) ($order->provider_order_id ?? '')) !== '';
                // NOSCAM_PROVIDER_FUNDING_V2
                $isPendingUnpaid =
                    !$hasOrderId
                    && !$order->submitted_at
                    && $order->status === 'pending'
                    && (float) $order->refunded_amount <= 0
                    && !$order->admin_no_refund;

                $waitingBalance =
                    $isPendingUnpaid
                    && (
                        (
                            (int) $order->attempts >= 1
                            && str_starts_with(
                                (string) $order->provider_error,
                                '[confirmed_insufficient_balance]'
                            )
                        )
                        || (
                            (int) $order->attempts === 0
                            && str_starts_with(
                                (string) $order->provider_error,
                                '[awaiting_provider_balance]'
                            )
                        )
                    );

                $isUnsent = $isPendingUnpaid
                    && (
                        (int) $order->attempts === 0
                        || $waitingBalance
                    );

                if ($isUnsent) {
                    if (config('social_funding.preflight_enabled')) {
                        $source = $order->providerService;
                        $provider = $order->provider;

                        $priceKnown = $source
                            && $provider
                            && (int) $source->social_provider_id === $pid
                            && (int) $source->social_service_id
                                === (int) $order->social_service_id
                            && $source->price_checked_at
                            && $source->price_checked_at->gte(
                                now()->subMinutes(
                                    (int) config(
                                        'social_funding.price_max_age_minutes',
                                        10
                                    )
                                )
                            )
                            && $source->price_checked_at->lte(now());

                        if ($priceKnown) {
                            $expectedCost = round(
                                $source->costPriceVnd()
                                * ($provider->driver === 'vietnamfb' ? 1000 : 1)
                                * (int) $order->quantity / 1000,
                                4
                            );

                            $priceKnown = is_finite($expectedCost)
                                && $expectedCost > 0
                                && abs(
                                    $expectedCost
                                    - (float) $order->cost_amount
                                ) < 0.0001;
                        }

                        if (!$priceKnown) {
                            $unknownPriceByProvider[$pid] =
                                ($unknownPriceByProvider[$pid] ?? 0) + 1;
                        }
                    }

                    $unsentByProvider[$pid] =
                        ($unsentByProvider[$pid] ?? 0.0)
                        + max(0.0, (float) $order->cost_amount);

                    $unsentCountByProvider[$pid] =
                        ($unsentCountByProvider[$pid] ?? 0) + 1;

                    if ($waitingBalance) {
                        $waitingBalanceCountByProvider[$pid] =
                            ($waitingBalanceCountByProvider[$pid] ?? 0) + 1;
                    }

                    continue;
                }

                $confirmedByProvider[$pid] = ($confirmedByProvider[$pid] ?? 0.0)
                    + SocialOrderErrorClassifier::confirmedPayableVnd($order);
                $unconfirmedByProvider[$pid] = ($unconfirmedByProvider[$pid] ?? 0.0)
                    + SocialOrderErrorClassifier::unconfirmedPayableVnd($order);
            }
        }

        $providerWallets = $activeProviders
            ->groupBy(fn ($provider) =>
                in_array($provider->driver, ['vietnamfb', 'vietnamfb_v2'], true)
                    ? 'vietnamfb'
                    : 'provider-'.$provider->id
            )
            ->map(function ($members, $group) use (
                $unsentByProvider,
                $unknownPriceByProvider,
                $unsentCountByProvider,
                $waitingBalanceCountByProvider,
                $confirmedByProvider,
                $unconfirmedByProvider
            ) {
                $source = $members->firstWhere('driver', 'vietnamfb')
                    ?? $members->first();

                $balance = $source->wallet_balance_vnd;
                $checkedAt = $source->wallet_checked_at;
                $hasError = $members->contains(
                    fn ($provider) => !empty($provider->wallet_error)
                );

                $status = match (true) {
                    $hasError => 'error',
                    $balance === null || $checkedAt === null => 'unknown',
                    $checkedAt->lt(now()->subMinutes(3)) => 'stale',
                    (float) $balance <= 0 => 'empty',
                    default => 'available',
                };

                $unsentPayable = round(
                    $members->sum(fn ($m) => (float) ($unsentByProvider[(int) $m->id] ?? 0.0)),
                    4
                );

                $confirmedPayable = round(
                    $members->sum(fn ($m) => (float) ($confirmedByProvider[(int) $m->id] ?? 0.0)),
                    4
                );

                $unconfirmedPayable = round(
                    $members->sum(fn ($m) => (float) ($unconfirmedByProvider[(int) $m->id] ?? 0.0)),
                    4
                );

                $unsentCount = (int) $members->sum(
                    fn ($m) => $unsentCountByProvider[(int) $m->id] ?? 0
                );

                $waitingBalanceCount = (int) $members->sum(
                    fn ($m) => $waitingBalanceCountByProvider[(int) $m->id] ?? 0
                );

                $balanceNum = $balance === null ? null : (float) $balance;

                $balanceUsable = $balanceNum !== null
                    && in_array($status, ['available', 'empty'], true);

                $unknownPriceCount = (int) $members->sum(
                    fn ($m) => $unknownPriceByProvider[(int) $m->id] ?? 0
                );

                $deficitVnd = (!$balanceUsable || $unknownPriceCount > 0)
                    ? null
                    : round(max(0.0, $unsentPayable - $balanceNum), 4);

                return [
                    'group' => $group,
                    'provider_id' => $source->id,
                    'name' => $members->pluck('name')->implode(' / '),
                    'balance_vnd' => $balanceNum,
                    'unsent_payable_vnd' => $unsentPayable,
                    'unsent_order_count' => $unsentCount,
                    'waiting_balance_order_count' => $waitingBalanceCount,
                    'confirmed_payable_vnd' => $confirmedPayable,
                    'unconfirmed_payable_vnd' => $unconfirmedPayable,
                    'deficit_vnd' => $deficitVnd,
                    'unknown_price_order_count' => $unknownPriceCount,
                    'checked_at' => $checkedAt?->toIso8601String(),
                    'status' => $status,
                ];
            })
            ->values();

        $allBalancesKnown = $providerWallets->isNotEmpty()
            && $providerWallets->every(fn ($w) => $w['balance_vnd'] !== null);

        $walletBalanceTotal = $allBalancesKnown
            ? round((float) $providerWallets->sum('balance_vnd'), 4)
            : null;

        $unsentPayableTotal = round((float) $providerWallets->sum('unsent_payable_vnd'), 4);
        $confirmedPayableTotal = round((float) $providerWallets->sum('confirmed_payable_vnd'), 4);
        $unconfirmedPayableTotal = round((float) $providerWallets->sum('unconfirmed_payable_vnd'), 4);
        $hasUnknownDeficit = $providerWallets->isEmpty()
            || $providerWallets->contains(
                fn ($w) => $w['deficit_vnd'] === null
            );

        $walletDeficitTotal = $hasUnknownDeficit
            ? null
            : round((float) $providerWallets->sum('deficit_vnd'), 4);

        return response()->json(['data' => [
            'provider_wallets' => $providerWallets,
            'wallet_summary' => [
                'balance_total_vnd' => $walletBalanceTotal,
                'unsent_payable_total_vnd' => $unsentPayableTotal,
                'unsent_order_count' => (int) $providerWallets->sum('unsent_order_count'),
                'waiting_balance_order_count' => (int) $providerWallets->sum('waiting_balance_order_count'),
                'confirmed_payable_total_vnd' => $confirmedPayableTotal,
                'unconfirmed_payable_total_vnd' => $unconfirmedPayableTotal,
                'deficit_total_vnd' => $walletDeficitTotal,
                'has_unknown_deficit' => $hasUnknownDeficit,
                'warning_count' => $providerWallets->where('status', '!=', 'available')->count(),
            ],
            'operations' => $operations,
            'reports' => [
                'total' => Report::count(),
                'pending' => Report::where('status', 'pending')->count(),
                'approved' => Report::where('status', 'approved')->count(),
                'rejected' => Report::where('status', 'rejected')->count(),
            ],
            'entities' => [
                'total' => Entity::count(),
                'public_alerts' => Entity::query()->where('is_active', true)->where('report_count', '>', 0)->count(),
            ],
            'custom_orders' => app(
                \App\Services\Social\CustomServiceFinanceService::class
            )->summary($from, $to),

            'finance' => [
                'from' => $from,
                'to' => $to,
                'orders' => (int) $summary->order_count,
                'pending_orders' => $pendingCount,
                'revenue' => $revenue,
                'cost' => $cost,
                'profit' => $revenue - $cost,
                'providers' => $providerRows,
                'daily' => $chart,
                'basis' => 'completed_partial_created_at',
            ],
        ]]);
    }
}
