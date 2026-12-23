<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureWebsiteFeatureEnabled;
use App\Models\User;
use App\Services\Settings\WebsiteFeaturePolicy;
use App\Services\Settings\WebsiteSettings;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class WebsiteFeaturePolicyTest extends TestCase
{
    use RefreshDatabase;

    private const FEATURES = [
        'registration',
        'orders',
        'social',
        'digital',
        'custom',
        'topup_requests',
        'community',
        'customer_chat',
    ];

    private function settings(): WebsiteSettings
    {
        return app(WebsiteSettings::class);
    }

    private function policy(): WebsiteFeaturePolicy
    {
        return app(WebsiteFeaturePolicy::class);
    }

    private function change(string $key, mixed $value): array
    {
        $admin = User::factory()->create(['role' => 'admin']);

        return $this->settings()->update(
            $key,
            $value,
            $this->settings()->all()[$key]['version'],
            $admin->id,
            'V13 regression test'
        );
    }

    public static function features(): array
    {
        return array_map(
            fn ($feature) => ['features.'.$feature],
            self::FEATURES
        );
    }

    public function test_default_public_availability(): void
    {
        $expected = ['maintenance.active' => false];

        foreach (self::FEATURES as $feature) {
            $expected['features.'.$feature] = true;
        }

        $this->assertSame(
            $expected,
            $this->policy()->publicAvailability()
        );

        $response = $this->getJson('/api/website-features');

        $response->assertOk()
            ->assertExactJson(['data' => $expected]);

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control', '')
        );
    }

    #[DataProvider('features')]
    public function test_switch_can_disable_and_reenable(
        string $key
    ): void {
        $this->assertNull(
            $this->policy()->blockedBy([$key])
        );

        $this->change($key, false);

        $this->assertSame(
            $key,
            $this->policy()->blockedBy([$key])
        );

        $this->assertFalse(
            $this->policy()->publicAvailability()[$key]
        );

        $this->change($key, true);

        $this->assertNull(
            $this->policy()->blockedBy([$key])
        );

        $this->assertTrue(
            $this->policy()->publicAvailability()[$key]
        );
    }

    public function test_parent_orders_switch(): void
    {
        $this->change('features.orders', false);

        $values = $this->policy()->publicAvailability();

        foreach (['orders', 'social', 'digital', 'custom'] as $feature) {
            $this->assertFalse($values['features.'.$feature]);
        }

        foreach ([
            'registration',
            'topup_requests',
            'community',
            'customer_chat',
        ] as $feature) {
            $this->assertTrue($values['features.'.$feature]);
        }

        foreach (['social', 'digital', 'custom'] as $feature) {
            $this->assertSame(
                'features.orders',
                $this->policy()->blockedBy([
                    'features.orders',
                    'features.'.$feature,
                ])
            );
        }
    }

    public function test_maintenance_blocks_all_new_actions(): void
    {
        $this->change('maintenance.active', true);

        $values = $this->policy()->publicAvailability();

        $this->assertTrue($values['maintenance.active']);

        foreach (self::FEATURES as $feature) {
            $key = 'features.'.$feature;

            $this->assertFalse($values[$key]);

            $this->assertSame(
                'maintenance.active',
                $this->policy()->blockedBy([$key])
            );
        }

        $response = $this->getJson('/api/website-features')
            ->assertOk();

        $this->assertSame(
            true,
            $response->json('data')['maintenance.active']
        );

        $this->getJson('/api/website-settings')
            ->assertOk();

        $this->change('maintenance.active', false);

        foreach (self::FEATURES as $feature) {
            $this->assertTrue(
                $this->policy()->publicAvailability()[
                    'features.'.$feature
                ]
            );
        }
    }

    public function test_maintenance_does_not_reset_disabled_switch(): void
    {
        $this->change('features.social', false);
        $this->change('maintenance.active', true);
        $this->change('maintenance.active', false);

        $this->assertFalse(
            $this->policy()->publicAvailability()['features.social']
        );

        $this->assertTrue(
            $this->policy()->publicAvailability()['features.digital']
        );
    }

    public function test_schedule_boundary_in_vietnam_timezone(): void
    {
        $schedule = '2027-01-01T10:00:00/2027-01-01T11:00:00';

        $this->assertFalse(
            $this->policy()->scheduleActive(
                $schedule,
                new DateTimeImmutable('2027-01-01T02:59:59Z')
            )
        );

        $this->assertTrue(
            $this->policy()->scheduleActive(
                $schedule,
                new DateTimeImmutable('2027-01-01T03:00:00Z')
            )
        );

        $this->assertTrue(
            $this->policy()->scheduleActive(
                $schedule,
                new DateTimeImmutable('2027-01-01T03:59:59Z')
            )
        );

        $this->assertFalse(
            $this->policy()->scheduleActive(
                $schedule,
                new DateTimeImmutable('2027-01-01T04:00:00Z')
            )
        );
    }

    public function test_scheduled_maintenance(): void
    {
        $this->change(
            'schedule.maintenance',
            '2027-01-01T10:00:00/2027-01-01T11:00:00'
        );

        $during = new DateTimeImmutable('2027-01-01T03:30:00Z');
        $after = new DateTimeImmutable('2027-01-01T04:00:00Z');

        $this->assertSame(
            'schedule.maintenance',
            $this->policy()->blockedBy(
                ['features.registration'],
                $during
            )
        );

        $this->assertTrue(
            $this->policy()->publicAvailability($during)[
                'maintenance.active'
            ]
        );

        $this->assertNull(
            $this->policy()->blockedBy(
                ['features.registration'],
                $after
            )
        );
    }

    #[DataProvider('features')]
    public function test_individual_feature_schedule(
        string $key
    ): void {
        $scheduleKey = 'schedule.'.substr($key, 9);

        $this->change(
            $scheduleKey,
            '2027-01-01T10:00:00/2027-01-01T11:00:00'
        );

        $during = new DateTimeImmutable('2027-01-01T03:30:00Z');
        $after = new DateTimeImmutable('2027-01-01T04:00:00Z');

        $this->assertSame(
            $scheduleKey,
            $this->policy()->blockedBy([$key], $during)
        );

        $this->assertFalse(
            $this->policy()->publicAvailability($during)[$key]
        );

        $this->assertNull(
            $this->policy()->blockedBy([$key], $after)
        );
    }

    public function test_middleware_blocks_before_controller(): void
    {
        $this->change('features.social', false);

        $called = false;

        $response = app(EnsureWebsiteFeatureEnabled::class)->handle(
            Request::create('/api/social/orders', 'POST'),
            function () use (&$called) {
                $called = true;

                return response()->json(['ok' => true]);
            },
            'features.orders',
            'features.social'
        );

        $this->assertFalse($called);
        $this->assertSame(503, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);

        $this->assertSame(
            'WEBSITE_FEATURE_DISABLED',
            $data['code']
        );

        $this->assertSame(
            'features.social',
            $data['feature']
        );

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control', '')
        );
    }

    public function test_middleware_allows_enabled_action(): void
    {
        $called = false;

        $response = app(EnsureWebsiteFeatureEnabled::class)->handle(
            Request::create('/api/social/orders', 'POST'),
            function () use (&$called) {
                $called = true;

                return response()->json(['ok' => true]);
            },
            'features.orders',
            'features.social'
        );

        $this->assertTrue($called);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_maintenance_error_code(): void
    {
        $this->change('maintenance.active', true);

        $response = app(EnsureWebsiteFeatureEnabled::class)->handle(
            Request::create('/api/auth/register', 'POST'),
            fn () => response()->json(['ok' => true]),
            'features.registration'
        );

        $this->assertSame(503, $response->getStatusCode());

        $this->assertSame(
            'WEBSITE_MAINTENANCE',
            json_decode($response->getContent(), true)['code']
        );
    }

    public function test_registration_http_route_is_guarded(): void
    {
        $this->change('features.registration', false);

        $this->postJson('/api/auth/register', [])
            ->assertStatus(503)
            ->assertJsonPath(
                'code',
                'WEBSITE_FEATURE_DISABLED'
            );

        $this->change('features.registration', true);

        $this->postJson('/api/auth/register', [])
            ->assertUnprocessable();
    }

    public function test_history_and_restore_preserve_versions(): void
    {
        $key = 'features.social';

        $change = $this->change($key, false);

        $this->assertSame(1, $change['version']);

        $revision = DB::table('website_setting_revisions')
            ->where('setting_key', $key)
            ->first();

        $this->assertNotNull($revision);

        $admin = User::factory()->create(['role' => 'admin']);

        $restored = $this->settings()->restore(
            $key,
            $revision->id,
            1,
            $admin->id,
            'V13 restore regression test'
        );

        $this->assertTrue($restored['value']);
        $this->assertSame(2, $restored['version']);

        $this->assertSame(
            2,
            DB::table('website_setting_revisions')
                ->where('setting_key', $key)
                ->count()
        );
    }
}
