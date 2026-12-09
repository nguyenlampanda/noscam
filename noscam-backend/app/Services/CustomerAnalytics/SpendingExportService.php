<?php

namespace App\Services\CustomerAnalytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SpendingExportService
{
    public function transactions(
        int $userId,
        ?CarbonImmutable $from,
        CarbonImmutable $until
    ) {
        $from = $from?->utc();
        $until = $until->utc();

        $wallet = DB::table('wallet_transactions')
            ->where('user_id', $userId)
            ->where('created_at', '<', $until)
            ->selectRaw("
                id AS source_id,
                created_at AS occurred_at,
                'wallet' AS source,
                type AS transaction_type,
                direction,
                amount
            ");

        $bank = DB::table('digital_order_payments as p')
            ->join(
                'digital_orders as o',
                'o.id',
                '=',
                'p.digital_order_id'
            )
            ->where('o.user_id', $userId)
            ->where('p.method', 'bank_transfer')
            ->where('p.status', 'confirmed')
            ->whereNull('p.wallet_transaction_id')
            ->whereNotNull('p.confirmed_at')
            ->where('p.confirmed_at', '<', $until)
            ->selectRaw("
                p.id AS source_id,
                p.confirmed_at AS occurred_at,
                'bank_transfer' AS source,
                'order' AS transaction_type,
                'debit' AS direction,
                p.amount_vnd AS amount
            ");

        if ($from !== null) {
            $wallet->where('created_at', '>=', $from);
            $bank->where('p.confirmed_at', '>=', $from);
        }

        return DB::query()
            ->fromSub($wallet->unionAll($bank), 'transactions')
            ->orderByDesc('occurred_at')
            ->orderBy('source')
            ->orderByDesc('source_id');
    }

    public function row(object $transaction): array
    {
        $types = [
            'deposit' => 'Nạp tiền',
            'order' => 'Thanh toán đơn hàng',
            'refund' => 'Hoàn tiền',
            'adjustment' => 'Điều chỉnh',
        ];

        return [
            CarbonImmutable::parse(
                $transaction->occurred_at,
                'UTC'
            )->setTimezone('Asia/Ho_Chi_Minh')
                ->format('Y-m-d H:i:s'),

            $transaction->source === 'bank_transfer'
                ? 'Chuyển khoản trực tiếp'
                : 'Ví NoScam',

            $types[$transaction->transaction_type]
                ?? 'Giao dịch khác',

            $transaction->direction === 'credit'
                ? 'Tiền vào'
                : 'Tiền ra',

            (string) $transaction->amount,

            'VND',
        ];
    }
}
