<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Social\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerAuthController extends Controller
{
    public function register(
        Request $request,
        WalletService $walletService
    ): JsonResponse {
        if (is_string($request->input('username'))) {
            $request->merge([
                'username' => strtolower($request->input('username')),
            ]);
        }

        $data = $request->validate([
            'username' => [
                'bail',
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/\A[a-zA-Z0-9]+\z/',
                'unique:users,username',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ], [
            'username.required' => 'Vui lòng nhập tên tài khoản.',
            'username.string' => 'Tên tài khoản không hợp lệ.',
            'username.min' => 'Tên tài khoản phải có ít nhất 3 ký tự.',
            'username.max' => 'Tên tài khoản không được vượt quá 30 ký tự.',
            'username.regex' => 'Tên tài khoản chỉ được chứa chữ cái không dấu và chữ số.',
            'username.unique' => 'Tên tài khoản đã được sử dụng.',
        ]);

        $username = strtolower(
            trim($data['username'])
        );

        $user = DB::transaction(
            function () use (
                $username,
                $data,
                $walletService
            ) {
                $user = User::create([
                    'name' => $username,
                    'username' => $username,
                    'email' => null,
                    'password' => $data['password'],
                    'role' => 'user',
                ]);

                $walletService
                    ->getOrCreate($user);

                return $user;
            }
        );

        try {
            app(
                \App\Services\Monitoring\CustomerAttribution::class
            )->record($request, $user);
        } catch (\Throwable $e) {
            // Analytics must never interrupt customer registration.
            report($e);
        }

        $token = $user
            ->createToken(
                'customer-web',
                ['customer']
            )
            ->plainTextToken;

        return response()->json([
            'message' => 'Đăng ký thành công.',
            'data' => [
                'token' => $token,
                'user' => $this->userData($user),
            ],
        ], 201);
    }

    public function login(
        Request $request
    ): JsonResponse {
        $data = $request->validate([
            'username' => [
                'required',
                'string',
            ],
            'password' => [
                'required',
                'string',
            ],
        ]);

        $username = strtolower(
            trim($data['username'])
        );

        $user = User::query()
            ->where('username', $username)
            ->first();

        if (
            !$user ||
            !Hash::check(
                $data['password'],
                $user->password
            )
        ) {
            throw ValidationException::withMessages([
                'username' => [
                    'Username hoặc mật khẩu không chính xác.',
                ],
            ]);
        }

        if ($user->canModerate()) {
            return response()->json([
                'message' =>
                    'Vui lòng sử dụng trang đăng nhập quản trị.',
            ], 403);
        }

        $user->tokens()
            ->where(
                'name',
                'customer-web'
            )
            ->delete();

        $token = $user
            ->createToken(
                'customer-web',
                ['customer']
            )
            ->plainTextToken;

        return response()->json([
            'message' => 'Đăng nhập thành công.',
            'data' => [
                'token' => $token,
                'user' => $this->userData($user),
            ],
        ]);
    }

    public function me(
        Request $request
    ): JsonResponse {
        return response()->json([
            'data' => [
                'user' => $this->userData(
                    $request->user()
                ),
            ],
        ]);
    }

    public function logout(
        Request $request
    ): JsonResponse {
        $request
            ->user()
            ?->currentAccessToken()
            ?->delete();

        return response()->json([
            'message' => 'Đăng xuất thành công.',
        ]);
    }

    private function userData(
        User $user
    ): array {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'email' => $user->email,
        ];
    }
}
