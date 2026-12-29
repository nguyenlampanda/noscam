<?php

namespace App\Services\Social;

use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Models\SocialService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use DomainException;

class SmartMappingApprovalService
{
    public function __construct(
        private SmartMappingService $suggestions,
        private SmartMappingRoutingPolicy $policy,
        private SmartMappingSourceFacts $facts
    ) {}

    public function review(
        SocialProviderService $primary
    ): array {
        $primary->loadMissing(['provider', 'service']);

        if (!$primary->service) {
            return ['data' => [], 'rule' => null];
        }

        $service = $this->facts->service($primary->service);
        $original = $this->facts->source($primary);

        $rule = $this->rule((int) $primary->social_service_id);

        $results = $this->suggestions->suggest($primary, 10);

        $candidates = SocialProviderService::query()
            ->with('provider')
            ->where('social_provider_id', $primary->social_provider_id)
            ->whereIn('id', array_column($results, 'id'))
            ->get()
            ->keyBy('id');

        $otherMappings = SocialProviderService::query()
            ->where('social_service_id', $primary->social_service_id)
            ->where('id', '!=', $primary->id)
            ->exists();

        foreach ($results as &$result) {
            $candidate = $candidates->get($result['id']);

            $result['approval_token'] = null;
            $result['approval_blockers'] = [];
            $result['price_approval_token'] = null;
            $result['price_approval_blockers'] = [];
            $result['manual_limits_token'] = null;
            $result['manual_limits_diagnostics'] = [];
            $result['manual_limits_blockers'] = ['Server chưa đủ điều kiện.'];
            $result['known_min_quantity'] = null;
            $result['known_max_quantity'] = null;

            if (!$candidate) {
                $result['approval_blockers'][] =
                    'Server không còn tồn tại.';
                $result['price_approval_blockers'] =
                    $result['approval_blockers'];
                continue;
            }

            $backup = $this->facts->source($candidate);

            $primaryHash = $this->policy->fingerprint($original);
            $backupHash = $this->policy->fingerprint($backup);

            $blockers = [];

            if (!$service['is_active'] || !$original['is_active']) {
                $blockers[] = 'Dịch vụ hoặc server gốc đã bị admin tắt.';
            }

            if (
                !$original['provider_auto_sync'] ||
                $original['provider_status'] !== 'active'
            ) {
                $blockers[] = 'Provider chưa đủ điều kiện tự đồng bộ.';
            }

            if ($otherMappings) {
                $blockers[] =
                    'Dịch vụ đang có nhiều mapping; cần kiểm tra trước.';
            }

            if ($rule && (bool) $rule->enabled) {
                $blockers[] = 'Đang có cấu hình tự động được bật.';
            }

            $manualBlockers = $blockers;
            if (
                !$primaryHash ||
                !$original['limits_verified'] ||
                !$original['availability_verified']
            ) {
                $blockers[] =
                    'Thông số hoặc trạng thái server gốc chưa được xác minh.';
            }

            if (
                $original['provider_availability'] === 'available'
                && !$this->policy->canServe(
                    $original,
                    $service,
                    $primaryHash
                )
            ) {
                $blockers[] = 'Server gốc chưa đủ điều kiện an toàn.';
            }

            // V2: an existing mapping is not a conflict.
            // The original owner is retained and bound to approval.
            $priceBlockers = $blockers;

            $recommend = SmartMappingPricing::recommend(
                (float) $service['sell_price_per_1000'],
                (float) $original['cost_per_1000'],
                (float) $backup['cost_per_1000']
            );

            $pricedService = $service;

            $pricedService['sell_price_per_1000'] =
                $recommend ?? 0;

            if (
                !$backupHash ||
                !$this->policy->canServe(
                    $backup,
                    $pricedService,
                    $backupHash
                )
            ) {
                $priceBlockers[] =
                    'Chưa xác minh được giá vốn, giới hạn số lượng hoặc trạng thái server dự phòng.';
            }

            if ($recommend === null) {
                $priceBlockers[] =
                    'Không xác định được mức lãi gộp gốc dương.';
            }

            $result['price_approval_blockers'] =
                array_values(array_unique($priceBlockers));

            if ($priceBlockers === []) {
                $result['price_approval_token'] = hash(
                    'sha256',
                    $this->token(
                        $service,
                        $original,
                        $backup,
                        $primaryHash,
                        $backupHash
                    ).'|v2|'.json_encode([
                        'backup_owner' => $candidate->social_service_id,
                        'recommended_sell' => $recommend,
                    ])
                );
            }


            $known = SmartMappingLimits::known($backup);
            $result['known_min_quantity'] = $known['min_quantity'];
            $result['known_max_quantity'] = $known['max_quantity'];
            $limits = SmartMappingLimits::config(
                $service, $original, $backup,
                $known['min_quantity'] ?? 1,
                min($known['max_quantity'] ?? SmartMappingLimits::MAX, SmartMappingLimits::MAX)
            );
            if (!$primaryHash || !$backupHash || !$original['availability_verified'] || !$limits || $recommend === null) {
                $manualBlockers[] = 'Chưa xác minh đủ thông số, trạng thái hoặc giá vốn.';
            } else {
                $aManual = SmartMappingLimits::apply($original, $limits['primary']);
                $bManual = SmartMappingLimits::apply($backup, $limits['backup']);
                if (($original['provider_availability'] === 'available'
                    && !$this->policy->canServe($aManual, $service, $primaryHash))
                    || !$this->policy->canServe($bManual, array_replace($pricedService, $limits['backup']), $backupHash)) {
                    $manualBlockers[] = 'Server chưa đủ điều kiện an toàn về giá hoặc trạng thái.';
                }
            }
            $result['manual_limits_blockers'] = array_values(array_unique($manualBlockers));
            if ($manualBlockers !== []) {
                $diagnostics = [];
                foreach ([['Gốc', $original], ['Dự phòng', $backup]] as [$label, $facts]) {
                    $mustServe = $label === 'Dự phòng' || $facts['provider_availability'] === 'available';
                    if (!$facts['availability_verified']) {
                        $diagnostics[] = $label.': trạng thái chưa xác minh hoặc đồng bộ quá 30 phút.';
                    }
                    if ($mustServe && !$facts['catalog_fresh']) {
                        $diagnostics[] = $label.': dữ liệu server chưa đồng bộ trong 30 phút.';
                    }
                    if ($mustServe && !$facts['price_fresh']) {
                        $diagnostics[] = $label.': giá vốn chưa xác minh trong 15 phút.';
                    }
                    if ($label === 'Dự phòng' && $facts['provider_availability'] !== 'available') {
                        $diagnostics[] = 'Dự phòng: provider chưa xác nhận đang cung cấp.';
                    }
                    if (!$this->policy->fingerprint($facts)) {
                        $diagnostics[] = $label.': thiếu thông tin định danh hoặc hợp đồng server.';
                    }
                    if ($facts['provider_driver'] !== 'vietnamfb' && !$facts['limits_verified']) {
                        $diagnostics[] = $label.': Min/Max của provider chưa được xác minh.';
                    }
                    if (!$facts['is_active']) {
                        $diagnostics[] = $label.': server đã bị tắt.';
                    }
                }
                if (!$limits) {
                    $diagnostics[] = 'Giới hạn Min/Max hiện tại không tương thích hoặc chưa đủ dữ liệu.';
                }
                if ($recommend === null) {
                    $diagnostics[] = 'Chưa xác định được lãi gộp gốc dương.';
                }
                $result['manual_limits_diagnostics'] = array_values(array_unique($diagnostics));
            }
            if ($manualBlockers === []) {
                $result['manual_limits_token'] = hash('sha256',
                    $this->token($service, $original, $backup, $primaryHash, $backupHash)
                    .'|v21|'.json_encode([
                        'backup_owner' => $candidate->social_service_id,
                        'recommended_sell' => $recommend,
                    ])
                );
            }

            // Preserve V1 compatibility for existing clients/tests.
            if ($candidate->social_service_id !== null) {
                $blockers[] = 'Server dự phòng đã được mapping.';
            }

            if (
                !$backupHash ||
                !$this->policy->canServe(
                    $backup,
                    $service,
                    $backupHash
                )
            ) {
                $blockers[] =
                    'Server dự phòng chưa đủ điều kiện về giá, giới hạn hoặc dữ liệu mới.';
            }

            $result['approval_blockers'] = array_values(
                array_unique($blockers)
            );

            if ($blockers === []) {
                $result['approval_token'] = $this->token(
                    $service,
                    $original,
                    $backup,
                    $primaryHash,
                    $backupHash
                );
            }
        }

        unset($result);

        return [
            'data' => $results,
            'rule' => $rule,
        ];
    }

    private function token(
        array $service,
        array $primary,
        array $backup,
        string $primaryHash,
        string $backupHash
    ): string {
        return hash('sha256', json_encode([
            $service,
            $primary['id'],
            $backup['id'],
            $primaryHash,
            $backupHash,
            $primary['cost_per_1000'],
            $backup['cost_per_1000'],
        ], JSON_UNESCAPED_UNICODE));
    }

    public function rule(int $serviceId): ?object
    {
        $rule = DB::table('social_smart_mapping_rules')
            ->where('social_service_id', $serviceId)
            ->first([
                'id',
                'social_service_id',
                'social_provider_id',
                'primary_source_id',
                'backup_source_id',
                'enabled',
                'last_selected_source_id',
                'last_decision',
                'approved_at',
                'backup_snapshot',
            ]);

        if ($rule) {
            $rule->pricing = SmartMappingPricing::fromRule($rule);
            $rule->manual_limits = SmartMappingLimits::fromRule($rule);
            unset($rule->backup_snapshot);
        }

        return $rule;
    }

    public function approve(
        SocialProviderService $source,
        int $backupId,
        string $token,
        int $adminId,
        ?float $backupSell = null,
        ?int $backupMin = null,
        ?int $backupMax = null
    ): object {
        $providerId = (int) $source->social_provider_id;

        $lock = Cache::lock(
            'social-mapped-price-sync-'.$providerId,
            60
        );

        if (!$lock->get()) {
            throw new DomainException(
                'Provider đang đồng bộ. Vui lòng thử lại.'
            );
        }

        try {
            return DB::transaction(function () use (
                $source,
                $backupId,
                $token,
                $adminId,
                $providerId,
                $backupSell,
                $backupMin,
                $backupMax
            ) {
                $provider = SocialProvider::query()
                    ->lockForUpdate()
                    ->findOrFail($providerId);

                $primary = SocialProviderService::query()
                    ->lockForUpdate()
                    ->findOrFail($source->id);

                if (
                    !$primary->social_service_id ||
                    (int) $primary->social_provider_id !== $providerId
                ) {
                    throw new DomainException(
                        'Mapping gốc đã thay đổi.'
                    );
                }

                $service = SocialService::query()
                    ->lockForUpdate()
                    ->findOrFail($primary->social_service_id);

                $primary->setRelation('provider', $provider);
                $primary->setRelation('service', $service);

                $backup = SocialProviderService::query()
                    ->where('social_provider_id', $providerId)
                    ->lockForUpdate()
                    ->find($backupId);

                if (!$backup || $backup->id === $primary->id) {
                    throw new DomainException(
                        'Server dự phòng không hợp lệ.'
                    );
                }

                $backup->setRelation('provider', $provider);

                $existing = DB::table('social_smart_mapping_rules')
                    ->where('social_service_id', $service->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing && (bool) $existing->enabled) {
                    throw new DomainException(
                        'Tắt cấu hình đang hoạt động trước khi thay đổi.'
                    );
                }

                $review = $this->review($primary);

                $selected = collect($review['data'])->first(
                    fn ($row) =>
                        (int) $row['id'] === $backupId
                );

                $manual = $backupMin !== null || $backupMax !== null;
                if ($manual && ($backupSell === null || !SmartMappingLimits::range($backupMin, $backupMax))) {
                    throw new DomainException('Min/Max hoặc giá bán không hợp lệ.');
                }
                $tokenKey = $manual ? 'manual_limits_token'
                    : ($backupSell === null ? 'approval_token' : 'price_approval_token');

                if (
                    !$selected ||
                    empty($selected[$tokenKey]) ||
                    !hash_equals(
                        $selected[$tokenKey],
                        $token
                    )
                ) {
                    throw new DomainException(
                        'Đề xuất đã thay đổi hoặc chưa đủ điều kiện. Hãy tải lại danh sách.'
                    );
                }

                $a = $this->facts->source($primary);
                $b = $this->facts->source($backup);

                $aHash = $this->policy->fingerprint($a);
                $bHash = $this->policy->fingerprint($b);

                if (!$aHash || !$bHash) {
                    throw new DomainException(
                        'Không thể xác minh thông số server.'
                    );
                }

                $backupSnapshot = $this->facts->snapshot($b, $bHash);

                if ($backupSell !== null) {
                    $backupSnapshot['pricing'] =
                        SmartMappingPricing::approved(
                            (float) $service->sell_price_per_1000,
                            (float) $a['cost_per_1000'],
                            (float) $b['cost_per_1000'],
                            $backupSell,
                            $backup->social_service_id === null
                                ? null
                                : (int) $backup->social_service_id
                        );
                }


                if ($manual) {
                    $store = $this->facts->service($service);
                    $limits = SmartMappingLimits::config($store, $a, $b, $backupMin, $backupMax);
                    if (!$limits || !$this->policy->canServe(
                        SmartMappingLimits::apply($b, $limits['backup']),
                        array_replace($store, $limits['backup'], ['sell_price_per_1000' => $backupSell]),
                        $bHash
                    )) {
                        throw new DomainException('Min/Max vượt giới hạn đã biết hoặc server không an toàn.');
                    }
                    $backupSnapshot['manual_limits'] = $limits;
                }

                $values = [
                    'social_service_id' => $service->id,
                    'social_provider_id' => $providerId,
                    'primary_source_id' => $primary->id,
                    'backup_source_id' => $backup->id,

                    'primary_fingerprint' => $aHash,
                    'backup_fingerprint' => $bHash,

                    'primary_snapshot' => json_encode(
                        $this->facts->snapshot($a, $aHash),
                        JSON_UNESCAPED_UNICODE
                    ),

                    'backup_snapshot' => json_encode(
                        $backupSnapshot,
                        JSON_UNESCAPED_UNICODE
                    ),

                    'enabled' => false,
                    'last_selected_source_id' => null,
                    'last_decision' => 'approved_pending_activation',
                    'last_decided_at' => now(),
                    'approved_by' => $adminId,
                    'approved_at' => now(),
                    'updated_at' => now(),
                ];

                if ($existing) {
                    DB::table('social_smart_mapping_rules')
                        ->where('id', $existing->id)
                        ->update($values);

                    $ruleId = $existing->id;
                } else {
                    $ruleId = DB::table('social_smart_mapping_rules')
                        ->insertGetId(array_merge($values, [
                            'created_at' => now(),
                        ]));
                }

                DB::table('social_smart_mapping_events')->insert([
                    'rule_id' => $ruleId,
                    'social_service_id' => $service->id,
                    'social_provider_id' => $providerId,
                    'from_source_id' => $primary->id,
                    'to_source_id' => $backup->id,
                    'decision' => 'approved',
                    'reason' => $manual ? 'admin_approved_manual_limits' : 'admin_approved_draft',
                    'sell_price_per_1000' =>
                        $backupSell ?? $service->sell_price_per_1000,
                    'cost_per_1000' => $b['cost_per_1000'],
                    'admin_id' => $adminId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $this->rule((int) $service->id);
            }, 3);
        } finally {
            $lock->release();
        }
    }
}
