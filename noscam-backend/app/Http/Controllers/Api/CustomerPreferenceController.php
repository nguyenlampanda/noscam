<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerPreferenceController extends Controller
{
    private function customerId(Request $request): int
    {
        $user = $request->user();

        abort_unless($user && $user->role === 'user', 403);

        return (int) $user->id;
    }

    private function response(array $data = []): JsonResponse
    {
        return response()->json([
            'data' => $data,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function lockCustomer(int $userId): void
    {
        DB::table('users')
            ->where('id', $userId)
            ->lockForUpdate()
            ->first();
    }

    private function requireService(int $serviceId): void
    {
        $exists = DB::table('social_services')
            ->where('id', $serviceId)
            ->where('is_active', true)
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([
                'service_id' => ['Dịch vụ hiện không khả dụng.'],
            ]);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $userId = $this->customerId($request);

        $favorites = DB::table('customer_favorite_services as f')
            ->join('social_services as s', 's.id', '=', 'f.social_service_id')
            ->where('f.user_id', $userId)
            ->orderByDesc('f.id')
            ->limit(50)
            ->get([
                's.id',
                's.name',
                's.platform',
                's.category',
                's.is_active',
            ]);

        $recent = DB::table('customer_recent_services as r')
            ->join('social_services as s', 's.id', '=', 'r.social_service_id')
            ->where('r.user_id', $userId)
            ->where('s.is_active', true)
            ->orderByDesc('r.viewed_at')
            ->orderByDesc('r.id')
            ->limit(20)
            ->get([
                's.id',
                's.name',
                's.platform',
                's.category',
                'r.viewed_at',
            ]);

        $links = DB::table('customer_saved_links')
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit(30)
            ->get([
                'id',
                'label',
                'platform',
                'target',
            ]);

        return $this->response([
            'favorites' => $favorites,
            'recent_services' => $recent,
            'saved_links' => $links,
        ]);
    }

    public function favorite(
        Request $request,
        int $serviceId
    ): JsonResponse {
        $userId = $this->customerId($request);

        DB::transaction(function () use ($userId, $serviceId) {
            $this->lockCustomer($userId);

            $query = DB::table('customer_favorite_services')
                ->where('user_id', $userId);

            if ((clone $query)
                ->where('social_service_id', $serviceId)
                ->exists()) {
                return;
            }

            $this->requireService($serviceId);

            if ($query->count() >= 50) {
                throw ValidationException::withMessages([
                    'service_id' => [
                        'Bạn chỉ có thể lưu tối đa 50 dịch vụ yêu thích.',
                    ],
                ]);
            }

            DB::table('customer_favorite_services')->insert([
                'user_id' => $userId,
                'social_service_id' => $serviceId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);

        return $this->response(['favorited' => true]);
    }

    public function unfavorite(
        Request $request,
        int $serviceId
    ): JsonResponse {
        $userId = $this->customerId($request);

        DB::transaction(function () use ($userId, $serviceId) {
            $this->lockCustomer($userId);

            DB::table('customer_favorite_services')
                ->where('user_id', $userId)
                ->where('social_service_id', $serviceId)
                ->delete();
        }, 3);

        return $this->response(['favorited' => false]);
    }

    public function saveLink(Request $request): JsonResponse
    {
        $userId = $this->customerId($request);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'max:50'],
            'target' => ['required', 'string', 'max:2000'],
        ]);

        $label = trim($data['label']);
        $target = trim($data['target']);
        $platform = strtolower(trim($data['platform'] ?? ''));

        if ($label === '' || $target === '') {
            throw ValidationException::withMessages([
                'target' => ['Vui lòng nhập tên và link cần lưu.'],
            ]);
        }

        // Only store HTTP(S) links or simple account identifiers.
        $validUrl = filter_var($target, FILTER_VALIDATE_URL)
            && in_array(
                strtolower((string) parse_url($target, PHP_URL_SCHEME)),
                ['http', 'https'],
                true
            )
            && parse_url($target, PHP_URL_USER) === null
            && parse_url($target, PHP_URL_PASS) === null;

        $validIdentifier = preg_match(
            '/^@?[a-zA-Z0-9._-]{1,100}$/D',
            $target
        ) === 1;

        if (!$validUrl && !$validIdentifier) {
            throw ValidationException::withMessages([
                'target' => ['Link hoặc tên tài khoản không hợp lệ.'],
            ]);
        }

        $id = DB::transaction(function () use (
            $userId, $label, $target, $platform
        ) {
            $this->lockCustomer($userId);

            $query = DB::table('customer_saved_links')
                ->where('user_id', $userId);

            $existing = (clone $query)
                ->where('platform', $platform ?: null)
                ->get(['id', 'target'])
                ->first(fn ($row) => $row->target === $target);

            if ($existing) {
                return (int) $existing->id;
            }

            if ($query->count() >= 30) {
                throw ValidationException::withMessages([
                    'target' => [
                        'Bạn chỉ có thể lưu tối đa 30 link.',
                    ],
                ]);
            }

            return DB::table('customer_saved_links')->insertGetId([
                'user_id' => $userId,
                'label' => $label,
                'platform' => $platform ?: null,
                'target' => $target,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);

        return $this->response(['id' => (int) $id]);
    }

    public function deleteLink(
        Request $request,
        int $linkId
    ): JsonResponse {
        $userId = $this->customerId($request);

        DB::transaction(function () use ($userId, $linkId) {
            $this->lockCustomer($userId);

            $deleted = DB::table('customer_saved_links')
                ->where('user_id', $userId)
                ->where('id', $linkId)
                ->delete();

            abort_unless($deleted, 404);
        }, 3);

        return $this->response(['deleted' => true]);
    }

    public function recent(
        Request $request,
        int $serviceId
    ): JsonResponse {
        $userId = $this->customerId($request);

        DB::transaction(function () use ($userId, $serviceId) {
            $this->lockCustomer($userId);
            $this->requireService($serviceId);

            DB::table('customer_recent_services')->updateOrInsert([
                'user_id' => $userId,
                'social_service_id' => $serviceId,
            ], [
                'viewed_at' => now()->format('Y-m-d H:i:s.u'),
            ]);

            $keep = DB::table('customer_recent_services')
                ->where('user_id', $userId)
                ->orderByDesc('viewed_at')
                ->orderByDesc('id')
                ->limit(20)
                ->pluck('id');

            DB::table('customer_recent_services')
                ->where('user_id', $userId)
                ->whereNotIn('id', $keep)
                ->delete();
        }, 3);

        return $this->response(['recorded' => true]);
    }

    public function clearRecent(Request $request): JsonResponse
    {
        $userId = $this->customerId($request);

        DB::transaction(function () use ($userId) {
            $this->lockCustomer($userId);

            DB::table('customer_recent_services')
                ->where('user_id', $userId)
                ->delete();
        }, 3);

        return $this->response(['cleared' => true]);
    }
}
