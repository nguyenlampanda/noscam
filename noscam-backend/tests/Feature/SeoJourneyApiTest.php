<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeoJourneyApiTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase()
    {
        if (
            config('database.default') !== 'sqlite'
            || config(
                'database.connections.sqlite.database'
            ) !== ':memory:'
        ) {
            throw new \RuntimeException(
                'Tests require in-memory SQLite.'
            );
        }
    }

    public function test_admin_receives_actual_journey_contract(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this
            ->actingAs($admin, 'sanctum')
            ->getJson(
                '/api/admin/control-center/search-console?days=7'
            );

        $response->assertOk();

        $response->assertJsonPath(
            'data.attribution.available',
            true
        );

        $response->assertJsonPath(
            'data.attribution.data.journey.available',
            true
        );

        $response->assertJsonPath(
            'data.attribution.data.journey.status',
            'no_observed_cta'
        );

        $response->assertJsonPath(
            'data.attribution.data.journey.all_sources.cta_sessions',
            0
        );

        $response->assertJsonPath(
            'data.attribution.data.journey.all_sources.registration_conversion_pct',
            null
        );

        $response->assertJsonPath(
            'data.attribution.data.journey.coverage.raw_cloudflare_included',
            false
        );

        $response->assertJsonStructure([
            'data' => [
                'performance' => [
                    'available',
                    'stale',
                ],
                'attribution' => [
                    'available',
                    'data' => [
                        'journey' => [
                            'available',
                            'all_sources',
                            'google_organic',
                            'coverage',
                            'pages',
                            'sources',
                            'positions',
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function test_guest_cannot_read_journey(): void
    {
        $this->getJson(
            '/api/admin/control-center/search-console?days=7'
        )->assertUnauthorized();
    }

    public function test_customer_cannot_read_journey(): void
    {
        $customer = User::factory()->create([
            'role' => 'user',
        ]);

        $this
            ->actingAs($customer, 'sanctum')
            ->getJson(
                '/api/admin/control-center/search-console?days=7'
            )
            ->assertForbidden();
    }
}
