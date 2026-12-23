<?php

namespace App\Services\Settings;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use LogicException;

final class WebsiteFeaturePolicy
{
    public function __construct(
        private readonly WebsiteSettings $settings
    ) {}

    public function scheduleActive(
        string $value,
        DateTimeInterface $now
    ): bool {
        if ($value === '') {
            return false;
        }

        WebsiteSettingRegistry::validate(
            'schedule.maintenance',
            $value
        );

        [$start, $end] = explode('/', $value);

        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');

        $start = new DateTimeImmutable($start, $timezone);
        $end = new DateTimeImmutable($end, $timezone);

        return $now >= $start && $now < $end;
    }

    public function blockedBy(
        array $features,
        ?DateTimeInterface $now = null
    ): ?string {
        $now ??= new DateTimeImmutable('now');

        return $this->blockedFromValues(
            $features,
            $this->settings->all(),
            $now
        );
    }

    public function publicAvailability(
        ?DateTimeInterface $now = null
    ): array {
        $now ??= new DateTimeImmutable('now');
        $values = $this->settings->all();

        $maintenance =
            $values['maintenance.active']['value'] === true ||
            $this->scheduleActive(
                $values['schedule.maintenance']['value'],
                $now
            );

        $result = ['maintenance.active' => $maintenance];

        $features = [
            'registration',
            'orders',
            'social',
            'digital',
            'custom',
            'topup_requests',
            'community',
            'customer_chat',
        ];

        foreach ($features as $feature) {
            $key = 'features.' . $feature;

            $required = in_array(
                $feature,
                ['social', 'digital', 'custom'],
                true
            ) ? ['features.orders', $key] : [$key];

            $result[$key] = $this->blockedFromValues(
                $required,
                $values,
                $now
            ) === null;
        }

        return $result;
    }

    private function blockedFromValues(
        array $features,
        array $values,
        DateTimeInterface $now
    ): ?string {
        if ($features === []) {
            throw new LogicException(
                'Empty website feature guard.'
            );
        }

        foreach ($features as $feature) {
            if (
                !str_starts_with($feature, 'features.') ||
                !isset($values[$feature]) ||
                $values[$feature]['type'] !== 'boolean'
            ) {
                throw new LogicException(
                    'Invalid website feature guard.'
                );
            }
        }

        if ($values['maintenance.active']['value'] === true) {
            return 'maintenance.active';
        }

        if ($this->scheduleActive(
            $values['schedule.maintenance']['value'],
            $now
        )) {
            return 'schedule.maintenance';
        }

        foreach ($features as $feature) {
            if ($values[$feature]['value'] !== true) {
                return $feature;
            }

            $schedule = 'schedule.' . substr($feature, 9);

            if (!isset($values[$schedule])) {
                throw new LogicException(
                    'Missing feature schedule.'
                );
            }

            if ($this->scheduleActive(
                $values[$schedule]['value'],
                $now
            )) {
                return $schedule;
            }
        }

        return null;
    }
}
