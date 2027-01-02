<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DigitalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class GuestDigitalOrderController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => [
                'required', 'string', 'max:100',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'service_id' => ['required', 'integer', 'exists:digital_services,id'],
            'guest_name' => ['required', 'string', 'max:120'],
            'guest_phone' => ['required', 'string', 'regex:/^[0-9+(). -]{8,25}$/'],
            'guest_email' => ['nullable', 'email', 'max:255'],
            'request_data' => ['present', 'array', 'max:50'],
            'customer_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $service = DigitalService::query()
            ->whereKey($data['service_id'])
            ->where('is_active', true)
            ->first();

        if (!$service || $service->provider_resource_id) {
            throw ValidationException::withMessages([
                'service_id' => 'Dịch vụ không còn hoạt động.',
            ]);
        }

        // NOSCAM_GUEST_ATTACHMENT_GUARD_V1
        if (
            $service->code === 'OTHER-ACCOUNT-SUPPORT' &&
            $service->pricing_type === 'quote'
        ) {
            throw ValidationException::withMessages([
                'service_id' =>
                    'Vui lòng đăng nhập để gửi ảnh và yêu cầu báo giá.',
            ]);
        }

        $request->validate([
            'attachments' => ['prohibited'],
        ]);

        $requirements = $service->requirements ?? [];
        $rules = [];
        $allowedKeys = ['zalo_phone'];
        $rules['request_data.zalo_phone'] = [
            'required',
            'string',
            'regex:/^0[0-9]{9}$/',
        ];

        foreach ($requirements as $field) {
            if (
                !is_array($field) ||
                !isset($field['key']) ||
                !is_string($field['key']) ||
                !preg_match('/^[a-z][a-z0-9_]*$/', $field['key']) ||
                in_array($field['key'], $allowedKeys, true)
            ) {
                throw ValidationException::withMessages([
                    'service_id' => 'Cấu hình dịch vụ không hợp lệ.',
                ]);
            }

            $key = $field['key'];
            $allowedKeys[] = $key;
            $type = $field['type'] ?? 'text';

            if (!in_array($type, ['text', 'textarea', 'url', 'email'], true)) {
                throw ValidationException::withMessages([
                    'service_id' => 'Loại trường dịch vụ không hợp lệ.',
                ]);
            }

            $rule = [
                !empty($field['required']) ? 'required' : 'nullable',
                'string',
                'max:' . ($type === 'textarea' ? 5000 : 2000),
            ];

            if ($type === 'url') {
                $rule[] = 'url';
            }

            if ($type === 'email') {
                $rule[] = 'email';
            }

            $rules['request_data.' . $key] = $rule;
        }

        if (array_diff(array_keys($data['request_data']), $allowedKeys)) {
            throw ValidationException::withMessages([
                'request_data' => 'Có trường thông tin không được phép.',
            ]);
        }

        $validated = validator(
            ['request_data' => $data['request_data']],
            $rules
        )->validate();

        $cleanData = [];

        foreach ($allowedKeys as $key) {
            $value = $validated['request_data'][$key] ?? null;

            if ($value !== null) {
                $cleanData[$key] = trim($value);
            }
        }

        $lookupToken = bin2hex(random_bytes(32));
        $requestKey = $data['idempotency_key'];

        $fingerprint = [
            'service_id' => (int) $service->id,
            'guest_name' => trim($data['guest_name']),
            'guest_phone' => trim($data['guest_phone']),
            'guest_email' => strtolower(trim($data['guest_email'] ?? '')),
            'request_data' => $cleanData,
            'customer_note' => trim($data['customer_note'] ?? ''),
        ];

        ksort($fingerprint['request_data']);

        $requestHash = hash(
            'sha256',
            json_encode(
                $fingerprint,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            )
        );

        $existing = DB::table('digital_orders')
            ->whereNull('user_id')
            ->where('guest_request_key', $requestKey)
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'Khóa yêu cầu đã được sử dụng. '
                    .'Hãy tra cứu đơn bằng mã bí mật đã lưu.',
                'code' => 'GUEST_REQUEST_KEY_USED',
            ], 409);
        }

        try {
            $order = DB::transaction(function () use (
                $data,
                $service,
                $cleanData,
                $lookupToken,
                $requestKey,
                $requestHash
            ) {
            $id = DB::table('digital_orders')->insertGetId([
                'user_id' => null,
                'digital_service_id' => $service->id,
                'status' => 'pending',
                'pricing_type' => $service->pricing_type,
                'request_data' => json_encode(
                    $cleanData,
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                ),
                'customer_note' => $data['customer_note'] ?? null,
                'guest_name' => trim($data['guest_name']),
                'guest_phone' => trim($data['guest_phone']),
                'guest_email' => $data['guest_email'] ?? null,
                'guest_lookup_hash' => hash('sha256', $lookupToken),
                'guest_request_key' => $requestKey,
                'guest_request_hash' => $requestHash,
                'amount_vnd' => $service->pricing_type === 'fixed'
                    ? $service->price_vnd
                    : null,
                'payment_status' => 'unpaid',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $transferContent = 'NSD'.$id;

            DB::table('digital_orders')
                ->where('id', $id)
                ->update([
                    'bank_transfer_content' => $transferContent,
                ]);

            return DB::table('digital_orders')->where('id', $id)->first();
            });
        } catch (QueryException $exception) {
            $duplicateGuestKey =
                (string) $exception->getCode() === '23000'
                && str_contains(
                    $exception->getMessage(),
                    'digital_orders_guest_request_key_unique'
                );

            if (!$duplicateGuestKey) {
                throw $exception;
            }

            return response()->json([
                'message' => 'Khóa yêu cầu đã được sử dụng. '
                    .'Hãy tra cứu đơn bằng mã bí mật đã lưu.',
                'code' => 'GUEST_REQUEST_KEY_USED',
            ], 409);
        }

        return response()->json([
            'message' => 'Đã tạo đơn hàng. Vui lòng lưu mã tra cứu.',
            'data' => [
                'id' => $order->id,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'amount_vnd' => $order->amount_vnd,
                'pricing_type' => $order->pricing_type,
                'lookup_token' => $lookupToken,
                'bank_transfer_content' => $order->bank_transfer_content,
                'bank' => $order->amount_vnd !== null ? [
                    'name' => config('digital_payment.bank.name'),
                    'bin' => config('digital_payment.bank.bin'),
                    'account_number' => config('digital_payment.bank.account_number'),
                    'account_name' => config('digital_payment.bank.account_name'),
                ] : null,
            ],
        ], 201);
    }

    public function show(Request $request, int $orderId): JsonResponse
    {
        $validated = $request->validate([
            'lookup_token' => [
                'required',
                'string',
                'size:64',
                'regex:/^[a-f0-9]{64}$/',
            ],
        ]);

        $order = DB::table('digital_orders')
            ->where('id', $orderId)
            ->whereNull('user_id')
            ->first();

        if (
            !$order ||
            !$order->guest_lookup_hash ||
            !hash_equals(
                $order->guest_lookup_hash,
                hash('sha256', $validated['lookup_token'])
            )
        ) {
            abort(404, 'Không tìm thấy đơn hàng.');
        }

        $quotes = DB::table('digital_quotes')
            ->where('digital_order_id', $order->id)
            ->orderByDesc('id')
            ->get([
                'id',
                'amount_vnd',
                'description',
                'status',
                'expires_at',
                'accepted_at',
                'created_at',
            ]);

        $canPayByBank =
            in_array($order->status, ['pending', 'processing'], true)
            && $order->payment_status === 'unpaid'
            && $order->amount_vnd !== null
            && (float) $order->amount_vnd > 0
            && (
                $order->pricing_type === 'fixed'
                || $quotes->contains(
                    fn ($quote) => $quote->status === 'accepted'
                )
            );

        return response()->json([
            'data' => [
                'id' => $order->id,
                'status' => $order->status,
                'pricing_type' => $order->pricing_type,
                'payment_status' => $order->payment_status,
                'amount_vnd' => $order->amount_vnd,
                'created_at' => $order->created_at,
                'paid_at' => $order->paid_at,
                'bank_transfer_content' => $canPayByBank
                    ? $order->bank_transfer_content
                    : null,
                'bank' => $canPayByBank ? [
                    'name' => config('digital_payment.bank.name'),
                    'bin' => config('digital_payment.bank.bin'),
                    'account_number' => config(
                        'digital_payment.bank.account_number'
                    ),
                    'account_name' => config(
                        'digital_payment.bank.account_name'
                    ),
                ] : null,
            ],
            'quotes' => $quotes,
        ]);
    }


    public function respondToQuote(
        Request $request,
        int $orderId,
        int $quoteId
    ): JsonResponse {
        $validated = $request->validate([
            'lookup_token' => [
                'required', 'string', 'size:64',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'action' => ['required', 'in:accept,reject'],
        ]);

        $result = DB::transaction(function () use (
            $orderId,
            $quoteId,
            $validated
        ) {
            $order = DB::table('digital_orders')
                ->where('id', $orderId)
                ->whereNull('user_id')
                ->lockForUpdate()
                ->first();

            if (
                !$order ||
                !$order->guest_lookup_hash ||
                !hash_equals(
                    $order->guest_lookup_hash,
                    hash('sha256', $validated['lookup_token'])
                )
            ) {
                abort(404, 'Không tìm thấy đơn hàng.');
            }

            $quote = DB::table('digital_quotes')
                ->where('id', $quoteId)
                ->where('digital_order_id', $order->id)
                ->lockForUpdate()
                ->first();

            if (!$quote) {
                abort(404, 'Không tìm thấy báo giá.');
            }

            if (
                $order->pricing_type !== 'quote' ||
                $order->status !== 'pending' ||
                $order->payment_status !== 'unpaid' ||
                $order->amount_vnd !== null
            ) {
                throw ValidationException::withMessages([
                    'quote' => 'Đơn hàng không thể phản hồi báo giá.',
                ]);
            }

            if ($quote->status !== 'pending') {
                throw ValidationException::withMessages([
                    'quote' => 'Báo giá đã được xử lý.',
                ]);
            }

            if (
                $quote->expires_at !== null &&
                \Illuminate\Support\Carbon::parse($quote->expires_at)->isPast()
            ) {
                throw ValidationException::withMessages([
                    'quote' => 'Báo giá đã hết hạn.',
                ]);
            }

            $accepted = $validated['action'] === 'accept';

            DB::table('digital_quotes')
                ->where('id', $quote->id)
                ->update([
                    'status' => $accepted ? 'accepted' : 'rejected',
                    'accepted_at' => $accepted ? now() : null,
                    'updated_at' => now(),
                ]);

            if ($accepted) {
                DB::table('digital_orders')
                    ->where('id', $order->id)
                    ->update([
                        'amount_vnd' => $quote->amount_vnd,
                        'updated_at' => now(),
                    ]);
            }

            return [
                'order_id' => $order->id,
                'quote_id' => $quote->id,
                'quote_status' => $accepted ? 'accepted' : 'rejected',
                'payment_status' => 'unpaid',
            ];
        });

        return response()->json([
            'message' => $validated['action'] === 'accept'
                ? 'Đã chấp nhận báo giá.'
                : 'Đã từ chối báo giá.',
            'data' => $result,
        ]);
    }

}
