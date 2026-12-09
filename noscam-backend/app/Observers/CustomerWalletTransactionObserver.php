<?php

namespace App\Observers;

use App\Models\SocialOrder;
use App\Models\WalletTransaction;
use App\Services\CustomerCare\CustomerCareEventService;
use Illuminate\Support\Facades\DB;

class CustomerWalletTransactionObserver
{
    public function __construct(
        private CustomerCareEventService $events
    ) {}

    public function created(WalletTransaction $transaction): void
    {
        if (
            DB::transactionLevel() < 1 ||
            $transaction->direction !== 'credit' ||
            !in_array($transaction->type, ['deposit', 'refund'], true) ||
            (float) $transaction->amount <= 0
        ) {
            return;
        }

        $amount = rtrim(
            rtrim(
                number_format(
                    (float) $transaction->amount,
                    4,
                    ',',
                    '.'
                ),
                '0'
            ),
            ','
        ).'đ';

        $isDeposit = $transaction->type === 'deposit';

        $subjectType = 'wallet_transaction';
        $subjectId = (int) $transaction->id;

        $title = $isDeposit
            ? 'Nạp tiền thành công'
            : 'Hoàn tiền thành công';

        $message = $amount.' đã được cộng vào ví của bạn.';

        if (
            !$isDeposit &&
            $transaction->reference_type === SocialOrder::class &&
            $transaction->reference_id
        ) {
            $order = SocialOrder::query()
                ->where('user_id', $transaction->user_id)
                ->find($transaction->reference_id);

            if ($order) {
                $subjectType = 'social_order';
                $subjectId = (int) $order->id;

                $message = 'Đơn '.$order->code.': '.$message;
            }
        }

        // NOSCAM_CARE_FAILURE_ISOLATION
        try {
            DB::transaction(fn () =>
                $this->events->record(
                    (int) $transaction->user_id,
                    'wallet-transaction:'.$transaction->id,
                    $isDeposit
                        ? 'wallet_topup_completed'
                        : 'wallet_refund_completed',
                    $title,
                    $message,
                    $subjectType,
                    $subjectId,
                    true
                )
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
