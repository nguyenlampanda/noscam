<?php

namespace App\Services\Social;

class SmartMappingRoutingPolicy
{
    public function choose(
        array $rule,
        array $service,
        array $primary,
        ?array $backup
    ): array {
        if (!$this->enabled($rule['enabled'] ?? false)) {
            return $this->decision(
                'unmanaged',
                'smart_mapping_disabled'
            );
        }

        if (!$this->enabled($service['is_active'] ?? false)) {
            return $this->decision(
                'blocked',
                'service_disabled_by_admin'
            );
        }

        if (
            empty($rule['primary_source_id']) ||
            empty($rule['backup_source_id']) ||
            (string) $rule['primary_source_id']
                === (string) $rule['backup_source_id'] ||
            (string) ($rule['social_service_id'] ?? '')
                !== (string) ($service['id'] ?? '')
        ) {
            return $this->decision(
                'blocked',
                'invalid_rule'
            );
        }

        if (!$this->identityMatches(
            $primary,
            $rule,
            'primary_source_id'
        )) {
            return $this->decision(
                'blocked',
                'primary_mapping_changed'
            );
        }

        if (!$this->enabled($primary['is_active'] ?? false)) {
            return $this->decision(
                'blocked',
                'primary_disabled_by_admin'
            );
        }


        $manual = SmartMappingLimits::fromRule($rule);
        if ($manual !== null) {
            if (!SmartMappingLimits::validConfig($manual)) {
                return $this->decision('blocked', 'invalid_manual_limits');
            }
            $adjusted = SmartMappingLimits::apply($primary, $manual['primary']);
            if ($adjusted !== null) {
                $primary = $adjusted;
            } else {
                $primary['limits_verified'] = false;
            }
        }

        $primaryEligible = $this->eligible(
            $primary,
            $service,
            $rule['primary_fingerprint'] ?? null
        );

        $wasBackup = $backup !== null
            && (string) ($rule['last_selected_source_id'] ?? '')
                === (string) ($backup['id'] ?? '');

        if ($primaryEligible) {
            return $this->decision(
                'primary',
                $wasBackup
                    ? 'primary_restored'
                    : 'primary_available',
                (int) $primary['id']
            );
        }

        $confirmedUnavailable =
            ($primary['provider_availability'] ?? '')
                === 'unavailable'
            && $this->enabled(
                $primary['availability_verified'] ?? false
            );

        if (!$confirmedUnavailable && !$wasBackup) {
            return $this->decision(
                'blocked',
                'primary_not_safely_verified'
            );
        }

        $backupStore = $service;
        $pricing = SmartMappingPricing::fromRule($rule);

        if ($pricing !== null && $backup !== null) {
            $backupStore = SmartMappingPricing::backupService(
                $service,
                $backup,
                $pricing
            );
        }


        if ($manual !== null && $backup !== null && $backupStore !== null) {
            $backup = SmartMappingLimits::apply($backup, $manual['backup']);
            $backupStore = array_replace($backupStore, $manual['backup']);
        }

        if (
            $backup === null ||
            $backupStore === null ||
            !$this->identityMatches(
                $backup,
                $rule,
                'backup_source_id'
            ) ||
            (string) ($backup['provider_service_id'] ?? '')
                ===
            (string) ($primary['provider_service_id'] ?? '') ||
            !$this->eligible(
                $backup,
                $backupStore,
                $rule['backup_fingerprint'] ?? null
            )
        ) {
            return $this->decision(
                'blocked',
                'no_approved_backup_available'
            );
        }

        return $this->decision(
            'backup',
            $wasBackup
                ? 'continue_approved_backup'
                : 'primary_unavailable_use_approved_backup',
            (int) $backup['id']
        );
    }

    private function identityMatches(
        array $row,
        array $rule,
        string $sourceKey
    ): bool {
        $expectedOwner = $rule['social_service_id'] ?? null;

        if ($sourceKey === 'backup_source_id') {
            $pricing = SmartMappingPricing::fromRule($rule);

            if ($pricing !== null) {
                if (!array_key_exists('backup_owner_service_id', $pricing)) {
                    return false;
                }

                $expectedOwner = $pricing['backup_owner_service_id'];
            }
        }

        return
            !empty($row['id']) &&
            !empty($row['provider_service_id']) &&
            (string) $row['id']
                === (string) ($rule[$sourceKey] ?? '') &&
            (string) ($row['social_provider_id'] ?? '')
                === (string) ($rule['social_provider_id'] ?? '') &&
            (string) ($row['social_service_id'] ?? '')
                === (string) $expectedOwner;
    }

    public function canServe(
        array $row,
        array $service,
        ?string $approvedFingerprint
    ): bool {
        return $this->eligible(
            $row,
            $service,
            $approvedFingerprint
        );
    }

    private function eligible(
        array $row,
        array $service,
        ?string $approvedFingerprint
    ): bool {
        if (
            !$this->enabled($row['is_active'] ?? false) ||
            ($row['provider_status'] ?? '') !== 'active' ||
            ($row['provider_availability'] ?? '') !== 'available' ||
            !$this->enabled($row['availability_verified'] ?? false) ||
            !$this->enabled($row['catalog_fresh'] ?? false) ||
            !$this->enabled($row['price_fresh'] ?? false) ||
            (!$this->enabled($row['limits_verified'] ?? false) && empty($row['_approved_limits']))
        ) {
            return false;
        }

        $fingerprint = $this->fingerprint($row);

        if (
            $approvedFingerprint === null ||
            $fingerprint === null ||
            !hash_equals($approvedFingerprint, $fingerprint)
        ) {
            return false;
        }

        $cost = (float) ($row['cost_per_1000'] ?? 0);
        $sell = (float) ($service['sell_price_per_1000'] ?? 0);

        if (
            !is_finite($cost) ||
            !is_finite($sell) ||
            $cost <= 0 ||
            $sell <= $cost
        ) {
            return false;
        }

        $limits = $row['_approved_limits'] ?? $row;
        $min = (int) ($limits['min_quantity'] ?? 0);
        $max = (int) ($limits['max_quantity'] ?? 0);

        $serviceMin = (int) ($service['min_quantity'] ?? 0);
        $serviceMax = (int) ($service['max_quantity'] ?? 0);

        return
            $min > 0 &&
            $max >= $min &&
            $serviceMin > 0 &&
            $serviceMax >= $serviceMin &&
            $min <= $serviceMin &&
            $max >= $serviceMax;
    }

    public function fingerprint(array $row): ?string
    {
        $metadata = $row['provider_data'] ?? null;

        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true);
        }

        if (
            !is_array($metadata) ||
            $metadata === [] ||
            empty($row['provider_service_id']) ||
            empty($row['provider_service_name'])
        ) {
            return null;
        }

        $contract = [
            'provider_id' => $row['social_provider_id'] ?? null,
            'provider_service_id' => $row['provider_service_id'],
            'provider_service_name' => $row['provider_service_name'],
            'min_quantity' => (int) ($row['min_quantity'] ?? 0),
            'max_quantity' => (int) ($row['max_quantity'] ?? 0),
            'provider_data' => $metadata,
        ];

        $encoded = json_encode(
            $this->canonicalize($contract),
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return is_string($encoded)
            ? hash('sha256', $encoded)
            : null;
    }

    private function canonicalize(array $data): array
    {
        $volatile = [
            'price',
            'rate',
            'cost',
            'cost_price_per_1000',
            'price_checked_at',
            'last_synced_at',
            'updated_at',
            'status',
            'status_text',
            'provider_active',
            'provider_availability',
            'is_active',
        ];

        foreach ($data as $key => $value) {
            if (
                is_string($key) &&
                in_array(strtolower($key), $volatile, true)
            ) {
                unset($data[$key]);
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->canonicalize($value);
            }
        }

        if (!array_is_list($data)) {
            ksort($data, SORT_STRING);
        }

        return $data;
    }

    private function enabled(mixed $value): bool
    {
        return $value === true
            || $value === 1
            || $value === '1';
    }

    private function decision(
        string $action,
        string $reason,
        ?int $sourceId = null
    ): array {
        return [
            'action' => $action,
            'reason' => $reason,
            'selected_source_id' => $sourceId,

            // Routing decisions never rewrite retail prices
            // or modify previously created orders.
            'change_sell_price' => false,
            'change_existing_orders' => false,
        ];
    }
}
