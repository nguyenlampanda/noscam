<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Services\Social\SocialProviderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminSocialProviderController extends Controller
{
    public function index(): JsonResponse
    {
        $providers = SocialProvider::query()
            ->where('driver', '!=', 'nganhangsub')
            ->withCount(['services', 'orders'])
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->map(
                fn (SocialProvider $provider) =>
                    $this->serialize($provider)
            );

        return response()->json([
            'data' => $providers,
        ]);
    }

    public function show(
        SocialProvider $provider
    ): JsonResponse {
        $provider->loadCount([
            'services',
            'orders',
        ]);

        return response()->json([
            'data' =>
                $this->serialize($provider),
        ]);
    }

    public function update(
        Request $request,
        SocialProvider $provider
    ): JsonResponse {
        if (
            $provider->driver === 'bufflikenhanh_v2'
            && (
                $request->input('status') === 'active'
                || $request->boolean('auto_sync')
            )
        ) {
            return response()->json([
                'message' => 'BuffLikeNhanh V2 đang thử nghiệm, chưa được bật provider hoặc tự đồng bộ.',
            ], 422);
        }

        $data = $request->validate([
            'name' => [
                'sometimes',
                'string',
                'max:255',
            ],

            'api_url' => [
                'sometimes',
                'url',
                'max:1000',
            ],

            'api_key' => [
                'nullable',
                'string',
                'max:10000',
            ],

            'status' => [
                'sometimes',
                'in:active,inactive,error',
            ],

            'priority' => [
                'sometimes',
                'integer',
                'min:0',
                'max:100000',
            ],

            'auto_sync' => [
                'sometimes',
                'boolean',
            ],

            'exchange_rate_to_vnd' => [
                'sometimes',
                'numeric',
                'gt:0',
                'max:1000000000',
            ],

            'price_multiplier' => [
                'sometimes',
                'numeric',
                'gt:0',
                'max:1000000',
            ],

            'settings' => [
                'sometimes',
                'nullable',
                'array',
            ],

            'settings.username' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        if (
            array_key_exists(
                'api_key',
                $data
            )
            && blank($data['api_key'])
        ) {
            unset($data['api_key']);
        }

        if (
            array_key_exists(
                'settings',
                $data
            )
        ) {
            $data['settings'] = array_merge(
                $provider->settings ?? [],
                $data['settings'] ?? []
            );
        }

        $provider->update($data);

        $provider->loadCount([
            'services',
            'orders',
        ]);

        return response()->json([
            'message' =>
                'Đã cập nhật nhà cung cấp.',

            'data' =>
                $this->serialize($provider),
        ]);
    }

    public function test(
        SocialProvider $provider,
        SocialProviderManager $manager
    ): JsonResponse {
        if (empty($provider->api_key)) {
            return response()->json([
                'message' =>
                    'Nhà cung cấp chưa có API key.',
            ], 422);
        }

        try {
            $result =
                $manager
                    ->make($provider)
                    ->balance();

            $balance =
                $this->extractBalance(
                    $result
                );

            $currency = strtoupper(
                (string) (
                    data_get(
                        $result,
                        'currency'
                    )
                    ?? data_get(
                        $result,
                        'data.currency'
                    )
                    ?? $provider->currency
                    ?? 'VND'
                )
            );

            $provider->update([
                'balance' =>
                    $balance
                    ?? $provider->balance,

                'currency' =>
                    $currency,

                'status' =>
                    in_array($provider->driver, ['vietnamfb_v2', 'bufflikenhanh_v2'], true)
                        ? $provider->status
                        : 'active',

                'last_checked_at' =>
                    now(),

                'last_error' =>
                    null,
            ]);

            return response()->json([
                'message' =>
                    'Kết nối API thành công.',

                'data' => [
                    'balance' =>
                        $balance,

                    'currency' =>
                        $currency,

                    'balance_vnd' =>
                        $balance !== null
                            ? $balance
                                * (float) (
                                    $this->balanceExchangeRate($provider)
                                )
                            : null,
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning(
                'Social provider test failed',
                [
                    'provider_id' =>
                        $provider->id,

                    'driver' =>
                        $provider->driver,

                    'error' =>
                        $e->getMessage(),
                ]
            );

            $provider->update([
                'status' =>
                    in_array($provider->driver, ['vietnamfb_v2', 'bufflikenhanh_v2'], true)
                        ? $provider->status
                        : 'error',

                'last_checked_at' =>
                    now(),

                'last_error' =>
                    $e->getMessage(),
            ]);

            return response()->json([
                'message' =>
                    'Không thể kết nối API.',

                'error' =>
                    $e->getMessage(),
            ], 422);
        }
    }


    public function refreshBalance(
        SocialProvider $provider,
        \App\Services\Social\ProviderWalletBalanceService $service
    ): JsonResponse {
        if ($provider->status !== 'active') {
            return response()->json([
                'message' => 'Nhà cung cấp không hoạt động.',
            ], 422);
        }

        $results = $service->sync((int) $provider->id);

        if (empty($results)) {
            return response()->json([
                'message' => 'Ví đang được đồng bộ. Vui lòng thử lại.',
            ], 409);
        }

        $result = reset($results);

        if (!$result['success']) {
            return response()->json([
                'message' => 'Không thể cập nhật số dư API.',
            ], 422);
        }

        $provider->refresh();

        return response()->json([
            'message' => 'Đã cập nhật số dư API.',
            'data' => [
                'balance' => $provider->wallet_balance_vnd,
                'currency' => 'VND',
                'balance_vnd' => $provider->wallet_balance_vnd,
                'wallet_balance_vnd' => $provider->wallet_balance_vnd,
                'wallet_group' => $provider->wallet_group,
                'wallet_checked_at' => $provider->wallet_checked_at,
                'last_checked_at' => $provider->wallet_checked_at,
            ],
        ]);
    }

    public function sync(
        SocialProvider $provider,
        SocialProviderManager $manager
    ): JsonResponse {
        if (empty($provider->api_key)) {
            return response()->json([
                'message' =>
                    'Nhà cung cấp chưa có API key.',
            ], 422);
        }

        $priceSyncLock = \Illuminate\Support\Facades\Cache::lock(
            'social-mapped-price-sync-'.$provider->id,
            600
        );

        if (!$priceSyncLock->get()) {
            return response()->json([
                'message' => 'Dịch vụ đang được đồng bộ. Vui lòng thử lại.',
            ], 409);
        }

        try {
            // Invalidate previous verification before fetching prices.
            SocialProviderService::query()
                ->where('social_provider_id', $provider->id)
                ->update(['price_checked_at' => null]);

            $result =
                $manager
                    ->make($provider)
                    ->services();

            $services =
                $this->normalizeServices(
                    $result
                );

            if (empty($services)) {
                throw new \RuntimeException(
                    'API không trả về danh sách dịch vụ.'
                );
            }

            $serviceIdCounts = [];

            foreach ($services as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $id = (string) (
                    $item['service'] ?? $item['id'] ?? ''
                );

                if ($id !== '') {
                    $serviceIdCounts[$id] =
                        ($serviceIdCounts[$id] ?? 0) + 1;
                }
            }

            $services = array_values(array_filter(
                $services,
                function ($item) use ($serviceIdCounts) {
                    if (!is_array($item)) {
                        return false;
                    }

                    $id = (string) (
                        $item['service'] ?? $item['id'] ?? ''
                    );

                    return $id !== ''
                        && ($serviceIdCounts[$id] ?? 0) === 1;
                }
            ));

            $syncedIds = [];

            DB::transaction(
                function () use (
                    $provider,
                    $services,
                    &$syncedIds
                ) {
                    foreach (
                        $services as $item
                    ) {
                        $providerServiceId =
                            (string) (
                                $item['service']
                                ?? $item['id']
                                ?? ''
                            );

                        if (
                            $providerServiceId === ''
                        ) {
                            continue;
                        }

                        $name =
                            (string) (
                                $item['name']
                                ?? $item[
                                    'service_name'
                                ]
                                ?? (
                                    'Service '
                                    .$providerServiceId
                                )
                            );

                        $rate =
                            $item['rate']
                            ?? 0;

                        if (
                            !is_numeric($rate)
                            || !is_finite((float) $rate)
                            || (float) $rate <= 0
                            || (float) $rate > 99999999999
                        ) {
                            continue;
                        }

                        $min =
                            $item['min']
                            ?? 1;

                        $max =
                            $item['max']
                            ?? 1;

                        if ($provider->driver === 'vietnamfb_v2') {
                            if (
                                !is_numeric($rate)
                                || (float) $rate <= 0
                                || !is_numeric($min)
                                || !is_numeric($max)
                                || (int) $min < 1
                                || (int) $max < (int) $min
                            ) {
                                continue;
                            }
                        }

                        if ($provider->driver === 'bufflikenhanh_v2') {
                            if (
                                !is_numeric($rate)
                                || !is_finite((float) $rate)
                                || (float) $rate <= 0
                                || (float) $rate > 99999999999
                                || !is_numeric($min)
                                || !is_numeric($max)
                                || !is_finite((float) $min)
                                || !is_finite((float) $max)
                                || (float) $min < 1
                                || (float) $max < (float) $min
                                || (float) $max > 4294967295
                                || floor((float) $min) != (float) $min
                                || floor((float) $max) != (float) $max
                            ) {
                                continue;
                            }
                        }


                        $providerActive =
                            array_key_exists(
                                'provider_active',
                                $item
                            )
                                ? (bool) $item[
                                    'provider_active'
                                ]
                                : (
                                    array_key_exists(
                                        'is_active',
                                        $item
                                    )
                                        ? (bool) $item[
                                            'is_active'
                                        ]
                                        : true
                                );

                        $record =
                            SocialProviderService::
                                updateOrCreate(
                                    [
                                        'social_provider_id' =>
                                            $provider->id,

                                        'provider_service_id' =>
                                            $providerServiceId,
                                    ],
                                    [
                                        'provider_service_name' =>
                                            $name,

                                        'cost_price_per_1000' =>
                                            $provider->driver === 'bufflikenhanh_v2'
                                                ? round((float) $rate , 5)
                                                : (
                                                    $provider->driver === 'vietnamfb_v2'
                                                        ? round((float) $rate * 26000, 5)
                                                        : $rate
                                                ),

                                        'min_quantity' =>
                                            max(
                                                1,
                                                (int) $min
                                            ),

                                        'max_quantity' =>
                                            max(
                                                1,
                                                (int) $max
                                            ),

                                        'priority' =>
                                            100,

                                        'provider_availability' =>
                                            $providerActive
                                                ? 'available'
                                                : 'unavailable',

                                        'provider_data' =>
                                            $item,

                                        'last_synced_at' =>
                                            now(),
                                    ]
                                );

                        if (
                            $providerActive
                            && is_numeric($record->cost_price_per_1000)
                            && is_finite((float) $record->cost_price_per_1000)
                            && (float) $record->cost_price_per_1000 > 0
                        ) {
                            $record->price_checked_at = now();
                            $record->save();
                        } else {
                            $record->price_checked_at = null;
                            $record->save();
                        }

                        $syncedIds[] =
                            $record->id;
                    }


                    if (
                        $provider->driver === 'bufflikenhanh_v2'
                        && empty($syncedIds)
                    ) {
                        throw new \RuntimeException(
                            'Không có dịch vụ BuffLikeNhanh hợp lệ để đồng bộ.'
                        );
                    }

                    SocialProviderService::query()
                        ->where(
                            'social_provider_id',
                            $provider->id
                        )
                        ->when(
                            !empty($syncedIds),
                            fn ($q) =>
                                $q->whereNotIn(
                                    'id',
                                    $syncedIds
                                )
                        )
                        ->update([
                            'provider_availability' =>
                                'unavailable',
                            'price_checked_at' => null,
                        ]);
                }
            );

            $provider->update([
                'last_synced_at' =>
                    now(),

                'last_error' =>
                    null,
            ]);

            return response()->json([
                'message' =>
                    'Đồng bộ dịch vụ thành công.',

                'data' => [
                    'synced' =>
                        count($syncedIds),
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning(
                'Social provider sync failed',
                [
                    'provider_id' =>
                        $provider->id,

                    'driver' =>
                        $provider->driver,

                    'error' =>
                        $e->getMessage(),
                ]
            );

            $provider->update([
                'last_error' =>
                    $e->getMessage(),
            ]);

            return response()->json([
                'message' =>
                    'Không thể đồng bộ dịch vụ.',

                'error' =>
                    $e->getMessage(),
            ], 422);
        } finally {
            $priceSyncLock->release();
        }
    }

    private function normalizeServices(
        array $result
    ): array {
        return \App\Services\Social\ProviderMappedPriceSyncService::normalizeServices(
            $result
        );
    }

    private function balanceExchangeRate(
        SocialProvider $provider
    ): float {
        return $provider->driver === 'vietnamfb_v2'
            ? 26000.0
            : (float) ($provider->exchange_rate_to_vnd ?: 1);
    }

    private function extractBalance(
        array $response
    ): ?float {
        foreach (
            [
                'balance',
                'data.balance',
                'data.user.balance',
                'money',
            ] as $path
        ) {
            $value =
                data_get(
                    $response,
                    $path
                );

            if (
                $value !== null
                && is_numeric($value)
            ) {
                return (float) $value;
            }
        }

        return null;
    }

    private function serialize(
        SocialProvider $provider
    ): array {
        $balance =
            (float) (
                $provider->balance
                ?? 0
            );

        $exchangeRate =
            (float) (
                $this->balanceExchangeRate($provider)
            );

        return [
            'id' =>
                $provider->id,

            'name' =>
                $provider->name,

            'slug' =>
                $provider->slug,

            'driver' =>
                $provider->driver,

            'api_url' =>
                $provider->api_url,

            'has_api_key' =>
                !empty(
                    $provider->api_key
                ),

            'api_key' =>
                null,

            'status' =>
                $provider->status,

            'balance' =>
                $provider->balance,

            'currency' =>
                $provider->currency,

            'exchange_rate_to_vnd' =>
                $provider
                    ->exchange_rate_to_vnd,

            'price_multiplier' =>
                $provider
                    ->price_multiplier,

            'balance_vnd' =>
                $provider->wallet_balance_vnd,

            'wallet_balance_vnd' =>
                $provider->wallet_balance_vnd,

            'wallet_checked_at' =>
                $provider->wallet_checked_at,

            'wallet_group' =>
                $provider->wallet_group,

            'wallet_error' =>
                $provider->wallet_error,

            'priority' =>
                $provider->priority,

            'auto_sync' =>
                $provider->auto_sync,

            'settings' =>
                $provider->settings,

            'last_checked_at' =>
                $provider
                    ->last_checked_at,

            'last_synced_at' =>
                $provider
                    ->last_synced_at,

            'last_error' =>
                $provider->last_error,

            'services_count' =>
                $provider
                    ->services_count
                ?? 0,

            'orders_count' =>
                $provider
                    ->orders_count
                ?? 0,
        ];
    }
}
