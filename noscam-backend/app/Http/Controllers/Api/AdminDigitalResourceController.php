<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $rows = DB::table('digital_provider_resources')->where('provider', 'trungtammmo')
            ->when(! empty($data['search']), fn ($query) => $query->where('name', 'like', '%'.$data['search'].'%'))
            ->orderBy('category')->orderBy('name')->orderBy('id')->paginate(30)
            ->through(function ($row) {
                $row->available = (bool) $row->available;
                $row->official_reference = DigitalResourceCatalog::reference($row->name, $row->category);

                return $row;
            });

        return response()->json(['configured' => $provider->configured(), 'resources' => $rows]);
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
