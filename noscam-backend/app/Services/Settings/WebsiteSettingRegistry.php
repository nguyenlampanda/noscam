<?php

namespace App\Services\Settings;

use Illuminate\Validation\ValidationException;

final class WebsiteSettingRegistry
{
    public static function definitions(): array
    {
        return [
            'maintenance.active' => [
                'group' => 'operation',
                'type' => 'boolean',
                'default' => false,
                'public' => false,
                'label' => 'Bảo trì: tạm ngừng yêu cầu mới',
            ],
            'schedule.maintenance' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Bảo trì toàn hệ thống',
            ],
            'schedule.registration' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép đăng ký tài khoản',
            ],
            'schedule.orders' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép tiếp nhận đơn hàng mới',
            ],
            'schedule.social' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép đặt đơn mạng xã hội',
            ],
            'schedule.digital' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép đặt đơn Digital',
            ],
            'schedule.custom' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép đặt đơn dịch vụ tùy chỉnh',
            ],
            'schedule.topup_requests' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép tạo yêu cầu nạp tiền',
            ],
            'schedule.community' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép đăng nội dung cộng đồng',
            ],
            'schedule.customer_chat' => [
                'group' => 'schedules',
                'type' => 'schedule',
                'default' => '',
                'public' => false,
                'label' => 'Lịch tạm ngừng: Cho phép khách gửi tin nhắn',
            ],
            'features.registration' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép đăng ký tài khoản',
            ],
            'features.orders' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép tiếp nhận đơn hàng mới',
            ],
            'features.social' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép đặt đơn mạng xã hội',
            ],
            'features.digital' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép đặt đơn Digital',
            ],
            'features.custom' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép đặt đơn dịch vụ tùy chỉnh',
            ],
            'features.topup_requests' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép tạo yêu cầu nạp tiền',
            ],
            'features.community' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép đăng nội dung cộng đồng',
            ],
            'features.customer_chat' => [
                'group' => 'features',
                'type' => 'boolean',
                'default' => true,
                'public' => false,
                'label' => 'Cho phép khách gửi tin nhắn',
            ],
            'notice.enabled' => [
                'group' => 'notice',
                'type' => 'boolean',
                'default' => false,
                'public' => true,
                'label' => 'Hiển thị thông báo chung',
            ],
            'notice.message' => [
                'group' => 'notice',
                'type' => 'string',
                'default' => '',
                'max' => 500,
                'public' => true,
                'label' => 'Nội dung thông báo chung',
            ],
            'wallet.instructions' => [
                'group' => 'wallet',
                'type' => 'string',
                'default' => '',
                'max' => 1000,
                'public' => true,
                'label' => 'Hướng dẫn nạp tiền bổ sung',
            ],
            'orders.instructions' => [
                'group' => 'orders',
                'type' => 'string',
                'default' => '',
                'max' => 1000,
                'public' => true,
                'label' => 'Lưu ý bổ sung khi đặt đơn',
            ],
            'support.message' => [
                'group' => 'support',
                'type' => 'string',
                'default' => '',
                'max' => 1000,
                'public' => true,
                'label' => 'Nội dung hướng dẫn hỗ trợ',
            ],
            'maintenance.message' => [
                'group' => 'maintenance',
                'type' => 'string',
                'default' => '',
                'max' => 1000,
                'public' => true,
                'label' => 'Nội dung thông báo bảo trì',
            ],
        ];
    }

    public static function definition(string $key): array
    {
        $definition = self::definitions()[$key] ?? null;

        if ($definition === null) {
            throw ValidationException::withMessages([
                'key' => 'Cấu hình không được hỗ trợ.',
            ]);
        }

        return $definition;
    }

    public static function validate(string $key, mixed $value): mixed
    {
        $definition = self::definition($key);

        $valid = match ($definition['type']) {
            'boolean' => is_bool($value),
            'schedule' => self::validSchedule($value),
            'string' => is_string($value)
                && mb_strlen($value) <= $definition['max'],
            default => false,
        };

        if (!$valid) {
            throw ValidationException::withMessages([
                'value' => 'Giá trị cấu hình không hợp lệ.',
            ]);
        }

        return $value;
    }

    private static function validSchedule(mixed $value): bool
    {
        if ($value === '') {
            return true;
        }

        if (!is_string($value) || strlen($value) !== 39) {
            return false;
        }

        $parts = explode('/', $value);

        if (count($parts) !== 2) {
            return false;
        }

        $timezone = new \DateTimeZone('Asia/Ho_Chi_Minh');
        $format = 'Y-m-d\TH:i:s';

        $dates = [];

        foreach ($parts as $part) {
            $date = \DateTimeImmutable::createFromFormat(
                '!' . $format,
                $part,
                $timezone
            );

            if (!$date || $date->format($format) !== $part) {
                return false;
            }

            $dates[] = $date;
        }

        return $dates[0] < $dates[1];
    }
}
