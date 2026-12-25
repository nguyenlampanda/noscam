<?php

namespace App\Services\Social;

class SmartMappingPricing
{
    public static function recommend(
        float $oldSell,
        float $oldCost,
        float $newCost
    ): ?float {
        if (
            !is_finite($oldSell) ||
            !is_finite($oldCost) ||
            !is_finite($newCost) ||
            $oldCost <= 0 ||
            $newCost <= 0 ||
            $oldSell <= $oldCost
        ) {
            return null;
        }

        return round(
            $newCost + ($oldSell - $oldCost),
            4
        );
    }

    public static function approved(
        float $originalSell,
        float $originalCost,
        float $backupCost,
        float $backupSell,
        ?int $backupOwner
    ): array {
        foreach ([$originalSell, $originalCost, $backupCost, $backupSell] as $value) {
            if (!is_finite($value) || $value <= 0) {
                throw new \DomainException('Giá dịch vụ không hợp lệ.');
            }
        }

        if (
            $backupSell > 99999999999 ||
            round($backupSell - $backupCost, 4) <= 0
        ) {
            throw new \DomainException(
                'Giá bán dự phòng phải lớn hơn giá vốn.'
            );
        }

        return [
            'version' => 2,
            'original_sell_price_per_1000' => round($originalSell, 4),
            'original_cost_per_1000' => round($originalCost, 4),
            'original_margin_per_1000' => round($originalSell - $originalCost, 4),
            'backup_sell_price_per_1000' => round($backupSell, 4),
            'approved_backup_cost_per_1000' => round($backupCost, 4),
            'approved_margin_per_1000' => round($backupSell - $backupCost, 4),
            'backup_owner_service_id' => $backupOwner,
        ];
    }

    public static function fromRule(array|object $rule): ?array
    {
        $rule = (array) $rule;

        $snapshot = $rule['backup_snapshot'] ?? null;

        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true);
        }

        if (!is_array($snapshot) || !array_key_exists('pricing', $snapshot)) {
            return null;
        }

        return is_array($snapshot['pricing'])
            ? $snapshot['pricing']
            : [];
    }

    public static function backupService(
        array $service,
        array $backup,
        array $pricing
    ): ?array {
        if (
            ($pricing['version'] ?? null) !== 2 ||
            !array_key_exists('backup_owner_service_id', $pricing)
        ) {
            return null;
        }

        $owner = $backup['social_service_id'] ?? null;

        if (
            (string) $owner !==
            (string) $pricing['backup_owner_service_id']
        ) {
            return null;
        }

        $sell = (float) ($pricing['backup_sell_price_per_1000'] ?? 0);
        $margin = (float) ($pricing['approved_margin_per_1000'] ?? 0);
        $cost = (float) ($backup['cost_per_1000'] ?? 0);

        if (
            !is_finite($sell) ||
            !is_finite($margin) ||
            !is_finite($cost) ||
            $sell <= 0 ||
            $cost <= 0 ||
            $margin <= 0 ||
            round($sell - $cost, 4) < $margin
        ) {
            return null;
        }

        $service['sell_price_per_1000'] = $sell;

        return $service;
    }
}
