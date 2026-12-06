<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class WebsiteHealth
{
    private function read(string $path): ?string
    {
        if (!is_readable($path)) {
            return null;
        }

        $value = @file_get_contents($path);

        return $value === false ? null : $value;
    }

    private function safe(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function collect(): array
    {
        return Cache::remember(
            'monitoring:website-health:v1',
            60,
            fn () => $this->snapshot()
        );
    }

    private function snapshot(): array
    {
        $memory = [];

        $meminfo = $this->read('/proc/meminfo');

        if ($meminfo !== null) {
            preg_match_all(
                '/^(\w+):\s+(\d+)\s+kB/m',
                $meminfo,
                $matches,
                PREG_SET_ORDER
            );

            foreach ($matches as $match) {
                $memory[$match[1]] = (int) $match[2] * 1024;
            }
        }

        $total = $memory['MemTotal'] ?? null;
        $available = $memory['MemAvailable'] ?? null;

        $diskTotal = @disk_total_space('/');
        $diskFree = @disk_free_space('/');

        $uptime = $this->read('/proc/uptime');

        $load = function_exists('sys_getloadavg')
            ? sys_getloadavg()
            : false;

        $cpuinfo = $this->read('/proc/cpuinfo');

        $cpuCount = $cpuinfo !== null
            ? preg_match_all('/^processor\s*:/m', $cpuinfo)
            : null;

        $today = now('Asia/Ho_Chi_Minh')->startOfDay();

        $from = $today->copy()
            ->setTimezone(config('app.timezone'));

        $to = $today->copy()->addDay()
            ->setTimezone(config('app.timezone'));

        $countToday = fn (string $table) =>
            DB::table($table)
                ->where('created_at', '>=', $from)
                ->where('created_at', '<', $to)
                ->count();

        $database = $this->safe(function () {
            $start = microtime(true);

            DB::select('SELECT 1');

            return [
                'status' => 'reachable',
                'latency_ms' => round(
                    (microtime(true) - $start) * 1000,
                    2
                ),
            ];
        });

        $server = [
            'environment' => app()->environment(),
            'cpu_count' => $cpuCount ?: null,
            'load_average' => $load ?: null,
            'uptime_seconds' => $uptime !== null
                ? (int) explode(' ', $uptime)[0]
                : null,
            'memory_total_bytes' => $total,
            'memory_available_bytes' => $available,
            'memory_used_percent' => $total && $available !== null
                ? round(($total - $available) / $total * 100, 1)
                : null,
            'swap_total_bytes' => $memory['SwapTotal'] ?? null,
            'swap_free_bytes' => $memory['SwapFree'] ?? null,
            'disk_total_bytes' => $diskTotal ?: null,
            'disk_free_bytes' => $diskFree === false
                ? null : $diskFree,
            'disk_used_percent' => $diskTotal && $diskFree !== false
                ? round(($diskTotal - $diskFree) / $diskTotal * 100, 1)
                : null,
        ];

        $queue = [
            'pending' => $this->safe(fn () =>
                DB::table('jobs')
                    ->whereNull('reserved_at')
                    ->count()
            ),
            'reserved' => $this->safe(fn () =>
                DB::table('jobs')
                    ->whereNotNull('reserved_at')
                    ->count()
            ),
            'failed_total' => $this->safe(fn () =>
                DB::table('failed_jobs')->count()
            ),
            'failed_24h' => $this->safe(fn () =>
                DB::table('failed_jobs')
                    ->where('failed_at', '>=', now()->subDay())
                    ->count()
            ),
        ];

        $business = [
            'registrations_today' => $this->safe(fn () =>
                DB::table('users')
                    ->where('role', 'customer')
                    ->where('created_at', '>=', $from)
                    ->where('created_at', '<', $to)
                    ->count()
            ),
            'social_orders_today' => $this->safe(fn () =>
                $countToday('social_orders')
            ),
            'digital_orders_today' => $this->safe(fn () =>
                $countToday('digital_orders')
            ),
            'custom_orders_today' => $this->safe(fn () =>
                $countToday('custom_service_orders')
            ),
            'topup_requests_today' => $this->safe(fn () =>
                $countToday('wallet_topups')
            ),
        ];

        $providers = $this->safe(fn () =>
            DB::table('social_providers')
                ->select([
                    'id',
                    'name',
                    'status',
                    'wallet_balance_vnd',
                    'wallet_checked_at',
                    'wallet_group',
                ])
                ->orderBy('id')
                ->get()
                ->all()
        );

        $warnings = [];

        if ($server['memory_used_percent'] === null) {
            $warnings[] = 'Chưa đọc được thông tin RAM.';
        } elseif ($server['memory_used_percent'] >= 85) {
            $warnings[] = 'RAM đang sử dụng từ 85% trở lên.';
        }

        if ($server['disk_used_percent'] === null) {
            $warnings[] = 'Chưa đọc được dung lượng ổ cứng.';
        } elseif ($server['disk_used_percent'] >= 80) {
            $warnings[] = 'Ổ cứng đang sử dụng từ 80% trở lên.';
        }

        if ($database === null) {
            $warnings[] = 'Không kiểm tra được kết nối database.';
        }

        if (($queue['failed_24h'] ?? 0) > 0) {
            $warnings[] = 'Có Queue thất bại trong 24 giờ qua.';
        }

        if ($cpuCount && $load && $load[0] > $cpuCount) {
            $warnings[] = 'CPU Load đang cao hơn số CPU logic.';
        }

        return [
            'checked_at' => now('UTC')->toIso8601String(),
            'server' => $server,
            'database' => $database,
            'queue' => $queue,
            'business' => $business,
            'providers' => $providers,
            'warnings' => $warnings,
        ];
    }
}
