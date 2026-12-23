<?php

namespace App\Services\Settings;

use Illuminate\Validation\ValidationException;

final class WebsiteSettingRegistry
{
    public static function definitions(): array
    {
        return [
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
}
