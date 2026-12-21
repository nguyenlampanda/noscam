<?php

namespace Tests\Feature\Social;

use App\Services\Social\Providers\StandardSmmProvider;
use App\Services\Social\Providers\VietnamFbProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderReliabilityHttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_standard_create_timeout(): void
    {
        $calls = 0;

        Http::fake(function ($request, $options) use (&$calls) {
            $calls++;
            $this->assertSame('add', $request['action']);
            $this->assertEquals(180, $options['timeout']);
            $this->assertEquals(10, $options['connect_timeout']);

            return Http::response(['order' => '12345']);
        });

        $provider = new StandardSmmProvider(
            'https://provider.example/api',
            'fake-key'
        );

        $result = $provider->createOrder(
            '123', 'https://example.com/profile', 100
        );

        $this->assertEquals('12345', $result['order']);
        $this->assertSame(1, $calls);
    }

    public function test_standard_read_timeout(): void
    {
        $calls = 0;

        Http::fake(function ($request, $options) use (&$calls) {
            $calls++;
            $this->assertSame('balance', $request['action']);
            $this->assertEquals(30, $options['timeout']);
            $this->assertEquals(10, $options['connect_timeout']);

            return Http::response([
                'balance' => '100000',
                'currency' => 'VND',
            ]);
        });

        $provider = new StandardSmmProvider(
            'https://provider.example/api',
            'fake-key'
        );

        $provider->balance();
        $this->assertSame(1, $calls);
    }

    public function test_mutations_do_not_retry(): void
    {
        $provider = new StandardSmmProvider(
            'https://provider.example/api',
            'fake-key'
        );

        $operations = [
            'add' => fn () => $provider->createOrder(
                '123', 'https://example.com/profile', 100
            ),
            'add_vip' => fn () => $provider->createVipOrder(
                '123', 'https://example.com/profile', 100, 30
            ),
            'cancel' => fn () => $provider->cancel('12345'),
            'refill' => fn () => $provider->refill('12345'),
        ];

        $calls = [];
        $expectedAction = null;

        Http::fake(function ($request, $options) use (
            &$calls,
            &$expectedAction
        ) {
            $action = $request['action'];

            $calls[$action] = ($calls[$action] ?? 0) + 1;

            $this->assertSame($expectedAction, $action);

            $this->assertEquals(
                in_array($action, ['add', 'add_vip'], true)
                    ? 180
                    : 30,
                $options['timeout']
            );

            $this->assertEquals(
                10,
                $options['connect_timeout']
            );

            throw new ConnectionException(
                'Simulated response timeout'
            );
        });

        foreach ($operations as $action => $operation) {
            $expectedAction = $action;

            try {
                $operation();
                $this->fail('Expected connection exception.');
            } catch (ConnectionException $e) {
                $this->assertSame(
                    'Simulated response timeout',
                    $e->getMessage()
                );
            }

            $this->assertSame(
                1,
                $calls[$action] ?? 0,
                $action
            );
        }

        $this->assertSame([
            'add' => 1,
            'add_vip' => 1,
            'cancel' => 1,
            'refill' => 1,
        ], $calls);
    }

    public function test_vietnamfb_create_timeout(): void
    {
        $calls = 0;

        Http::fake(function ($request, $options) use (&$calls) {
            $calls++;
            $this->assertEquals(180, $options['timeout']);
            $this->assertEquals(10, $options['connect_timeout']);

            throw new ConnectionException(
                'Simulated VietnamFB timeout'
            );
        });

        $provider = new VietnamFbProvider(
            'https://provider.example/api',
            'fake-key',
            'fake-user'
        );

        try {
            $provider->createOrder('BUFF_LIKE:1', '123456', 100);
            $this->fail('Expected connection exception.');
        } catch (ConnectionException $e) {
            $this->assertSame(
                'Simulated VietnamFB timeout',
                $e->getMessage()
            );
        }

        $this->assertSame(1, $calls);
    }
}
