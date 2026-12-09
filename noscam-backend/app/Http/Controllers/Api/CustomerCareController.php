<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerCareEvent;
use App\Models\SocialOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerCareController extends Controller
{
    private function notifications(Request $request)
    {
        return CustomerCareEvent::query()
            ->where('user_id', $request->user()->id)
            ->where('is_notification', true);
    }

    private function serialize(CustomerCareEvent $event): array
    {
        return [
            'id' => $event->id,
            'event_type' => $event->event_type,
            'subject_type' => $event->subject_type,
            'subject_id' => $event->subject_id,
            'title' => $event->title,
            'message' => $event->message,
            'occurred_at' => $event->occurred_at?->toISOString(),
            'read_at' => $event->read_at?->toISOString(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'unread' => ['sometimes', 'boolean'],
        ]);

        $query = $this->notifications($request);

        if ($validated['unread'] ?? false) {
            $query->whereNull('read_at');
        }

        $items = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->through(fn ($event) => $this->serialize($event));

        return response()->json([
            'data' => $items,
            'unread_count' => $this->notifications($request)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'unread_count' => $this->notifications($request)
                    ->whereNull('read_at')
                    ->count(),
            ],
        ]);
    }

    public function markRead(
        Request $request,
        int $id
    ): JsonResponse {
        $event = $this->notifications($request)
            ->findOrFail($id);

        $this->notifications($request)
            ->whereKey($event->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'data' => $this->serialize($event->refresh()),
            'unread_count' => $this->notifications($request)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $this->notifications($request)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'data' => [
                'updated' => $updated,
                'unread_count' => $this->notifications($request)
                    ->whereNull('read_at')
                    ->count(),
            ],
        ]);
    }

    public function orderTimeline(
        Request $request,
        int $order
    ): JsonResponse {
        $owned = SocialOrder::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($order);

        $events = CustomerCareEvent::query()
            ->where('user_id', $request->user()->id)
            ->where('subject_type', 'social_order')
            ->where('subject_id', $owned->id)
            ->orderByDesc('id')
            ->paginate(30)
            ->through(fn ($event) => $this->serialize($event));

        return response()->json([
            'data' => [
                'order_id' => $owned->id,
                'order_code' => $owned->code,
                'status' => $owned->status,
                'events' => $events,
            ],
        ]);
    }
}
