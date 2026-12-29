<?php

namespace App\Services\Social;

use App\Models\SocialProviderService;

class SmartMappingDashboardService
{
    public function __construct(
        private SmartMappingApprovalService $approval,
        private SmartMappingSourceFacts $facts
    ) {}

    public function page(int $page = 1): array
    {
        $sources = SocialProviderService::query()
            ->with(['provider', 'service'])
            ->whereNotNull('social_service_id')
            ->where('is_active', true)
            ->whereHas(
                'service',
                fn ($query) => $query->where('is_active', true)
            )
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('social_smart_mapping_rules as smart_rules')
                    ->whereColumn(
                        'smart_rules.backup_source_id',
                        'social_provider_services.id'
                    )
                    ->whereColumn('smart_rules.social_service_id', 'social_provider_services.social_service_id')
                    ->where('smart_rules.enabled', true);
            })
            ->orderByRaw(
                "CASE WHEN provider_availability = 'unavailable'
                THEN 0 ELSE 1 END"
            )
            ->orderBy('id')
            ->paginate(10, ['*'], 'page', max(1, $page));

        $rows = [];

        foreach ($sources as $source) {
            $rule = $this->approval->rule(
                (int) $source->social_service_id
            );

            $enabled = $rule && (bool) $rule->enabled;

            $review = $enabled
                ? ['data' => []]
                : $this->approval->review($source);

            $suggestions = collect($review['data']);

            $eligible = $suggestions->filter(
                fn ($row) => !empty($row['manual_limits_token'])
            );

            $best = $eligible->first() ?? $suggestions->first();

            $proposal = $best
                ? array_intersect_key($best, array_flip([
                    'id',
                    'provider_service_id',
                    'provider_service_name',
                    'cost_per_1000',
                    'gross_profit_per_1000',
                    'old_gross_profit_per_1000',
                    'suggested_sell_per_1000',
                    'mapped_service_id',
                    'mapped_service_name',
                    'is_shared_mapping',
                    'score',
                    'manual_limits_blockers',
                    'manual_limits_diagnostics',
                ]))
                : null;

            $availability = $source->provider_availability;

            $status = match (true) {
                $enabled => 'enabled',
                $rule !== null => 'approved',
                $availability === 'unavailable' => 'urgent',
                $eligible->isNotEmpty() => 'suggested',
                $suggestions->isNotEmpty() => 'verification',
                default => 'no_candidate',
            };

            $facts = $this->facts->source($source);

            $rows[] = [
                'id' => (int) $source->id,
                'provider_service_id' =>
                    $source->provider_service_id,
                'provider_service_name' =>
                    $source->provider_service_name,
                'provider_availability' => $availability,
                'provider' => [
                    'name' => $source->provider?->name,
                ],
                'service' => [
                    'id' => $source->service->id,
                    'name' => $source->service->name,
                    'description' => $source->service->description,
                    'sell_price_per_1000' =>
                        $source->service->sell_price_per_1000,
                ],
                'cost_price_vnd' => $facts['cost_per_1000'],
                'status' => $status,
                'suggestion_count' => $suggestions->count(),
                'eligible_count' => $eligible->count(),
                'proposal' => $proposal,
                'rule' => $rule,
            ];
        }

        return [
            'data' => $rows,
            'meta' => [
                'total' => $sources->total(),
                'current_page' => $sources->currentPage(),
                'last_page' => $sources->lastPage(),
                'checked_at' => now()->toIso8601String(),
            ],
        ];
    }
}
