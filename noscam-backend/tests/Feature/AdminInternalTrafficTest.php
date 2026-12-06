<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\InternalTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminInternalTrafficTest extends TestCase
{
    use RefreshDatabase;

    private const URL =
        '/api/admin/control-center/internal-traffic';

    private function loginAs(string $role): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => $role])
        );
    }

    public function test_guest_is_denied(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_customer_is_denied(): void
    {
        $this->loginAs('customer');

        $this->getJson(self::URL)->assertForbidden();

        $this->postJson(self::URL.'/ips', [
            'ip' => '192.0.2.1',
            'label' => 'Test',
        ])->assertForbidden();
    }

    public function test_moderator_is_denied(): void
    {
        $this->loginAs('moderator');

        $this->getJson(self::URL)->assertForbidden();

        $this->postJson(
            self::URL.'/exclude-current'
        )->assertForbidden();
    }

    public function test_admin_can_manage_ips(): void
    {
        $this->loginAs('admin');

        $payload = [
            'ip' => '192.0.2.1',
            'label' => 'Internal test',
        ];

        $this->postJson(
            self::URL.'/ips', $payload
        )->assertOk();

        $this->postJson(
            self::URL.'/ips', $payload
        )->assertOk();

        $this->assertDatabaseCount(
            'monitoring_excluded_ips', 1
        );

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath(
                'data.excluded_ips.0.ip',
                '192.0.2.1'
            );

        $id = DB::table('monitoring_excluded_ips')
            ->value('id');

        $this->deleteJson(
            self::URL.'/ips/'.$id
        )->assertOk();

        $this->assertDatabaseCount(
            'monitoring_excluded_ips', 0
        );
    }

    public function test_invalid_ip_is_rejected(): void
    {
        $this->loginAs('admin');

        $this->postJson(self::URL.'/ips', [
            'ip' => 'invalid-ip',
            'label' => 'Invalid',
        ])->assertUnprocessable();
    }

    public function test_internal_ip_is_detected(): void
    {
        DB::table('monitoring_excluded_ips')->insert([
            'ip' => '192.0.2.1',
            'label' => 'Internal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create(
            '/',
            'GET',
            [],
            [],
            [],
            ['REMOTE_ADDR' => '192.0.2.1']
        );

        $this->assertTrue(
            app(InternalTraffic::class)
                ->isInternal($request)
        );
    }

    public function test_forged_header_is_not_trusted(): void
    {
        DB::table('monitoring_excluded_ips')->insert([
            'ip' => '192.0.2.1',
            'label' => 'Internal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create(
            '/',
            'GET',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => '192.0.2.2',
                'HTTP_CF_CONNECTING_IP' => '192.0.2.1',
                'HTTP_X_FORWARDED_FOR' => '192.0.2.1',
            ]
        );

        $this->assertFalse(
            app(InternalTraffic::class)
                ->isInternal($request)
        );
    }

    public function test_ipv6_normalization(): void
    {
        $traffic = app(InternalTraffic::class);

        $this->assertSame(
            '2001:db8::1',
            $traffic->normalize('2001:0db8:0:0:0:0:0:1')
        );

        $this->assertSame(
            '192.0.2.1',
            $traffic->normalize('::ffff:192.0.2.1')
        );
    }

    public function test_admin_session_is_internal(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
        ]);

        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);

        $this->assertTrue(
            app(InternalTraffic::class)
                ->isInternal($request)
        );
    }

    public function test_local_ip_cannot_be_auto_excluded(): void
    {
        $this->loginAs('admin');

        $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
        ])->postJson(
            self::URL.'/exclude-current'
        )->assertUnprocessable();
    }
}
