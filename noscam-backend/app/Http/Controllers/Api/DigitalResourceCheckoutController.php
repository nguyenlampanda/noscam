<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DigitalResourceCheckout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DigitalResourceCheckoutController extends Controller
{
    public function store(Request $request, DigitalResourceCheckout $checkout): JsonResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'exists:digital_services,id'],
            'idempotency_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'expected_price' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);
        $order = $checkout->checkout($request->user(), $data['service_id'], $data['idempotency_key'], $data['expected_price'], $data['email'] ?? null);

        return response()->json(['message' => 'Đã tiếp nhận đơn tài nguyên.', 'data' => $order], 201);
    }
}
