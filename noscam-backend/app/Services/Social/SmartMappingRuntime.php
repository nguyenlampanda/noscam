<?php

namespace App\Services\Social;

use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Models\SocialService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use DomainException;
use RuntimeException;

class SmartMappingRuntime
{
    public function __construct(
        private SmartMappingRoutingPolicy $policy,
        private SmartMappingSourceFacts $facts
    ) {}

    private function context(
        int $serviceId,
        bool $lock = false
    ): ?array {
        if (!Schema::hasTable('social_smart_mapping_rules')) {
            return null;
        }

        $rule = DB::table('social_smart_mapping_rules')
            ->where('social_service_id', $serviceId)
            ->first();

        if (!$rule) {
            return null;
        }

        $providerQuery = SocialProvider::query();
        $serviceQuery = SocialService::query();
        $sourceQuery = SocialProviderService::query();

        if ($lock) {
            $providerQuery->lockForUpdate();
            $serviceQuery->lockForUpdate();
            $sourceQuery->lockForUpdate();
        }

        $provider = $providerQuery->find(
            $rule->social_provider_id
        );

        $service = $serviceQuery->find($serviceId);

        $sources = $sourceQuery
            ->whereIn('id', [
                $rule->primary_source_id,
                $rule->backup_source_id,
            ])
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        if ($lock) {
            $current = DB::table('social_smart_mapping_rules')
                ->where('id', $rule->id)
                ->lockForUpdate()
                ->first();

            if (
                !$current ||
                (int) $current->social_provider_id
                    !== (int) $rule->social_provider_id ||
                (int) $current->primary_source_id
                    !== (int) $rule->primary_source_id ||
                (int) $current->backup_source_id
                    !== (int) $rule->backup_source_id
            ) {
                throw new RuntimeException(
                    'Cấu hình Smart Mapping vừa thay đổi. Vui lòng thử lại.'
                );
            }

            $rule = $current;
        }

        $primary = $sources->get($rule->primary_source_id);
        $backup = $sources->get($rule->backup_source_id);

        if ($primary && $provider) {
            if (
                (int) $primary->social_provider_id ===
                (int) $provider->id
            ) {
                $primary->setRelation('provider', $provider);
            }
        }

        if ($backup && $provider) {
            if (
                (int) $backup->social_provider_id ===
                (int) $provider->id
            ) {
                $backup->setRelation('provider', $provider);
            }
        }

        return compact(
            'rule',
            'provider',
            'service',
            'primary',
            'backup'
        );
    }

    private function plan(array $context): array
    {
        $rule = $context['rule'];

        if (!(bool) $rule->enabled) {
            return [
                'action' => 'unmanaged',
                'reason' => 'smart_mapping_disabled',
                'selected_source_id' => null,
            ];
        }

        if (
            !$context['provider'] ||
            !$context['provider']->auto_sync ||
            !$context['service'] ||
            !$context['primary']
        ) {
            return [
                'action' => 'blocked',
                'reason' => 'source_or_sync_unavailable',
                'selected_source_id' => null,
            ];
        }

        return $this->policy->choose(
            (array) $rule,
            $this->facts->service($context['service']),
            $this->facts->source($context['primary']),
            $context['backup']
                ? $this->facts->source($context['backup'])
                : null
        );
    }

    private function selected(
        array $context,
        array $decision
    ): ?SocialProviderService {
        return match ($decision['action']) {
            'primary' => $context['primary'],
            'backup' => $context['backup'],
            default => null,
        };
    }


    private function effectivePrice(
        array $context,
        array $decision
    ): float {
        $pricing = SmartMappingPricing::fromRule($context['rule']);

        if ($decision['action'] === 'backup' && $pricing !== null) {
            return (float) ($pricing['backup_sell_price_per_1000'] ?? 0);
        }

        return (float) $context['service']->sell_price_per_1000;
    }


    private function effectiveLimits(array $context, array $decision): array
    {
        $manual = SmartMappingLimits::fromRule($context['rule']);
        if ($decision['action'] === 'backup' && $manual !== null) {
            return $manual['backup'] ?? [];
        }
        return SmartMappingLimits::bounds($this->facts->service($context['service']));
    }

    public function quote(SocialService $service): ?array
    {
        $context = $this->context((int) $service->id);

        if (!$context || !(bool) $context['rule']->enabled) {
            return null;
        }

        $decision = $this->plan($context);
        $source = $this->selected($context, $decision);

        return [
            'source' => $source,
            'sell_price_per_1000' => $source
                ? $this->effectivePrice($context, $decision)
                : null,
            ...($source ? $this->effectiveLimits($context, $decision) : ['min_quantity' => null, 'max_quantity' => null]),
            'requires_price_confirmation' =>
                SmartMappingPricing::fromRule($context['rule']) !== null,
        ];
    }

    public function applyCatalogPrices(iterable $services): void
    {
        if (!Schema::hasTable('social_smart_mapping_rules')) {
            return;
        }

        $items = [];

        foreach ($services as $service) {
            $items[(int) $service->id] = $service;
        }

        if ($items === []) {
            return;
        }

        $ids = DB::table('social_smart_mapping_rules')
            ->where('enabled', true)
            ->whereIn('social_service_id', array_keys($items))
            ->pluck('social_service_id');

        foreach ($ids as $id) {
            $service = $items[(int) $id];
            $quote = $this->quote($service);

            if ($quote !== null) {
                // Response-only price. Never save this model.
                $service->setAttribute(
                    'sell_price_per_1000',
                    $quote['sell_price_per_1000']
                );
                if ($quote['source']) {
                    $service->setAttribute('min_quantity', $quote['min_quantity']);
                    $service->setAttribute('max_quantity', $quote['max_quantity']);
                }
            }
        }
    }

    public function select(
        SocialService $service
    ): ?SocialProviderService {
        $quote = $this->quote($service);

        if ($quote === null) {
            return null;
        }

        if (!$quote['source']) {
            throw new RuntimeException(
                'Dịch vụ đang tạm ngưng do chưa có nguồn API an toàn.'
            );
        }

        return $quote['source'];
    }

    public function validateOrderSelection(
        SocialService $service,
        SocialProviderService $source,
        int $quantity,
        float $expectedCost,
        ?float $expectedSellAmount = null,
        ?float $customerPrice = null
    ): void {
        $context = $this->context((int) $service->id, true);

        if (!$context) {
            return;
        }

        if (!(bool) $context['rule']->enabled) {
            $current = SocialProviderService::query()
                ->find($source->id);

            if (
                !$current ||
                (int) $current->social_service_id !== (int) $service->id ||
                !$context['service'] ||
                !SmartMappingLimits::contains($this->facts->service($context['service']), $quantity)
            ) {
                throw new RuntimeException(
                    'Mapping vừa thay đổi. Vui lòng đặt lại đơn.'
                );
            }

            return;
        }

        $decision = $this->plan($context);
        $selected = $this->selected($context, $decision);

        if (
            !$selected ||
            (int) $selected->id !== (int) $source->id ||
            !$context['service'] ||
            (float) $context['service']->sell_price_per_1000
                !== (float) $service->sell_price_per_1000
        ) {
            throw new RuntimeException(
                'Nguồn hoặc giá dịch vụ vừa thay đổi. Vui lòng thử lại.'
            );
        }


        if (!SmartMappingLimits::contains($this->effectiveLimits($context, $decision), $quantity)) {
            throw new RuntimeException('Số lượng không nằm trong giới hạn dịch vụ.');
        }

        $price = $this->effectivePrice($context, $decision);

        $requiresConfirmation =
            SmartMappingPricing::fromRule($context['rule']) !== null;

        if (
            ($requiresConfirmation && $customerPrice === null) ||
            (
                $customerPrice !== null &&
                abs($price - $customerPrice) > 0.00005
            ) ||
            (
                $expectedSellAmount !== null &&
                abs(round($price * $quantity / 1000, 4) - $expectedSellAmount)
                    > 0.00005
            )
        ) {
            throw new RuntimeException(
                'Giá dịch vụ đã thay đổi. Vui lòng tải lại trang và xác nhận giá mới.'
            );
        }

        $facts = $this->facts->source($selected);

        $cost = round(
            $facts['cost_per_1000'] * $quantity / 1000,
            4
        );

        if (abs($cost - $expectedCost) > 0.0001) {
            throw new RuntimeException(
                'Giá vốn vừa thay đổi. Vui lòng thử lại.'
            );
        }

        $this->record($context, $decision);
    }

    public function setEnabled(
        SocialProviderService $source,
        bool $enabled,
        int $adminId
    ): object {
        if (!$source->social_service_id) {
            throw new DomainException('Server chưa được mapping.');
        }

        return DB::transaction(function () use (
            $source,
            $enabled,
            $adminId
        ) {
            $context = $this->context(
                (int) $source->social_service_id,
                true
            );

            if (
                !$context ||
                (int) $context['rule']->primary_source_id
                    !== (int) $source->id
            ) {
                throw new DomainException(
                    'Chưa có cấu hình dự phòng cho server gốc.'
                );
            }

            $rule = $context['rule'];
            $primary = $context['primary'];
            $backup = $context['backup'];
            $service = $context['service'];
            $provider = $context['provider'];

            if (!$service || !$primary) {
                throw new DomainException(
                    'Mapping gốc không còn tồn tại.'
                );
            }

            if ((bool) $rule->enabled === $enabled) {
                return app(SmartMappingApprovalService::class)
                    ->rule((int) $service->id);
            }

            $pricing = SmartMappingPricing::fromRule($rule);

            if ($enabled) {
                if (
                    !$provider ||
                    $provider->status !== 'active' ||
                    !$provider->auto_sync ||
                    !$backup ||
                    !$primary->is_active ||
                    !$service->is_active ||
                    (
                        $pricing === null &&
                        $backup->social_service_id !== null
                    ) ||
                    (int) $primary->social_service_id
                        !== (int) $service->id ||
                    (int) $primary->social_provider_id
                        !== (int) $provider->id ||
                    (int) $backup->social_provider_id
                        !== (int) $provider->id
                ) {
                    throw new DomainException(
                        'Mapping hoặc provider không còn đủ điều kiện.'
                    );
                }

                $hasOtherMappings = SocialProviderService::query()
                    ->where('social_service_id', $service->id)
                    ->where('id', '!=', $primary->id)
                    ->exists();

                if ($hasOtherMappings) {
                    throw new DomainException(
                        'Dịch vụ đã có mapping khác. Cần kiểm tra lại.'
                    );
                }

                $a = $this->facts->source($primary);
                $b = $this->facts->source($backup);
                $store = $this->facts->service($service);

                if ($pricing !== null) {
                    $store = SmartMappingPricing::backupService(
                        $store,
                        $b,
                        $pricing
                    );

                    if ($store === null) {
                        throw new DomainException(
                            'Server dự phòng hoặc mức lãi đã thay đổi. Hãy duyệt lại.'
                        );
                    }
                }


                $manual = SmartMappingLimits::fromRule($rule);
                if ($manual !== null) {
                    if (!SmartMappingLimits::validConfig($manual)) {
                        throw new DomainException('Snapshot Min/Max không hợp lệ.');
                    }
                    $a = SmartMappingLimits::apply($a, $manual['primary']);
                    $b = SmartMappingLimits::apply($b, $manual['backup']);
                    if (!$a || !$b) {
                        throw new DomainException('Min/Max đã thay đổi. Hãy duyệt lại.');
                    }
                    $store = array_replace($store, $manual['backup']);
                }

                if (
                    $this->policy->fingerprint($a)
                        !== $rule->primary_fingerprint ||
                    !$a['availability_verified'] ||
                    (!$a['limits_verified'] && empty($a['_approved_limits'])) ||
                    !$this->policy->canServe(
                        $b,
                        $store,
                        $rule->backup_fingerprint
                    )
                ) {
                    throw new DomainException(
                        'Thông số hoặc giá vốn đã thay đổi. Hãy phê duyệt lại.'
                    );
                }

                // Link the approved backup without changing
                // the primary mapping, retail price or server ID.
                if ($pricing === null) {
                    $backup->social_service_id = $service->id;
                    $backup->save();
                }

                $rule->enabled = true;

                $decision = $this->plan($context);

                if (!$this->selected($context, $decision)) {
                    throw new DomainException(
                        'Chưa có nguồn đủ điều kiện để bật tự động.'
                    );
                }

                DB::table('social_smart_mapping_rules')
                    ->where('id', $rule->id)
                    ->update([
                        'enabled' => true,
                        'updated_at' => now(),
                    ]);

                $this->record($context, $decision, $adminId);

            } else {
                // Detach only the backup linked by this rule.
                // Keep the source record for historical orders.
                if (
                    $pricing === null &&
                    $backup &&
                    (int) $backup->social_service_id === (int) $service->id &&
                    (int) $backup->social_provider_id ===
                        (int) $rule->social_provider_id
                ) {
                    $backup->social_service_id = null;
                    $backup->save();
                }

                DB::table('social_smart_mapping_rules')
                    ->where('id', $rule->id)
                    ->update([
                        'enabled' => false,
                        'last_selected_source_id' => null,
                        'last_decision' => 'disabled_by_admin',
                        'last_decided_at' => now(),
                        'updated_at' => now(),
                    ]);

                $this->event(
                    $context,
                    'disabled',
                    'disabled_by_admin',
                    null,
                    $adminId
                );
            }

            return app(SmartMappingApprovalService::class)
                ->rule((int) $service->id);
        }, 3);
    }

    private function event(
        array $context,
        string $action,
        string $reason,
        ?SocialProviderService $selected,
        ?int $adminId = null
    ): void {
        $rule = $context['rule'];

        DB::table('social_smart_mapping_events')->insert([
            'rule_id' => $rule->id,
            'social_service_id' => $rule->social_service_id,
            'social_provider_id' => $rule->social_provider_id,
            'from_source_id' => $rule->last_selected_source_id,
            'to_source_id' => $selected?->id,
            'decision' => $action,
            'reason' => $reason,
            'sell_price_per_1000' =>
                $selected &&
                (int) $selected->id === (int) $rule->backup_source_id &&
                SmartMappingPricing::fromRule($rule) !== null
                    ? SmartMappingPricing::fromRule($rule)['backup_sell_price_per_1000']
                    : $context['service']?->sell_price_per_1000,
            'cost_per_1000' => $selected
                ? $this->facts->source($selected)['cost_per_1000']
                : null,
            'admin_id' => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function record(
        array $context,
        array $decision,
        ?int $adminId = null
    ): void {
        $rule = $context['rule'];

        $chosen = $this->selected($context, $decision);

        $label = $decision['action'].':'.$decision['reason'];

        $wasBlocked = str_starts_with(
            (string) $rule->last_decision,
            'blocked:'
        );

        if (
            $chosen &&
            (int) $rule->last_selected_source_id === (int) $chosen->id &&
            !$wasBlocked &&
            $adminId === null
        ) {
            return;
        }

        if (
            !$chosen &&
            $rule->last_decision === $label &&
            $adminId === null
        ) {
            return;
        }

        $this->event(
            $context,
            $decision['action'],
            $decision['reason'],
            $chosen,
            $adminId
        );

        DB::table('social_smart_mapping_rules')
            ->where('id', $rule->id)
            ->update([
                'last_selected_source_id' =>
                    $chosen?->id ?? $rule->last_selected_source_id,
                'last_decision' => $label,
                'last_decided_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function evaluate(int $serviceId): string
    {
        return DB::transaction(function () use ($serviceId) {
            $context = $this->context($serviceId, true);

            if (!$context || !(bool) $context['rule']->enabled) {
                return 'unmanaged';
            }

            $decision = $this->plan($context);

            $this->record($context, $decision);

            return $decision['action'];
        }, 3);
    }
}
