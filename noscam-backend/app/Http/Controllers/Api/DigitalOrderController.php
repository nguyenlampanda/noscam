<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DigitalOrder;
use App\Models\DigitalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DigitalOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = DigitalOrder::query()
            ->where('user_id', $request->user()->id)
            ->with('service:id,code,name,category,platform')
            ->latest()
            ->paginate(30);

        return response()->json($orders);
    }

    public function show(
        Request $request,
        DigitalOrder $digitalOrder
    ): JsonResponse {
        abort_unless(
            (int) $digitalOrder->user_id ===
            (int) $request->user()->id,
            404
        );

        $digitalOrder->load(
            'service:id,code,name,category,platform'
        );

        $quotes = $digitalOrder->quotes()
            ->orderByDesc('id')
            ->get([
                'id',
                'digital_order_id',
                'amount_vnd',
                'description',
                'status',
                'expires_at',
                'accepted_at',
                'created_at',
            ]);

        $bank = null;

        $amount = $digitalOrder->amount_vnd;

        $canPayByBank =
            $digitalOrder->payment_status === 'unpaid' &&
            in_array($digitalOrder->status, ['pending', 'processing'], true) &&
            $amount !== null &&
            filter_var($amount, FILTER_VALIDATE_INT) !== false &&
            (int) $amount > 0 &&
            (
                $digitalOrder->pricing_type !== 'quote' ||
                $quotes->contains(
                    fn ($quote) =>
                        $quote->status === 'accepted' &&
                        (int) $quote->amount_vnd === (int) $amount
                )
            );

        if ($canPayByBank) {
            $bankConfig = config('digital_payment.bank');

            $bank = [
                'bin' => $bankConfig['bin'],
                'name' => $bankConfig['name'],
                'account_number' => $bankConfig['account_number'],
                'account_name' => $bankConfig['account_name'],
                'amount_vnd' => (int) $amount,
                'transfer_content' =>
                    $digitalOrder->bank_transfer_content,
            ];
        }

        return response()->json([
            'data' => $digitalOrder,
            'resource_delivery' => $digitalOrder->provider_resource_id && $digitalOrder->status === 'completed' && $digitalOrder->payment_status === 'paid' ? $digitalOrder->resource_delivery : null,
            'quotes' => $quotes,
            'bank' => $bank,
        ])->header('Cache-Control', 'private, no-store');
    }


    public function respondToQuote(
        Request $request,
        DigitalOrder $digitalOrder,
        \App\Models\DigitalQuote $quote
    ): JsonResponse {
        abort_unless(
            (int) $digitalOrder->user_id ===
            (int) $request->user()->id,
            404
        );

        abort_unless(
            (int) $quote->digital_order_id ===
            (int) $digitalOrder->id,
            404
        );

        $validated = $request->validate([
            'action' => [
                'required',
                Rule::in(['accept', 'reject']),
            ],
        ]);

        $result = DB::transaction(function () use (
            $digitalOrder,
            $quote,
            $validated
        ) {
            $order = DigitalOrder::query()
                ->whereKey($digitalOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedQuote = \App\Models\DigitalQuote::query()
                ->whereKey($quote->id)
                ->where('digital_order_id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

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

            if ($lockedQuote->status !== 'pending') {
                throw ValidationException::withMessages([
                    'quote' => 'Báo giá đã được xử lý.',
                ]);
            }

            if (
                $lockedQuote->expires_at !== null &&
                $lockedQuote->expires_at->isPast()
            ) {
                throw ValidationException::withMessages([
                    'quote' => 'Báo giá đã hết hạn.',
                ]);
            }

            if ($validated['action'] === 'accept') {
                $lockedQuote->status = 'accepted';
                $lockedQuote->accepted_at = now();

                $order->amount_vnd = $lockedQuote->amount_vnd;
                $order->save();
            } else {
                $lockedQuote->status = 'rejected';
            }

            $lockedQuote->save();

            return [
                'order' => $order,
                'quote' => $lockedQuote,
            ];
        });

        return response()->json([
            'message' => $validated['action'] === 'accept'
                ? 'Đã chấp nhận báo giá.'
                : 'Đã từ chối báo giá.',
            'data' => $result,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'service_id' => [
                'required',
                'integer',
                'exists:digital_services,id',
            ],
            'request_data' => [
                'present',
                'array',
                'max:50',
            ],
            'customer_note' => [
                'nullable',
                'string',
                'max:5000',
            ],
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

        // NOSCAM_DIGITAL_ATTACHMENTS_V1
        $supportsImages =
            $service->code === 'OTHER-ACCOUNT-SUPPORT' &&
            $service->pricing_type === 'quote';

        $request->validate([
            'attachments' => $supportsImages
                ? ['required', 'array', 'min:1', 'max:5']
                : ['prohibited'],
            'attachments.*' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                'dimensions:max_width=8000,max_height=8000',
            ],
        ]);

        $images = $request->file('attachments', []);
        $imageHashes = [];

        foreach ($images as $image) {
            $imageHashes[] = hash_file(
                'sha256',
                $image->getRealPath()
            );
        }

        $requirements = $service->requirements ?? [];
        $submitted = $data['request_data'];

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
                !preg_match('/^[a-z][a-z0-9_]*$/', $field['key'])
            ) {
                throw ValidationException::withMessages([
                    'service_id' => 'Cấu hình dịch vụ không hợp lệ.',
                ]);
            }

            $key = $field['key'];

            if (in_array($key, $allowedKeys, true)) {
                throw ValidationException::withMessages([
                    'service_id' => 'Cấu hình dịch vụ bị trùng trường.',
                ]);
            }

            $allowedKeys[] = $key;

            $type = $field['type'] ?? 'text';

            if (!in_array(
                $type,
                ['text', 'textarea', 'url', 'email'],
                true
            )) {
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

        $unknown = array_diff(
            array_keys($submitted),
            $allowedKeys
        );

        if ($unknown) {
            throw ValidationException::withMessages([
                'request_data' => 'Có trường thông tin không được phép.',
            ]);
        }

        $validated = validator(
            ['request_data' => $submitted],
            $rules
        )->validate();

        $cleanData = [];

        foreach ($allowedKeys as $key) {
            $value = $validated['request_data'][$key] ?? null;

            if ($value !== null) {
                $cleanData[$key] = trim($value);
            }
        }

        // Tạo dấu vân tay ổn định từ nội dung đã kiểm tra.
        ksort($cleanData);

        $note = $data['customer_note'] ?? null;

        $hashData = [
            'service_id' => (int) $service->id,
            'request_data' => $cleanData,
            'customer_note' => $note,
        ];

        if ($imageHashes !== []) {
            $hashData['attachments'] = $imageHashes;
        }

        $requestHash = hash(
            'sha256',
            json_encode(
                $hashData,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            )
        );

        $userId = $request->user()->id;
        $key = $data['idempotency_key'];

        $existing = DigitalOrder::query()
            ->where('user_id', $userId)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing) {
            return $this->replayedOrder($existing, $requestHash);
        }

        $storedPaths = [];

        try {
            $order = DB::transaction(function () use (
                $userId,
                $key,
                $requestHash,
                $data,
                $service,
                $cleanData,
                $note,
                $images,
                &$storedPaths
            ) {
            $order = new DigitalOrder();

            $order->user_id = $userId;
            $order->idempotency_key = $key;
            $order->request_hash = $requestHash;
            $order->digital_service_id = $service->id;
            $order->status = 'pending';
            $order->pricing_type = $service->pricing_type;
            $order->request_data = $cleanData;
            $order->customer_note = $note;

            $order->amount_vnd =
                $service->pricing_type === 'fixed'
                    ? $service->price_vnd
                    : null;

            $order->payment_status = 'unpaid';
            $order->payment_key = null;
            $order->paid_at = null;
            $order->completed_at = null;

            $order->save();

            // Mã chuyển khoản riêng, thống nhất với đơn vãng lai.
            // Lưu trong cùng transaction tạo đơn hàng.
            $order->bank_transfer_content = 'NSD' . $order->id;

            if ($images !== []) {
                $attachments = [];

                foreach ($images as $image) {
                    $path = $image->store(
                        'digital-orders/' . $order->id,
                        'local'
                    );

                    if (!$path) {
                        throw new \RuntimeException(
                            'Không thể lưu ảnh đính kèm.'
                        );
                    }

                    $storedPaths[] = $path;

                    $attachments[] = [
                        'path' => $path,
                        'mime' => $image->getMimeType(),
                        'size' => $image->getSize(),
                    ];
                }

                $order->request_data = [
                    ...$cleanData,
                    '_attachments' => $attachments,
                ];
            }

            $order->save();

                return $order;
            });
        } catch (QueryException $exception) {
            Storage::disk('local')->delete($storedPaths);

            // Chỉ xử lý như gửi trùng khi thực sự tìm thấy
            // đơn đã lưu với cùng khách hàng và cùng khóa.
            $existing = DigitalOrder::query()
                ->where('user_id', $userId)
                ->where('idempotency_key', $key)
                ->first();

            if (!$existing) {
                throw $exception;
            }

            return $this->replayedOrder($existing, $requestHash);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            throw $exception;
        }

        return response()->json([
            'message' => 'Đã tiếp nhận yêu cầu dịch vụ.',
            'data' => $order,
        ], 201);
    }

    public function attachment(
        Request $request,
        DigitalOrder $digitalOrder,
        int $index
    ) {
        $user = $request->user();

        abort_unless(
            $user && (
                $user->isAdmin() ||
                (
                    $digitalOrder->user_id !== null &&
                    (int) $digitalOrder->user_id === (int) $user->id
                )
            ),
            404
        );

        $image = $digitalOrder->request_data['_attachments'][$index] ?? null;

        abort_unless(is_array($image), 404);

        $path = $image['path'] ?? '';
        $mime = $image['mime'] ?? '';

        abort_unless(
            preg_match(
                '#^digital-orders/' . $digitalOrder->id .
                '/[A-Za-z0-9]+\\.(jpg|jpeg|png|webp)$#D',
                $path
            ),
            404
        );

        abort_unless(
            in_array($mime, [
                'image/jpeg',
                'image/png',
                'image/webp',
            ], true),
            404
        );

        $disk = Storage::disk('local');

        abort_unless($disk->exists($path), 404);

        return response()->file(
            $disk->path($path),
            [
                'Content-Type' => $mime,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]
        );
    }

    private function replayedOrder(
        DigitalOrder $order,
        string $requestHash
    ): JsonResponse {
        if (
            !$order->request_hash ||
            !hash_equals($order->request_hash, $requestHash)
        ) {
            return response()->json([
                'message' => 'Mã yêu cầu đã được sử dụng với nội dung khác.',
            ], 409);
        }

        return response()->json([
            'message' => 'Yêu cầu đã được tiếp nhận trước đó.',
            'data' => $order,
            'replayed' => true,
        ], 200);
    }
}
