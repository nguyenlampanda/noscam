<?php

namespace Tests\Feature\Social;

use App\Models\SocialService;
use App\Models\User;
use App\Services\Social\SocialOrderService;
use App\Services\Social\Providers\VietnamFbProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class InstagramCommentOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function service(
        string $platform = 'instagram',
        string $category = 'comment'
    ): SocialService {
        return new SocialService([
            'platform' => $platform,
            'category' => $category,
            'code' => 'TEST-COMMENT',
            'name' => 'Test Comment',
            'is_active' => true,
            'min_quantity' => 1,
            'max_quantity' => 100,
            'sell_price_per_1000' => null,
        ]);
    }

    private function assertValidation(
        array $options,
        int $quantity,
        string $expected,
        string $platform = 'instagram',
        string $category = 'comment'
    ): void {
        try {
            app(SocialOrderService::class)->create(
                user: new User(),
                service: $this->service($platform, $category),
                target: '123456789',
                quantity: $quantity,
                idempotencyKey: 'instagram-comment-test-123456',
                options: $options
            );

            $this->fail('Expected validation rejection.');
        } catch (RuntimeException $e) {
            $this->assertSame(
                $expected,
                $e->getMessage()
            );
        }

        $this->assertDatabaseCount('social_orders', 0);

        Http::assertNothingSent();
    }

    public function test_valid_instagram_comments_pass_option_validation(): void
    {
        $this->assertValidation(
            ['comments' => "Binh luan 1\nBinh luan 2\nBinh luan 3"],
            3,
            'Liên hệ Admin'
        );
    }

    public function test_valid_tiktok_comments_pass_option_validation(): void
    {
        $this->assertValidation(
            ['comments' => "Binh luan 1\nBinh luan 2\nBinh luan 3"],
            3,
            'Liên hệ Admin',
            'tiktok',
            'comment'
        );
    }

    public function test_tiktok_comment_requires_content(): void
    {
        $this->assertValidation(
            [],
            1,
            'Vui lòng nhập nội dung bình luận hợp lệ.',
            'tiktok',
            'comment'
        );
    }

    public function test_tiktok_comment_quantity_mismatch_is_rejected(): void
    {
        $this->assertValidation(
            ['comments' => 'Test comment'],
            2,
            'Số dòng bình luận phải bằng số lượng đặt.',
            'tiktok',
            'comment'
        );
    }

    public function test_tiktok_like_rejects_comments(): void
    {
        $this->assertValidation(
            ['comments' => 'Test comment'],
            1,
            'Dịch vụ này không hỗ trợ Comment/Reaction.',
            'tiktok',
            'like'
        );
    }

    public function test_windows_line_endings_are_supported(): void
    {
        $this->assertValidation(
            ['comments' => "Binh luan 1\r\nBinh luan 2"],
            2,
            'Liên hệ Admin'
        );
    }

    public function test_missing_comments_are_rejected(): void
    {
        $this->assertValidation(
            [],
            1,
            'Vui lòng nhập nội dung bình luận hợp lệ.'
        );
    }

    public function test_empty_comments_are_rejected(): void
    {
        $this->assertValidation(
            ['comments' => '   '],
            1,
            'Số dòng bình luận phải bằng số lượng đặt.'
        );
    }

    public function test_quantity_mismatch_is_rejected(): void
    {
        $this->assertValidation(
            ['comments' => "Binh luan 1\nBinh luan 2"],
            3,
            'Số dòng bình luận phải bằng số lượng đặt.'
        );
    }

    public function test_blank_comment_line_is_rejected(): void
    {
        $this->assertValidation(
            ['comments' => "Binh luan 1\n\nBinh luan 2"],
            3,
            'Số dòng bình luận phải bằng số lượng đặt.'
        );
    }

    public function test_comment_and_reaction_cannot_be_combined(): void
    {
        $this->assertValidation(
            [
                'comments' => 'Test comment',
                'reaction' => 'LIKE',
            ],
            1,
            'Vui lòng nhập nội dung bình luận hợp lệ.'
        );
    }

    public function test_instagram_follow_rejects_comments(): void
    {
        $this->assertValidation(
            ['comments' => 'Test comment'],
            1,
            'Dịch vụ này không hỗ trợ Comment/Reaction.',
            'instagram',
            'follow'
        );
    }

    public function test_instagram_like_rejects_comments(): void
    {
        $this->assertValidation(
            ['comments' => 'Test comment'],
            1,
            'Dịch vụ này không hỗ trợ Comment/Reaction.',
            'instagram',
            'like'
        );
    }

    public function test_facebook_comment_safety_gate_is_preserved(): void
    {
        $this->assertValidation(
            ['comments' => 'Test comment'],
            1,
            'Dịch vụ đang được kiểm tra kết nối API. Vui lòng thử lại sau.',
            'facebook',
            'comment'
        );
    }

    public function test_vietnamfb_tiktok_comment_payload(): void
    {
        Http::fake([
            '*' => Http::response([
                'success' => 1,
                'order_id' => '12345',
            ]),
        ]);

        $provider = new VietnamFbProvider(
            'https://example.com/api',
            'test-key',
            'test-user'
        );

        $provider->createOrder(
            'TIKTOK_COMMENT:1',
            'https://example.com/video',
            2,
            ['comments' => "Binh luan 1\nBinh luan 2"]
        );

        Http::assertSentCount(1);

        Http::assertSent(function ($request) {
            parse_str(
                parse_url($request->url(), PHP_URL_QUERY),
                $query
            );

            $data = $request->data();

            return ($query['mc'] ?? null) === 'tiktok_comment'
                && ($query['site'] ?? null) === 'create'
                && ($query['username_api'] ?? null) === 'test-user'
                && ($query['key_api'] ?? null) === 'test-key'
                && ($data['link'] ?? '') === 'https://example.com/video'
                && (string) ($data['channel_number'] ?? '') === '1'
                && (int) ($data['amount'] ?? 0) === 2
                && ($data['comments'] ?? '') === "Binh luan 1\nBinh luan 2";
        });
    }

    public function test_vietnamfb_tiktok_comment_rejects_missing_content(): void
    {
        $provider = new VietnamFbProvider(
            'https://example.com/api',
            'test-key',
            'test-user'
        );

        try {
            $provider->createOrder(
                'TIKTOK_COMMENT:1',
                'https://example.com/video',
                10,
                []
            );

            $this->fail('Expected validation rejection.');
        } catch (\App\Services\Social\ProviderOrderRejectedException $e) {
            $this->assertStringContainsString(
                'comments',
                $e->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_vietnamfb_tiktok_comment_rejects_quantity_mismatch(): void
    {
        $provider = new VietnamFbProvider(
            'https://example.com/api',
            'test-key',
            'test-user'
        );

        try {
            $provider->createOrder(
                'TIKTOK_COMMENT:1',
                'https://example.com/video',
                10,
                ['comments' => 'Test comment']
            );

            $this->fail('Expected validation rejection.');
        } catch (\App\Services\Social\ProviderOrderRejectedException $e) {
            $this->assertSame(
                'Số lượng phải bằng số dòng bình luận.',
                $e->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_vietnamfb_instagram_comment_payload(): void
    {
        Http::fake([
            '*' => Http::response([
                'success' => 1,
                'order_id' => '12345',
            ]),
        ]);

        $provider = new VietnamFbProvider(
            'https://example.com/api',
            'test-key',
            'test-user'
        );

        $comments = "Bình luận 1\nBình luận 2\nBình luận 3";

        $provider->createOrder(
            'INSTAGRAM_COMMENT:3',
            '123456789',
            3,
            ['comments' => $comments]
        );

        Http::assertSentCount(1);

        Http::assertSent(function ($request) use ($comments) {
            parse_str(
                parse_url(
                    $request->url(),
                    PHP_URL_QUERY
                ) ?? '',
                $query
            );

            $body = $request->data();

            return $request->method() === 'POST'
                && ($query['mc'] ?? null) === 'instagram_comment'
                && ($query['site'] ?? null) === 'create'
                && (string) ($body['id'] ?? '') === '123456789'
                && (int) ($body['amount'] ?? 0) === 3
                && (int) ($body['channel_number'] ?? 0) === 3
                && ($body['comments'] ?? null) === $comments
                && str_contains(
                    implode(';', $request->header('Content-Type')),
                    'application/x-www-form-urlencoded'
                );
        });
    }

    private function paymentFixture(
        float $balance = 100000
    ): array {
        $user = \App\Models\User::factory()->create();

        \App\Models\Wallet::updateOrCreate(
            ['user_id' => $user->id],
            [
                'balance' => $balance,
                'total_deposited' => $balance,
                'total_spent' => 0,
                'total_refunded' => 0,
                'currency' => 'VND',
            ]
        );

        $service = SocialService::create([
            'code' => 'TEST-INSTAGRAM-COMMENT-PAYMENT',
            'platform' => 'instagram',
            'category' => 'comment',
            'name' => 'Instagram Comment Test',
            'min_quantity' => 1,
            'max_quantity' => 1000000,
            'sell_price_per_1000' => 4000000,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $provider = \App\Models\SocialProvider::create([
            'name' => 'VietnamFB Test',
            'slug' => 'instagram-comment-test-provider',
            'driver' => 'vietnamfb',
            'api_url' => 'https://provider.example/api',
            'api_key' => 'fake-test-key',
            'status' => 'active',
            'currency' => 'VND',
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
        ]);

        $provider->forceFill([
            'wallet_balance_vnd' => 100000,
            'wallet_checked_at' => now(),
        ])->save();

        \App\Models\SocialProviderService::create([
            'social_service_id' => $service->id,
            'social_provider_id' => $provider->id,
            'provider_service_id' => 'INSTAGRAM_COMMENT:3',
            'cost_price_per_1000' => 3000,
            'min_quantity' => 1,
            'max_quantity' => 1000000,
            'priority' => 100,
            'is_active' => true,
            'provider_availability' => 'available',
        ]);

        return [$user, $service];
    }

    private function customerBalance(User $user): float
    {
        return (float) \App\Models\Wallet::query()
            ->where('user_id', $user->id)
            ->value('balance');
    }

    private function createCommentOrder(
        User $user,
        SocialService $service,
        string $comments = "Bình luận 1\nBình luận 2\nBình luận 3"
    ): \App\Models\SocialOrder {
        return app(SocialOrderService::class)->create(
            user: $user,
            service: $service,
            target: '123456789',
            quantity: 3,
            idempotencyKey: 'instagram-comment-payment-test-001',
            options: ['comments' => $comments]
        );
    }

    public function test_instagram_comment_creates_order_and_debits_wallet_once(): void
    {
        Http::fake();

        [$user, $service] = $this->paymentFixture();

        $order = $this->createCommentOrder(
            $user,
            $service,
            " Bình luận 1 \r\n Bình luận 2 \r\n Bình luận 3 "
        );

        $this->assertSame('pending', $order->status);

        $this->assertSame(3, (int) $order->quantity);

        $this->assertEquals(
            12000,
            (float) $order->sell_amount
        );

        $this->assertEquals(
            88000,
            $this->customerBalance($user)
        );

        $this->assertSame(
            [
                'comments' =>
                    "Bình luận 1\nBình luận 2\nBình luận 3",
            ],
            $order->fresh()->order_options
        );

        $this->assertDatabaseCount('social_orders', 1);

        $duplicate = $this->createCommentOrder(
            $user,
            $service
        );

        $this->assertSame(
            $order->id,
            $duplicate->id
        );

        $this->assertEquals(
            88000,
            $this->customerBalance($user)
        );

        $this->assertDatabaseCount('social_orders', 1);

        $this->assertSame(
            1,
            \App\Models\WalletTransaction::query()
                ->where('reference_type', \App\Models\SocialOrder::class)
                ->where('reference_id', $order->id)
                ->where('type', 'order')
                ->count()
        );

        Http::assertNothingSent();
    }

    public function test_changed_comments_cannot_reuse_order_key(): void
    {
        Http::fake();

        [$user, $service] = $this->paymentFixture();

        $this->createCommentOrder($user, $service);

        try {
            $this->createCommentOrder(
                $user,
                $service,
                "Nội dung khác 1\nNội dung khác 2\nNội dung khác 3"
            );

            $this->fail('Changed comments must be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Khóa đặt đơn đã được sử dụng cho nội dung khác.',
                $e->getMessage()
            );
        }

        $this->assertDatabaseCount('social_orders', 1);

        $this->assertEquals(
            88000,
            $this->customerBalance($user)
        );

        Http::assertNothingSent();
    }

    public function test_insufficient_wallet_does_not_create_comment_order(): void
    {
        Http::fake();

        [$user, $service] = $this->paymentFixture(5000);

        try {
            $this->createCommentOrder($user, $service);

            $this->fail('Insufficient wallet must be rejected.');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertDatabaseCount('social_orders', 0);

        $this->assertEquals(
            5000,
            $this->customerBalance($user)
        );

        $this->assertSame(
            0,
            \App\Models\WalletTransaction::query()
                ->where('user_id', $user->id)
                ->where('type', 'order')
                ->count()
        );

        Http::assertNothingSent();
    }

    public function test_invalid_comment_quantity_never_debits_wallet(): void
    {
        Http::fake();

        [$user, $service] = $this->paymentFixture();

        try {
            $this->createCommentOrder(
                $user,
                $service,
                "Chỉ một bình luận"
            );

            $this->fail('Invalid comment quantity must be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Số dòng bình luận phải bằng số lượng đặt.',
                $e->getMessage()
            );
        }

        $this->assertDatabaseCount('social_orders', 0);

        $this->assertEquals(
            100000,
            $this->customerBalance($user)
        );

        $this->assertSame(
            0,
            \App\Models\WalletTransaction::query()
                ->where('user_id', $user->id)
                ->where('type', 'order')
                ->count()
        );

        Http::assertNothingSent();
    }

}
