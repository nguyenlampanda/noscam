<?php

namespace Tests\Unit;

use App\Services\Social\SmartMappingRoutingPolicy;
use PHPUnit\Framework\TestCase;

class SmartMappingRoutingPolicyTest extends TestCase
{
    private function fixtures(): array
    {
        $policy = new SmartMappingRoutingPolicy();

        $service = [
            'id' => 100,
            'is_active' => true,
            'sell_price_per_1000' => 35000,
            'min_quantity' => 100,
            'max_quantity' => 10000,
        ];

        $primary = [
            'id' => 1,
            'social_provider_id' => 10,
            'social_service_id' => 100,
            'provider_service_id' => 'A',
            'provider_service_name' => 'Instagram Followers A',
            'provider_status' => 'active',
            'provider_availability' => 'available',
            'is_active' => true,
            'availability_verified' => true,
            'catalog_fresh' => true,
            'price_fresh' => true,
            'limits_verified' => true,
            'cost_per_1000' => 20000,
            'min_quantity' => 100,
            'max_quantity' => 10000,
            'provider_data' => [
                'type' => 'Default',
                'refill' => true,
                'rate' => 20000,
            ],
        ];

        $backup = array_replace($primary, [
            'id' => 2,
            'provider_service_id' => 'B',
            'provider_service_name' => 'Instagram Followers B',
        ]);

        $rule = [
            'enabled' => true,
            'social_service_id' => 100,
            'social_provider_id' => 10,
            'primary_source_id' => 1,
            'backup_source_id' => 2,
            'primary_fingerprint' => $policy->fingerprint($primary),
            'backup_fingerprint' => $policy->fingerprint($backup),
            'last_selected_source_id' => 1,
        ];

        return [$policy, $rule, $service, $primary, $backup];
    }

    public function test_primary_is_preferred(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        self::assertSame(
            1,
            $p->choose($r, $s, $a, $b)['selected_source_id']
        );
    }

    public function test_unavailable_primary_uses_backup(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['provider_availability'] = 'unavailable';

        self::assertSame(
            2,
            $p->choose($r, $s, $a, $b)['selected_source_id']
        );
    }

    public function test_primary_is_automatically_restored(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $r['last_selected_source_id'] = 2;

        $result = $p->choose($r, $s, $a, $b);

        self::assertSame(1, $result['selected_source_id']);
        self::assertSame('primary_restored', $result['reason']);
    }

    public function test_admin_disabled_primary_is_not_restored(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['is_active'] = false;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_admin_disabled_service_is_not_restored(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $s['is_active'] = false;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_cross_provider_backup_is_blocked(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['provider_availability'] = 'unavailable';
        $b['social_provider_id'] = 11;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_changed_primary_contract_blocks_restore(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $r['last_selected_source_id'] = 2;
        $a['provider_data']['refill'] = false;

        self::assertSame(
            2,
            $p->choose($r, $s, $a, $b)['selected_source_id']
        );
    }

    public function test_stale_primary_does_not_trigger_new_failover(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['price_fresh'] = false;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_stale_backup_is_blocked(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['provider_availability'] = 'unavailable';
        $b['catalog_fresh'] = false;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_loss_making_backup_is_blocked(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['provider_availability'] = 'unavailable';
        $b['cost_per_1000'] = 40000;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_price_update_does_not_change_contract(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $r['last_selected_source_id'] = 2;
        $a['cost_per_1000'] = 22000;
        $a['provider_data']['rate'] = 22000;

        $result = $p->choose($r, $s, $a, $b);

        self::assertSame(1, $result['selected_source_id']);
        self::assertFalse($result['change_sell_price']);
    }

    public function test_admin_retail_price_remains_unchanged(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $s['sell_price_per_1000'] = 39000;
        $r['last_selected_source_id'] = 2;

        $result = $p->choose($r, $s, $a, $b);

        self::assertSame(39000, $s['sell_price_per_1000']);
        self::assertFalse($result['change_sell_price']);
        self::assertFalse($result['change_existing_orders']);
    }

    public function test_disabled_rule_is_unmanaged(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $r['enabled'] = false;

        self::assertSame(
            'unmanaged',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_unverified_outage_does_not_switch(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['provider_availability'] = 'unavailable';
        $a['availability_verified'] = false;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }

    public function test_unknown_backup_limits_are_blocked(): void
    {
        [$p, $r, $s, $a, $b] = $this->fixtures();

        $a['provider_availability'] = 'unavailable';
        $b['limits_verified'] = false;

        self::assertSame(
            'blocked',
            $p->choose($r, $s, $a, $b)['action']
        );
    }
}
