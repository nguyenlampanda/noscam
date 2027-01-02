<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DigitalOfficialPricing;
use App\Services\DigitalResourceCatalog;
use App\Services\DigitalResourceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminDigitalResourceController extends Controller
{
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
        $query = DB::table('digital_provider_resources')->where('provider', 'trungtammmo')->where('id', $id);
        abort_unless($query->exists(), 404);
        $query->update([
            'sell_vnd' => $data['sell_vnd'] ?? null,
            'official_vnd' => $data['official_vnd'] ?? null,
            'official_url' => empty($data['official_vnd']) ? null : $data['official_url'],
            'official_plan' => empty($data['official_vnd']) ? null : $data['official_plan'],
            'official_checked_at' => empty($data['official_vnd']) ? null : now(),
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Đã lưu giá nội bộ.']);
    }
}
