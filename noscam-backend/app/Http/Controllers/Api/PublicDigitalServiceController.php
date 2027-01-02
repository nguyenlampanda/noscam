<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DigitalService;
use App\Services\DigitalResourceCheckout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicDigitalServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = DigitalService::query()
            ->where('is_active', true);

        if (! empty($data['category'])) {
            $query->where('category', $data['category']);
        }

        if (! empty($data['platform'])) {
            $query->where('platform', $data['platform']);
        }

        if (! empty($data['search'])) {
            $search = $data['search'];

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere(
                        'description',
                        'like',
                        "%{$search}%"
                    );
            });
        }

        $services = $query
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'code',
                'category',
                'name',
                'description',
                'pricing_type',
                'price_vnd',
                'platform',
                'requirements',
                'provider_resource_id',
            ]);
        $resources = DB::table('digital_provider_resources')->whereIn('id', $services->pluck('provider_resource_id')->filter())->get()->keyBy('id');

        return response()->json(['data' => $services->map(fn ($service) => $this->publicData($service, $resources->get($service->provider_resource_id)))]);
    }

    public function show(
        DigitalService $digitalService
    ): JsonResponse {
        abort_unless($digitalService->is_active, 404);

        $resource = $digitalService->provider_resource_id ? DB::table('digital_provider_resources')->find($digitalService->provider_resource_id) : null;

        return response()->json(['data' => $this->publicData($digitalService, $resource)]);
    }

    private function publicData(DigitalService $service, ?object $resource): array
    {
        $data = $service->only(['id', 'code', 'category', 'name', 'description', 'pricing_type', 'price_vnd', 'platform', 'requirements']);
        if ($service->provider_resource_id) {
            $data['is_resource'] = true;
            $data['availability'] = $resource && $service->name !== $resource->name ? 'unavailable' : DigitalResourceCheckout::availability($resource);
            $data['requires_email'] = (bool) ($resource->requires_note ?? false);
            $data['price_vnd'] = $resource->sell_vnd ?? null;
            $data['official_vnd'] = $resource->official_vnd ?? null;
        }

        return $data;
    }
}
