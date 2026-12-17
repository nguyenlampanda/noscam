<?php

namespace App\Services\SeoAutomation\Safety;

final class ResourceGuard
{
    public function inspect(): array
    {
        $path = storage_path();

        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        $availableRam = null;

        if (is_readable('/proc/meminfo')) {
            $memory = @file_get_contents('/proc/meminfo');

            if (
                is_string($memory) &&
                preg_match(
                    '/^MemAvailable:\s+(\d+)\s+kB/m',
                    $memory,
                    $matches
                )
            ) {
                $availableRam = (int) $matches[1] * 1024;
            }
        }

        $cpuCount = null;
        if (PHP_OS_FAMILY === 'Darwin') {
            // Count only free pages. Unknown or unavailable metrics must still block generation.
            try {
                $vm = new \Symfony\Component\Process\Process(['/usr/bin/vm_stat']);
                $cpu = new \Symfony\Component\Process\Process(['/usr/sbin/sysctl', '-n', 'hw.logicalcpu']);
                $memory = $vm->setTimeout(2)->mustRun()->getOutput();
                $cpuCount = (int) $cpu->setTimeout(2)->mustRun()->getOutput();
                if (preg_match('/page size of (\d+) bytes/', $memory, $page)
                    && preg_match('/Pages free:\s+(\d+)/', $memory, $freePages)) {
                    $availableRam = (int) $page[1] * (int) $freePages[1];
                }
            } catch (\Throwable) {
                $availableRam = null;
            }
        }

        $result = $this->evaluate(
            $total === false ? null : (int) $total,
            $free === false ? null : (int) $free,
            $availableRam
        );

        $loads = function_exists('sys_getloadavg')
            ? sys_getloadavg()
            : false;

        if (is_readable('/proc/cpuinfo')) {
            $cpuInfo = @file_get_contents('/proc/cpuinfo');

            if (is_string($cpuInfo)) {
                $cpuCount = preg_match_all(
                    '/^processor\s*:/m',
                    $cpuInfo
                );
            }
        }

        return $this->applyCpuGuard(
            $result,
            is_array($loads)
                ? (float) $loads[0]
                : null,
            $cpuCount
        );
    }

    public function applyCpuGuard(
        array $result,
        ?float $load,
        ?int $cpuCount
    ): array {
        $result['load_per_cpu'] = null;

        if (
            $load === null ||
            !is_finite($load) ||
            $load < 0 ||
            $cpuCount === null ||
            $cpuCount < 1
        ) {
            $result['generation_allowed'] = false;
            $result['reasons'][] =
                'cpu_metrics_unavailable';

            if (!in_array(
                $result['status'],
                ['critical', 'unknown'],
                true
            )) {
                $result['status'] = 'paused';
            }

            return $result;
        }

        $normalized = $load / $cpuCount;

        $result['load_per_cpu'] = round(
            $normalized,
            3
        );

        if (
            $normalized >= config(
                'seo_automation.storage.maximum_load_per_cpu'
            )
        ) {
            $result['generation_allowed'] = false;
            $result['reasons'][] = 'high_cpu_load';

            if (!in_array(
                $result['status'],
                ['critical', 'unknown'],
                true
            )) {
                $result['status'] = 'paused';
            }
        }

        return $result;
    }

    public function evaluate(
        ?int $totalDisk,
        ?int $freeDisk,
        ?int $availableRam
    ): array {
        $config = config('seo_automation.storage');

        $reasons = [];

        if (
            $totalDisk === null ||
            $freeDisk === null ||
            $totalDisk <= 0 ||
            $freeDisk < 0 ||
            $freeDisk > $totalDisk
        ) {
            return [
                'status' => 'unknown',
                'generation_allowed' => false,
                'writes_allowed' => false,
                'disk_used_percent' => null,
                'reasons' => ['disk_metrics_unavailable'],
            ];
        }

        $used = 100 * (
            1 - $freeDisk / $totalDisk
        );

        $status = 'normal';
        $generation = true;
        $writes = true;

        if ($used >= $config['disk_warning_percent']) {
            $status = 'warning';
            $reasons[] = 'disk_warning';
        }

        if (
            $used >=
                $config['disk_pause_generation_percent'] ||
            $freeDisk <
                $config['minimum_free_disk_bytes']
        ) {
            $status = 'paused';
            $generation = false;
            $reasons[] = 'insufficient_disk';
        }

        if (
            $used >=
                $config['disk_stop_writes_percent']
        ) {
            $status = 'critical';
            $generation = false;
            $writes = false;
            $reasons[] = 'disk_critical';
        }

        if (
            $freeDisk <
                $config['minimum_free_disk_bytes']
        ) {
            $writes = false;
        }

        if ($availableRam === null) {
            $generation = false;
            $reasons[] = 'ram_metrics_unavailable';

            if ($status === 'normal') {
                $status = 'paused';
            }
        } elseif (
            $availableRam <
                $config['minimum_available_ram_bytes']
        ) {
            $generation = false;
            $reasons[] = 'insufficient_ram';

            if ($status !== 'critical') {
                $status = 'paused';
            }
        }

        return [
            'status' => $status,
            'generation_allowed' => $generation,
            'writes_allowed' => $writes,
            'disk_used_percent' => round($used, 2),
            'disk_free_bytes' => $freeDisk,
            'available_ram_bytes' => $availableRam,
            'reasons' => $reasons,
        ];
    }
}
