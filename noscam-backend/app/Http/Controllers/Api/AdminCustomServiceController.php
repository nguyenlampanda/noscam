<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminCustomServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => 'sometimes|in:sms,news',
        ]);

        $services = CustomService::query()
            ->when(
                isset($data['platform']),
                fn ($query) => $query->where(
                    'platform',
                    $data['platform']
                )
            )
            ->withCount('orders')
            ->orderBy('platform')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $services,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedData($request);

        $data['code'] = strtoupper($data['platform'])
            .'-'.Str::upper(Str::random(16));

        $service = CustomService::create($data);

        return response()->json([
            'message' => 'Thêm dịch vụ thành công.',
            'data' => $service,
        ], 201);
    }

    public function update(
        Request $request,
        CustomService $customService
    ): JsonResponse {
        $data = $this->validatedData($request);

        $service = DB::transaction(function () use (
            $customService,
            $data
        ) {
            $locked = CustomService::query()
                ->lockForUpdate()
                ->findOrFail($customService->id);

            if ($locked->platform !== $data['platform']) {
                throw ValidationException::withMessages([
                    'platform' => [
                        'Không thể đổi nhóm của dịch vụ đã tạo.'
                    ],
                ]);
            }

            $locked->update($data);

            return $locked->fresh();
        }, 3);

        return response()->json([
            'message' => 'Cập nhật dịch vụ thành công.',
            'data' => $service,
        ]);
    }

    public function destroy(
        CustomService $customService
    ): JsonResponse {
        DB::transaction(function () use ($customService) {
            $locked = CustomService::query()
                ->lockForUpdate()
                ->findOrFail($customService->id);

            $locked->update([
                'is_active' => false,
            ]);

            $locked->delete();
        }, 3);

        return response()->json([
            'message' => 'Đã xóa dịch vụ.',
        ]);
    }

    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'platform' => 'required|in:sms,news',
            'name' => 'required|string|max:255',
            'website_domain' => 'required_if:platform,news|nullable|string|max:253',
            'description' => 'nullable|string|max:20000',

            'cost_price' => [
                'required',
                'numeric',
                'decimal:0,4',
                'min:0',
                'max:1000000000',
            ],

            'sell_price' => [
                'required',
                'numeric',
                'decimal:0,4',
                'gt:0',
                'max:1000000000',
            ],

            'min_quantity' => [
                'required_if:platform,sms',
                'nullable',
                'integer',
                'min:1',
                'max:10000',
            ],

            'max_quantity' => [
                'required_if:platform,sms',
                'nullable',
                'integer',
                'min:1',
                'max:10000',
            ],

            'is_active' => 'required|boolean',
            'sort_order' => 'sometimes|integer|min:0|max:100000',
        ]);

        $data['name'] = trim($data['name']);

        if ($data['name'] === '') {
            throw ValidationException::withMessages([
                'name' => ['Tên dịch vụ không được để trống.'],
            ]);
        }

        if ($data['platform'] === 'news') {
            $domain = strtolower(trim($data['website_domain'] ?? ''));
            $domain = preg_replace('#^https?://#i', '', $domain);
            $domain = rtrim($domain, '/');

            if (
                !filter_var(
                    $domain,
                    FILTER_VALIDATE_DOMAIN,
                    FILTER_FLAG_HOSTNAME
                ) ||
                !str_contains($domain, '.') ||
                filter_var($domain, FILTER_VALIDATE_IP) ||
                !preg_match('/\.[a-z]{2,63}$/i', $domain)
            ) {
                throw ValidationException::withMessages([
                    'website_domain' => [
                        'Tên miền không hợp lệ. Ví dụ: abc.vn'
                    ],
                ]);
            }

            $data['website_domain'] = $domain;
            $data['min_quantity'] = 1;
            $data['max_quantity'] = 1;
        } else {
            $data['website_domain'] = null;
        }

        if ($data['max_quantity'] < $data['min_quantity']) {
            throw ValidationException::withMessages([
                'max_quantity' => [
                    'Số lượng tối đa phải lớn hơn hoặc bằng tối thiểu.'
                ],
            ]);
        }

        if ((float) $data['sell_price'] < (float) $data['cost_price']) {
            throw ValidationException::withMessages([
                'sell_price' => [
                    'Giá bán không được thấp hơn giá vốn.'
                ],
            ]);
        }

        $data['sort_order'] = $data['sort_order'] ?? 0;

        return $data;
    }
}
