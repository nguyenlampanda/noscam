<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PromotionCode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminPromotionCodeController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }

    private function summary(PromotionCode $code): array
    {
        $usage = $code->redemptions()
            ->selectRaw('COUNT(*) as uses')
            ->selectRaw('COUNT(DISTINCT user_id) as customers')
            ->selectRaw('COALESCE(SUM(original_amount), 0) as original_total')
            ->selectRaw('COALESCE(SUM(discount_amount), 0) as discount_total')
            ->selectRaw('COALESCE(SUM(bonus_amount), 0) as bonus_total')
            ->selectRaw('COALESCE(SUM(paid_amount), 0) as paid_total')
            ->first();

        $uses = (int) $usage->uses;

        $remaining = $code->max_total_uses === null
            ? null
            : max(0, $code->max_total_uses - $uses);

        $draft = $code->duration_seconds !== null
            && $code->activated_at === null;

        $status = match (true) {
            $draft => 'disabled',
            now()->gte($code->ends_at) => 'expired',
            !$code->is_enabled => 'disabled',
            now()->lt($code->starts_at) => 'scheduled',
            $remaining === 0 => 'exhausted',
            default => 'active',
        };

        return [
            ...$code->toArray(),
            'status' => $status,
            'uses' => $uses,
            'customers' => (int) $usage->customers,
            'remaining_uses' => $remaining,
            'original_total' => $usage->original_total,
            'discount_total' => $usage->discount_total,
            'bonus_total' => $usage->bonus_total,
            'paid_total' => $usage->paid_total,
            'starts_at_vn' => $code->starts_at
                ->setTimezone('Asia/Ho_Chi_Minh')
                ->format('Y-m-d\TH:i'),
            'ends_at_vn' => $code->ends_at
                ->setTimezone('Asia/Ho_Chi_Minh')
                ->format('Y-m-d\TH:i'),
            'remaining_seconds' => $draft ? null : max(
                0,
                $code->ends_at->timestamp - now()->timestamp
            ),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $items = PromotionCode::query()
            ->latest('id')
            ->paginate(20);

        $items->through(
            fn ($code) => $this->summary($code)
        );

        return response()->json($items);
    }

    private function validated(
        Request $request,
        ?PromotionCode $existing = null
    ): array {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
        ]);

        $unique = Rule::unique('promotion_codes', 'code');

        if ($existing) {
            $unique->ignore($existing->id);
        }

        $durationMode = $existing
            ? $existing->duration_seconds !== null
            : $request->has('duration_seconds');

        $data = $request->validate([
            'code' => [
                'required',
                'string',
                'regex:/^[A-Z0-9_-]{3,64}$/D',
                $unique,
            ],
            'name' => ['nullable', 'string', 'max:150'],
            'duration_seconds' => [
                'nullable', 'integer', 'between:3600,31536000',
            ],
            'scope' => ['required', Rule::in([
                'social', 'digital', 'custom', 'order', 'topup',
            ])],
            'discount_type' => [
                'required', Rule::in(['percent', 'fixed']),
            ],
            'discount_value' => [
                'required', 'numeric', 'gt:0',
                'max:99999999999', 'decimal:0,4',
            ],
            'min_amount' => [
                'required', 'numeric', 'min:0',
                'max:99999999999', 'decimal:0,4',
            ],
            'max_discount' => [
                'nullable', 'numeric', 'gt:0',
                'max:99999999999', 'decimal:0,4',
            ],
            'max_total_uses' => [
                'nullable', 'integer', 'between:1,10000000',
            ],
            'max_uses_per_user' => [
                'required', 'integer', 'between:1,10000000',
            ],
            'audience' => ['required', Rule::in(['all'])],
            'service_ids' => ['nullable', 'array', 'min:1', 'max:500'],
            'service_ids.*' => [
                'integer', 'min:1', 'distinct',
            ],
            'starts_at' => [
                'nullable', 'date_format:Y-m-d\TH:i',
            ],
            'ends_at' => [
                'nullable', 'date_format:Y-m-d\TH:i',
            ],
        ]);

        if (
            $data['discount_type'] === 'percent'
            && (float) $data['discount_value'] >= 100
        ) {
            throw ValidationException::withMessages([
                'discount_value' => 'Phần trăm phải nhỏ hơn 100.',
            ]);
        }

        if (
            isset($data['max_total_uses'])
            && $data['max_uses_per_user'] > $data['max_total_uses']
        ) {
            throw ValidationException::withMessages([
                'max_uses_per_user' => 'Không được vượt tổng lượt.',
            ]);
        }

        $data['service_ids'] = $data['service_ids'] ?? null;

        if ($data['service_ids'] !== null) {
            if ($data['scope'] !== 'social') {
                throw ValidationException::withMessages([
                    'service_ids' => 'Hiện chỉ hỗ trợ chọn dịch vụ Social.',
                ]);
            }

            $ids = array_map('intval', $data['service_ids']);

            if (
                DB::table('social_services')->whereIn('id', $ids)->count()
                !== count($ids)
            ) {
                throw ValidationException::withMessages([
                    'service_ids' => 'Có dịch vụ không tồn tại.',
                ]);
            }

            $data['service_ids'] = $ids;
        }

        $data['name'] = $existing?->name
            ?? ($data['name'] ?? $data['code']);

        if ($durationMode) {
            $duration = $data['duration_seconds']
                ?? $existing?->duration_seconds;

            if (!$duration || $duration % 3600 !== 0) {
                throw ValidationException::withMessages([
                    'duration_seconds' => 'Thời hạn phải tính theo số giờ nguyên.',
                ]);
            }

            if ($existing?->activated_at !== null
                && (int) $duration !== $existing->duration_seconds) {
                throw ValidationException::withMessages([
                    'duration_seconds' => 'Không đổi thời hạn sau khi kích hoạt.',
                ]);
            }

            $data['duration_seconds'] = (int) $duration;

            if ($existing) {
                unset($data['starts_at'], $data['ends_at']);
            } else {
                $now = CarbonImmutable::now('UTC');
                $data['starts_at'] = $now;
                $data['ends_at'] = $now->addSeconds((int) $duration);
            }
        } elseif ($existing) {
            unset(
                $data['starts_at'],
                $data['ends_at'],
                $data['duration_seconds']
            );
        } else {
            $request->validate([
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'ends_at' => [
                    'required', 'date_format:Y-m-d\TH:i',
                    'after:starts_at',
                ],
            ]);

            foreach (['starts_at', 'ends_at'] as $field) {
                $data[$field] = CarbonImmutable::createFromFormat(
                    '!Y-m-d\TH:i',
                    $data[$field],
                    'Asia/Ho_Chi_Minh'
                )->utc();
            }
        }

        $data['max_discount'] = $data['max_discount'] ?? null;
        $data['max_total_uses'] = $data['max_total_uses'] ?? null;

        return $data;
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $code = DB::transaction(function () use ($request) {
            $data = $this->validated($request);

            $autoActivate = $data['scope'] === 'social'
                && isset($data['duration_seconds']);

            if ($autoActivate) {
                $now = CarbonImmutable::now('UTC');

                $data['activated_at'] = $now;
                $data['starts_at'] = $now;
                $data['ends_at'] = $now->addSeconds(
                    $data['duration_seconds']
                );
            }

            $data['is_enabled'] = $autoActivate;

            return PromotionCode::create($data);
        }, 3);

        return response()->json([
            'message' => $code->is_enabled
                ? 'Đã tạo và kích hoạt mã khuyến mãi.'
                : 'Đã tạo mã. Chưa kích hoạt.',
            'data' => $this->summary($code),
        ], 201);
    }

    public function update(
        Request $request,
        int $id
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $code = DB::transaction(function () use ($request, $id) {
            $code = PromotionCode::query()
                ->lockForUpdate()->findOrFail($id);

            $data = $this->validated($request, $code);

            if ($code->is_enabled && $data['scope'] !== 'social') {
                throw ValidationException::withMessages([
                    'scope' => 'Phạm vi này chưa hoàn tất tích hợp thanh toán.',
                ]);
            }

            if (
                $code->redemptions()->exists()
                && (
                    $data['code'] !== $code->code
                    || $data['scope'] !== $code->scope
                )
            ) {
                throw ValidationException::withMessages([
                    'code' => 'Không đổi mã hoặc phạm vi sau khi đã sử dụng.',
                ]);
            }

            $code->update($data);

            return $code->fresh();
        }, 3);

        return response()->json([
            'message' => 'Đã cập nhật mã.',
            'data' => $this->summary($code),
        ]);
    }

    public function toggle(
        Request $request,
        int $id
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'is_enabled' => ['required', 'boolean'],
        ]);

        $code = DB::transaction(function () use ($id, $data) {
            $code = PromotionCode::query()
                ->lockForUpdate()->findOrFail($id);

            if ($data['is_enabled']) {
                $firstActivation = $code->duration_seconds !== null
                    && $code->activated_at === null;

                if (!$firstActivation && now()->gte($code->ends_at)) {
                    throw ValidationException::withMessages([
                        'is_enabled' => 'Mã đã hết hạn.',
                    ]);
                }

                if ($firstActivation) {
                    $now = CarbonImmutable::now('UTC');
                    $data['activated_at'] = $now;
                    $data['starts_at'] = $now;
                    $data['ends_at'] = $now->addSeconds(
                        $code->duration_seconds
                    );
                }

                // Enable only fully integrated payment scopes.
                if ($code->scope !== 'social') {
                    throw ValidationException::withMessages([
                        'scope' => 'Phạm vi này chưa hoàn tất tích hợp thanh toán.',
                    ]);
                }
            }

            $code->update($data);

            return $code->fresh();
        }, 3);

        return response()->json([
            'data' => $this->summary($code),
        ]);
    }

    public function history(
        Request $request,
        int $id
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $code = PromotionCode::findOrFail($id);

        $items = $code->redemptions()
            ->leftJoin(
                'users',
                'users.id',
                '=',
                'promotion_redemptions.user_id'
            )
            ->select([
                'promotion_redemptions.*',
                'users.name as customer_name',
                'users.email as customer_email',
            ])
            ->orderByDesc('promotion_redemptions.id')
            ->paginate(50);

        return response()->json($items);
    }
}
