<?php
namespace App\Services\Social;

final class SmartMappingLimits
{
    public const MAX = 100000000;

    private static function number(mixed $v): ?int
    {
        return is_numeric($v) && is_finite((float)$v)
            && floor((float)$v) === (float)$v
            && $v >= 1 && $v <= PHP_INT_MAX
            ? (int)$v : null;
    }

    public static function range(mixed $min, mixed $max): ?array
    {
        $min = self::number($min);
        $max = self::number($max);
        if ($min === null || $max === null || $max < $min || $max > self::MAX) {
            return null;
        }
        return ['min_quantity' => $min, 'max_quantity' => $max];
    }

    public static function known(array $row): array
    {
        if (($row['provider_driver'] ?? '') !== 'vietnamfb' || !empty($row['limits_verified'])) {
            return self::bounds($row);
        }
        $data = $row['provider_data'] ?? [];
        $raw = $data['provider_data'] ?? [];
        $raw = is_array($raw) ? $raw : [];
        return [
            'min_quantity' => self::number($raw['min'] ?? null)
                ?? (($data['min_verified'] ?? false) === true ? self::number($data['min'] ?? null) : null),
            'max_quantity' => self::number($raw['max'] ?? null)
                ?? (($data['max_verified'] ?? false) === true ? self::number($data['max'] ?? null) : null),
        ];
    }

    public static function bounds(array $row): array
    {
        return ['min_quantity' => self::number($row['min_quantity'] ?? null),
                'max_quantity' => self::number($row['max_quantity'] ?? null)];
    }

    public static function apply(array $row, array $range): ?array
    {
        $range = self::range($range['min_quantity'] ?? null, $range['max_quantity'] ?? null);
        if ($range === null) return null;
        $known = self::known($row);
        // Only VietnamFB legacy may use genuinely unpublished bounds.
        if (($row['provider_driver'] ?? '') !== 'vietnamfb' && empty($row['limits_verified'])) return null;
        if (($known['min_quantity'] !== null && $range['min_quantity'] < $known['min_quantity'])
            || ($known['max_quantity'] !== null && $range['max_quantity'] > $known['max_quantity'])) return null;
        // Runtime-only marker; leave provider evidence and fingerprint intact.
        $row['_approved_limits'] = $range;
        return $row;
    }

    public static function config(array $store, array $a, array $b, mixed $min, mixed $max): ?array
    {
        $primary = self::range($store['min_quantity'] ?? null, $store['max_quantity'] ?? null);
        $backup = self::range($min, $max);
        if (!$primary || !$backup || !self::apply($a, $primary) || !self::apply($b, $backup)) return null;
        return ['version' => 1, 'primary' => $primary, 'backup' => $backup, 'approved_manually' => true];
    }

    public static function fromRule(array|object $rule): ?array
    {
        $snapshot = ((array)$rule)['backup_snapshot'] ?? null;
        if (is_string($snapshot)) $snapshot = json_decode($snapshot, true);
        if (!is_array($snapshot) || !array_key_exists('manual_limits', $snapshot)) return null;
        return is_array($snapshot['manual_limits']) ? $snapshot['manual_limits'] : [];
    }

    public static function validConfig(array $c): bool
    {
        return ($c['version'] ?? null) === 1
            && is_array($c['primary'] ?? null) && is_array($c['backup'] ?? null)
            && self::range($c['primary']['min_quantity'] ?? null, $c['primary']['max_quantity'] ?? null) !== null
            && self::range($c['backup']['min_quantity'] ?? null, $c['backup']['max_quantity'] ?? null) !== null;
    }

    public static function contains(array $range, int $quantity): bool
    {
        $min = self::number($range['min_quantity'] ?? null);
        $max = self::number($range['max_quantity'] ?? null);
        return $min !== null && $max !== null && $quantity >= $min && $quantity <= $max;
    }
}
