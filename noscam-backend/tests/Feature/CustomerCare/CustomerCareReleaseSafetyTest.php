<?php

namespace Tests\Feature\CustomerCare;

use App\Models\User;
use App\Services\Social\WalletService;
use App\Services\CustomerCare\CustomerCareEventService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerCareReleaseSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create([
            'username' => 'care_'.Str::random(12),
            'role' => 'user',
        ]);
    }

    public function test_notification_failure_does_not_block_deposit(): void
    {
        $user = $this->customer();

        $this->mock(
            CustomerCareEventService::class,
            function ($mock) {
                $mock->shouldReceive('record')
                    ->once()
                    ->andThrow(
                        new \RuntimeException(
                            'QA_NOTIFICATION_FAILURE'
                        )
                    );
            }
        );

        $wallets = app(WalletService::class);

        $wallets->credit($user, 100000, 'deposit');

        $this->assertEquals(
            100000,
            $wallets->getOrCreate($user)->balance
        );

        $this->assertDatabaseCount(
            'wallet_transactions',
            1
        );

        $this->assertDatabaseCount(
            'customer_care_events',
            0
        );
    }

    public function test_notification_failure_does_not_block_refund(): void
    {
        $user = $this->customer();

        $this->mock(
            CustomerCareEventService::class,
            function ($mock) {
                $mock->shouldReceive('record')
                    ->once()
                    ->andThrow(
                        new \RuntimeException(
                            'QA_REFUND_NOTIFICATION_FAILURE'
                        )
                    );
            }
        );

        $wallets = app(WalletService::class);

        $wallets->credit($user, 25200, 'refund');

        $this->assertEquals(
            25200,
            $wallets->getOrCreate($user)->balance
        );

        $this->assertDatabaseCount(
            'wallet_transactions',
            1
        );
    }

    private function configureBroadcast(): void
    {
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher' => [
                'driver' => 'pusher',
                'key' => 'qa-key',
                'secret' => 'qa-secret',
                'app_id' => 'qa-app',
                'options' => [
                    'cluster' => 'mt1',
                    'useTLS' => true,
                ],
            ],
        ]);

        $manager = app(
            \Illuminate\Contracts\Broadcasting\Factory::class
        );

        $manager->purge('pusher');

        require base_path('routes/channels.php');
    }

    public function test_customer_can_authorize_own_channel(): void
    {
        $this->configureBroadcast();

        $user = $this->customer();

        Sanctum::actingAs($user);

        $this->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-customer-care.'.$user->id,
        ])->assertOk()
          ->assertJsonStructure(['auth']);
    }

    public function test_customer_cannot_authorize_other_channel(): void
    {
        $this->configureBroadcast();

        $user = $this->customer();
        $other = $this->customer();

        Sanctum::actingAs($user);

        $this->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-customer-care.'.$other->id,
        ])->assertForbidden();
    }

    public function test_guest_cannot_authorize_channel(): void
    {
        $this->configureBroadcast();

        $user = $this->customer();

        $this->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-customer-care.'.$user->id,
        ])->assertUnauthorized();
    }
}
