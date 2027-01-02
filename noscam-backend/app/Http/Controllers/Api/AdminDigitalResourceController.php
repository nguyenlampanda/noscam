<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DigitalService;
use App\Models\DigitalOrder;
use App\Models\DigitalResourceCredential;
use App\Services\DigitalOfficialPricing;
use App\Services\DigitalResourceCatalog;
use App\Services\DigitalResourceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminDigitalResourceController extends Controller
{
    private function keyChangeAllowed(): bool
    {
        // Never switch source accounts while real orders could still be submitted or reconciled.
        return ! config('services.trungtammmo_resources.purchases_enabled', false)
            && ! DigitalOrder::whereNotNull('provider_resource_id')->where('status', 'processing')->exists();
    }

    public function configuration(Request $request, DigitalResourceProvider $provider): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $catalog = DB::table('digital_provider_resources')->where('provider', 'trungtammmo');

        return response()->json([
            'configured' => $provider->configured(),
            'purchases_enabled' => (bool) config('services.trungtammmo_resources.purchases_enabled', false),
            'can_change_key' => $this->keyChangeAllowed(),
            'total' => (clone $catalog)->count(),
            'synced_at' => (clone $catalog)->max('synced_at'),
            'orders' => DigitalOrder::whereNotNull('provider_resource_id')->count(),
        ])->header('Cache-Control', 'no-store');
    }

    public function saveConfiguration(Request $request, DigitalResourceProvider $provider): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        abort_unless($this->keyChangeAllowed(), 409, 'Cần tắt mua tự động và xử lý hết đơn đang chờ trước khi thay API Key.');
        $data = $request->validate(['api_key' => ['required', 'string', 'max:512', 'regex:/^[A-Za-z0-9_.:-]+$/D']]);
        try {
            $result = $provider->testKey($data['api_key']);
            $balance = filter_var($result['balance'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($balance === false || ($result['currency'] ?? null) !== 'VND') {
                return response()->json(['message' => 'Không xác minh được số dư nguồn. Chưa lưu API Key.'], 422);
            }
        } catch (RuntimeException) {
            return response()->json(['message' => 'Không xác minh được API Key. Chưa thay đổi cấu hình.'], 422);
        }
        DB::transaction(function () use ($data) {
            $credential = DigitalResourceCredential::whereKey(1)->lockForUpdate()->firstOrFail();
            abort_unless($this->keyChangeAllowed(), 409, 'Không thể đổi API Key khi đang mua hoặc xử lý đơn.');
            $credential->forceFill(['api_key' => $data['api_key']])->save();
        });

        return response()->json(['configured' => true, 'balance' => $balance, 'currency' => 'VND', 'message' => 'Đã xác minh và lưu API Key.'])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request, DigitalResourceProvider $provider): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'], 'category' => ['nullable', 'string', 'max:100'], 'availability' => ['nullable', 'in:available,unavailable']]);
        $rows = DB::table('digital_provider_resources')->where('provider', 'trungtammmo')
            ->when(! empty($data['search']), fn ($query) => $query->where(function ($inner) use ($data) {
                $inner->where('name', 'like', '%'.$data['search'].'%')->orWhere('product_id', 'like', '%'.$data['search'].'%');
            }))
            ->when(! empty($data['category']), fn ($query) => $query->where('category', $data['category']))
            ->when(! empty($data['availability']), fn ($query) => $query->where('available', $data['availability'] === 'available'))
            ->orderBy('category')->orderBy('name')->orderBy('id')->paginate(30)
            ->through(function ($row) {
                $row->available = (bool) $row->available;
                $row->official_reference = DigitalResourceCatalog::reference($row->name, $row->category);
                $row->review_reason = DigitalOfficialPricing::reviewReason($row->name);
                $row->published = DigitalService::where('provider_resource_id', $row->id)->where('is_active', true)->exists();

                return $row;
            });

        $catalog = DB::table('digital_provider_resources')->where('provider', 'trungtammmo');

        return response()->json([
            'configured' => $provider->configured(),
            'resources' => $rows,
            'categories' => (clone $catalog)->select('category')->distinct()->orderBy('category')->pluck('category'),
            'summary' => [
                'total' => (clone $catalog)->count(),
                'available' => (clone $catalog)->where('available', true)->count(),
                'synced_at' => (clone $catalog)->max('synced_at'),
            ],
        ]);
    }

    public function balance(Request $request, DigitalResourceProvider $provider): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        try {
            $result = $provider->balance();
            $value = filter_var($result['balance'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($value === false || ($result['currency'] ?? null) !== 'VND') {
                return response()->json(['message' => 'Số dư nguồn không hợp lệ.'], 422);
            }

            return response()->json(['balance' => $value, 'currency' => 'VND']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function sync(Request $request, DigitalResourceCatalog $catalog): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        try {
            return response()->json(['synced' => $catalog->sync()]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function pricing(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $data = $request->validate([
            'sell_vnd' => ['nullable', 'integer', 'min:1', 'max:1000000000000'],
            'official_vnd' => ['nullable', 'integer', 'min:1', 'max:1000000000000'],
            'official_url' => ['nullable', 'required_with:official_vnd', 'url:https', 'max:1000'],
            'official_plan' => ['nullable', 'required_with:official_vnd', 'string', 'max:255'],
            'official_confirmed' => ['required_with:official_vnd', 'accepted'],
        ]);
        DB::transaction(function () use ($data, $id) {
            $query = DB::table('digital_provider_resources')->where('provider', 'trungtammmo')->where('id', $id);
            abort_unless($query->lockForUpdate()->first(), 404);
            $query->update([
                'sell_vnd' => $data['sell_vnd'] ?? null,
                'official_vnd' => $data['official_vnd'] ?? null,
                'official_url' => empty($data['official_vnd']) ? null : $data['official_url'],
                'official_plan' => empty($data['official_vnd']) ? null : $data['official_plan'],
                'official_checked_at' => empty($data['official_vnd']) ? null : now(),
                'updated_at' => now(),
            ]);
            DigitalService::where('provider_resource_id', $id)->update(['price_vnd' => $data['sell_vnd'] ?? null]);
        }, 3);

        return response()->json(['message' => 'Đã lưu giá.']);
    }

    public function publication(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $data = $request->validate([
            'published' => ['required', 'boolean'],
            'resale_authorized' => ['sometimes', 'accepted'],
        ]);
        abort_if($data['published'] && ! $request->boolean('resale_authorized'), 422, 'Cần xác nhận quyền phân phối.');
        DB::transaction(function () use ($id, $data) {
            $row = DB::table('digital_provider_resources')->where('provider', 'trungtammmo')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $service = DigitalService::where('provider_resource_id', $id)->lockForUpdate()->first();
            if (! $data['published']) {
                $service?->update(['is_active' => false]);

                return;
            }
            abort_if(DigitalOfficialPricing::reviewReason($row->name), 422, 'Sản phẩm cần xác minh quyền phân phối riêng.');
            abort_unless($row->sell_vnd && $row->sell_vnd >= $row->cost_vnd, 422, 'Cần giá bán hợp lệ, không thấp hơn giá nhập.');
            $service ??= new DigitalService;
            $service->forceFill([
                'provider_resource_id' => $id, 'code' => 'RESOURCE-'.$id, 'category' => $row->category,
                'name' => $row->name, 'platform' => 'resource', 'pricing_type' => 'fixed',
                'price_vnd' => $row->sell_vnd, 'requirements' => [], 'is_active' => true,
            ])->save();
        }, 3);

        return response()->json(['message' => $data['published'] ? 'Đã hiển thị sản phẩm, kể cả khi hết hàng.' : 'Đã ẩn sản phẩm.']);
    }
}
