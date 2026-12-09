<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CustomerAnalytics\SpendingAnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\CustomerAnalytics\SpendingExportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerSpendingController extends Controller
{
    public function index(
        Request $request,
        SpendingAnalyticsService $analytics
    ): JsonResponse {
        [$userId, $from, $until] =
            $this->resolvePeriod($request);

        return response()->json([
            'data' => $analytics->summary(
                $userId,
                $from,
                $until
            ),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(
        Request $request,
        SpendingExportService $export
    ): StreamedResponse {
        [$userId, $from, $until] =
            $this->resolvePeriod($request);

        $query = $export->transactions(
            $userId,
            $from,
            $until
        );

        // Do not silently truncate financial history.
        // Large exports require a shorter selected period.
        if ((clone $query)->count() > 20000) {
            throw ValidationException::withMessages([
                'period' => [
                    'Khoảng thời gian có quá nhiều giao dịch. '
                    .'Vui lòng chọn khoảng thời gian ngắn hơn.',
                ],
            ]);
        }

        return response()->streamDownload(
            function () use ($query, $export) {
                $output = fopen('php://output', 'w');

                fwrite($output, chr(239).chr(187).chr(191));

                fputcsv($output, [
                    'Thời gian (GMT+7)',
                    'Nguồn thanh toán',
                    'Loại giao dịch',
                    'Chiều giao dịch',
                    'Số tiền',
                    'Tiền tệ',
                ], ',', '"', '');

                foreach ($query->cursor() as $transaction) {
                    fputcsv(
                        $output,
                        $export->row($transaction),
                        ',',
                        '"',
                        ''
                    );
                }

                fclose($output);
            },
            'noscam-lich-su-giao-dich.csv',
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function resolvePeriod(Request $request): array
    {
        $user = $request->user();

        abort_unless($user && $user->role === 'user', 403);

        $data = $request->validate([
            'period' => [
                'nullable',
                'in:today,7d,30d,month,all,custom',
            ],
            'from' => [
                'required_if:period,custom',
                'nullable',
                'date_format:Y-m-d',
            ],
            'to' => [
                'required_if:period,custom',
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:from',
            ],
        ]);

        $timezone = 'Asia/Ho_Chi_Minh';

        $today = CarbonImmutable::today($timezone);

        $period = $data['period'] ?? '30d';

        $until = $today->addDay();

        $from = match ($period) {
            'today' => $today,
            '7d' => $today->subDays(6),
            '30d' => $today->subDays(29),
            'month' => $today->startOfMonth(),
            'all' => null,
            'custom' => CarbonImmutable::parse(
                $data['from'],
                $timezone
            )->startOfDay(),
        };

        if ($period === 'custom') {
            $to = CarbonImmutable::parse(
                $data['to'],
                $timezone
            )->startOfDay();

            if (
                $to->greaterThan($today) ||
                $from->diffInDays($to) > 365
            ) {
                throw ValidationException::withMessages([
                    'to' => [
                        'Khoảng thời gian tối đa 366 ngày '
                        .'và không vượt quá hôm nay.',
                    ],
                ]);
            }

            $until = $to->addDay();
        }

        return [(int) $user->id, $from, $until];
    }
}
