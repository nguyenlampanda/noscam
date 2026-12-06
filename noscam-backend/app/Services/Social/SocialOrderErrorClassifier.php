<?php

namespace App\Services\Social;

use App\Models\SocialOrder;
use Throwable;

class SocialOrderErrorClassifier
{
    public const INSUFFICIENT_BALANCE = 'insufficient_balance';
    public const TIMEOUT = 'timeout';
    public const INVALID_URL = 'invalid_url';
    public const CONNECTION_ERROR = 'connection_error';
    public const UNCONFIRMED_RESULT = 'unconfirmed_result';

    public static function classifyThrowable(Throwable $e, bool $hasAttempted = false): string
    {
        return self::classifyMessage($e->getMessage(), $hasAttempted);
    }

    public static function classifyMessage(?string $message, bool $hasAttempted = false): string
    {
        $text = mb_strtolower(trim((string) $message));

        if ($text !== '') {
            if (
                str_contains($text, 'thiếu số dư')
                || str_contains($text, 'không đủ số dư')
                || str_contains($text, 'insufficient balance')
                || str_contains($text, 'not enough balance')
                || str_contains($text, 'low balance')
                || str_contains($text, 'hết tiền')
                || str_contains($text, 'số dư không đủ')
            ) {
                return self::INSUFFICIENT_BALANCE;
            }

            if (
                str_contains($text, 'timeout')
                || str_contains($text, 'timed out')
                || str_contains($text, 'curl error 28')
                || str_contains($text, 'operation timed out')
                || str_contains($text, 'quá thời gian')
            ) {
                return self::TIMEOUT;
            }

            if (
                str_contains($text, 'url')
                || str_contains($text, 'link')
                || str_contains($text, 'target')
                || str_contains($text, 'không hợp lệ')
                || str_contains($text, 'invalid url')
                || str_contains($text, 'invalid link')
            ) {
                return self::INVALID_URL;
            }

            if (
                str_contains($text, 'connection')
                || str_contains($text, 'connect')
                || str_contains($text, 'could not resolve host')
                || str_contains($text, 'network')
                || str_contains($text, 'ssl')
                || str_contains($text, 'curl error')
                || str_contains($text, 'kết nối')
            ) {
                return self::CONNECTION_ERROR;
            }

            if (
                str_contains($text, 'chưa xác định')
                || str_contains($text, 'không trả về mã đơn')
                || str_contains($text, 'đối soát')
                || str_contains($text, 'unconfirmed')
            ) {
                return self::UNCONFIRMED_RESULT;
            }
        }

        return $hasAttempted ? self::UNCONFIRMED_RESULT : self::CONNECTION_ERROR;
    }

    public static function label(string $category): string
    {
        return match ($category) {
            self::INSUFFICIENT_BALANCE => 'Thiếu số dư',
            self::TIMEOUT => 'Timeout',
            self::INVALID_URL => 'URL không hợp lệ',
            self::CONNECTION_ERROR => 'Lỗi kết nối',
            self::UNCONFIRMED_RESULT => 'Giao dịch chưa xác định kết quả',
            default => 'Giao dịch chưa xác định kết quả',
        };
    }

    public static function formatError(?string $category, ?string $rawMessage): ?string
    {
        $cleanMsg = trim((string) $rawMessage);
        if (!$category && $cleanMsg === '') {
            return null;
        }

        $cat = $category ?: self::classifyMessage($cleanMsg, false);
        $prefix = '[' . $cat . ' - ' . self::label($cat) . ']';

        if ($cleanMsg === '') {
            return $prefix;
        }

        if (str_starts_with(
            mb_strtolower($cleanMsg),
            '[confirmed_insufficient_balance]'
        )) {
            return mb_substr($prefix . ' ' . $cleanMsg, 0, 2000);
        }

        if (str_starts_with($cleanMsg, '[')) {
            return mb_substr($cleanMsg, 0, 2000);
        }

        return mb_substr($prefix . ' ' . $cleanMsg, 0, 2000);
    }

    /**
     * Khoản phải trả đã xác nhận theo từng đơn:
     * Chỉ tính khi provider đã nhận đơn (có provider_order_id) hoặc đơn đã chuyển sang
     * trạng thái đang chạy / hoàn thành / hoàn một phần.
     * Đơn pending chưa có provider_order_id KHÔNG được coi là công nợ đã xác nhận.
     */
    public static function confirmedPayableVnd(SocialOrder $order): float
    {
        $cost = max(0.0, (float) $order->cost_amount);
        if ($cost <= 0) {
            return 0.0;
        }

        $status = (string) $order->status;
        $hasProviderOrder = trim((string) $order->provider_order_id) !== '';

        if (!$hasProviderOrder && !in_array($status, ['processing', 'in_progress', 'completed', 'partial'], true)) {
            return 0.0;
        }

        if ($status === 'cancelled' || $status === 'failed') {
            return 0.0;
        }

        if ($status === 'partial') {
            $qty = max(1, (int) $order->quantity);
            $remains = max(0, min($qty, (int) $order->remains));
            $deliveredRatio = ($qty - $remains) / $qty;
            return round($cost * $deliveredRatio, 4);
        }

        return round($cost, 4);
    }

    /**
     * Khoản chưa xác nhận / chờ đối soát: đơn pending đã thử gửi (attempts >= 1)
     * nhưng chưa xác định được provider_order_id.
     */
    public static function unconfirmedPayableVnd(SocialOrder $order): float
    {
        $cost = max(0.0, (float) $order->cost_amount);
        if ($cost <= 0) {
            return 0.0;
        }

        $status = (string) $order->status;
        $hasProviderOrder = trim((string) $order->provider_order_id) !== '';

        if (
            (float) $order->refunded_amount > 0
            || $order->admin_no_refund
            || str_starts_with(
                (string) $order->provider_error,
                '[confirmed_insufficient_balance]'
            )
        ) {
            return 0.0;
        }

        if ($status === 'pending' && !$hasProviderOrder && (int) $order->attempts >= 1) {
            return round($cost, 4);
        }

        return 0.0;
    }
}
