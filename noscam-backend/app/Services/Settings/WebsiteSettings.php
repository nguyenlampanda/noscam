<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class WebsiteSettings
{
    private function decode(string $key, string $value): mixed
    {
        return WebsiteSettingRegistry::validate(
            $key,
            json_decode($value, true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function all(): array
    {
        $definitions = WebsiteSettingRegistry::definitions();

        $rows = DB::table('website_settings')
            ->whereIn('setting_key', array_keys($definitions))
            ->get()
            ->keyBy('setting_key');

        $result = [];

        foreach ($definitions as $key => $definition) {
            $row = $rows->get($key);

            $result[$key] = [
                ...$definition,
                'value' => $row
                    ? $this->decode($key, $row->setting_value)
                    : $definition['default'],
                'version' => $row ? (int) $row->version : 0,
                'updated_at' => $row?->updated_at,
            ];
        }

        return $result;
    }

    public function publicValues(): array
    {
        $result = [];

        foreach ($this->all() as $key => $setting) {
            if ($setting['public'] === true) {
                $result[$key] = $setting['value'];
            }
        }

        return $result;
    }

    public function get(string $key): mixed
    {
        WebsiteSettingRegistry::definition($key);

        return $this->all()[$key]['value'];
    }

    public function update(
        string $key,
        mixed $value,
        int $expectedVersion,
        int $actorId,
        string $reason
    ): array {
        $definition = WebsiteSettingRegistry::definition($key);
        $value = WebsiteSettingRegistry::validate($key, $value);
        $reason = trim($reason);

        if (
            $actorId <= 0 ||
            $expectedVersion < 0 ||
            $reason === '' ||
            mb_strlen($reason) > 500
        ) {
            throw ValidationException::withMessages([
                'reason' => 'Thông tin thay đổi không hợp lệ.',
            ]);
        }

        return DB::transaction(function () use (
            $key,
            $value,
            $expectedVersion,
            $actorId,
            $reason,
            $definition
        ) {
            $now = now();

            // Serialize related notice settings in a stable order.
            // This also covers restores, which delegate to update().
            $noticeRows = null;

            if (in_array($key, [
                'notice.enabled',
                'notice.message',
            ], true)) {
                $noticeKeys = [
                    'notice.enabled',
                    'notice.message',
                ];

                foreach ($noticeKeys as $noticeKey) {
                    $noticeDefinition =
                        WebsiteSettingRegistry::definition($noticeKey);

                    DB::table('website_settings')->insertOrIgnore([
                        'setting_key' => $noticeKey,
                        'setting_value' => json_encode(
                            $noticeDefinition['default'],
                            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                        ),
                        'version' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $noticeRows = DB::table('website_settings')
                    ->whereIn('setting_key', $noticeKeys)
                    ->orderBy('setting_key')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('setting_key');
            }

            DB::table('website_settings')->insertOrIgnore([
                'setting_key' => $key,
                'setting_value' => json_encode(
                    $definition['default'],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                ),
                'version' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row = DB::table('website_settings')
                ->where('setting_key', $key)
                ->lockForUpdate()
                ->first();

            if (!$row || (int) $row->version !== $expectedVersion) {
                throw new ConflictHttpException(
                    'Cấu hình đã thay đổi. Vui lòng tải lại.'
                );
            }

            $before = $this->decode($key, $row->setting_value);

            if ($noticeRows !== null) {
                $enabled = $key === 'notice.enabled'
                    ? $value
                    : $this->decode(
                        'notice.enabled',
                        $noticeRows->get('notice.enabled')->setting_value
                    );

                $message = $key === 'notice.message'
                    ? $value
                    : $this->decode(
                        'notice.message',
                        $noticeRows->get('notice.message')->setting_value
                    );

                if ($enabled && preg_match(
                    '/[^\\s\\p{Z}\\x{FEFF}]/u',
                    $message
                ) !== 1) {
                    throw ValidationException::withMessages([
                        'value' => $key === 'notice.enabled'
                            ? 'Hãy lưu nội dung thông báo trước khi bật.'
                            : 'Hãy tắt thông báo trước khi xóa nội dung.',
                    ]);
                }
            }

            if ($before === $value) {
                return [
                    'key' => $key,
                    'value' => $before,
                    'version' => (int) $row->version,
                    'changed' => false,
                ];
            }

            $version = (int) $row->version + 1;

            $encoded = json_encode(
                $value,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            );

            DB::table('website_settings')
                ->where('setting_key', $key)
                ->update([
                    'setting_value' => $encoded,
                    'version' => $version,
                    'updated_by' => $actorId,
                    'updated_at' => $now,
                ]);

            DB::table('website_setting_revisions')->insert([
                'setting_key' => $key,
                'before_value' => json_encode(
                    $before,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                ),
                'after_value' => $encoded,
                'version' => $version,
                'actor_id' => $actorId,
                'reason' => $reason,
                'created_at' => $now,
            ]);

            return [
                'key' => $key,
                'value' => $value,
                'version' => $version,
                'changed' => true,
            ];
        }, 3);
    }

    public function history(string $key)
    {
        WebsiteSettingRegistry::definition($key);

        return DB::table('website_setting_revisions')
            ->where('setting_key', $key)
            ->orderByDesc('version')
            ->paginate(30);
    }

    public function restore(
        string $key,
        int $revisionId,
        int $expectedVersion,
        int $actorId,
        string $reason
    ): array {
        WebsiteSettingRegistry::definition($key);

        $revision = DB::table('website_setting_revisions')
            ->where('setting_key', $key)
            ->where('id', $revisionId)
            ->first();

        if (!$revision) {
            throw ValidationException::withMessages([
                'revision' => 'Không tìm thấy phiên bản.',
            ]);
        }

        return $this->update(
            $key,
            $this->decode($key, $revision->before_value),
            $expectedVersion,
            $actorId,
            $reason
        );
    }
}
