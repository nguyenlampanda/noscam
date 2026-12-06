<?php

namespace App\Services\Social;

use RuntimeException;

class ProviderInsufficientBalanceException extends RuntimeException
{
    public static function matches(string $message): bool
    {
        $message = mb_strtolower(trim($message));
        $message = rtrim($message, ".! ");

        return in_array($message, [
            'insufficient balance',
            'not enough balance',
            'low balance',
            'insufficient funds',
            'not enough funds',
            'you do not have enough funds',
            'you do not have enough balance',
            'thiếu số dư',
            'không đủ số dư',
            'số dư không đủ',
            'hết tiền',
            'không đủ tiền',
            'tài khoản không đủ tiền',
            'số dư tài khoản không đủ',
            'số dư của bạn không đủ',
            'tài khoản không đủ số dư',
            'api không đủ số dư',
            'số dư tài khoản không đủ để thực hiện giao dịch',
            'your balance is insufficient for this transaction',
        ], true);
    }
}
