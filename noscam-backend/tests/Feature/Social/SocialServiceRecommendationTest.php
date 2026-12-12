<?php

namespace Tests\Feature\Social;

use App\Models\SocialProvider;
use App\Models\SocialProviderService;
use App\Models\SocialService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocialServiceRecommendationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        Sanctum::actingAs(
            User::factory()->create([
                'role' => 'admin',
            ]),
            ['*']
        );
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'TEST-RECOMMENDATION',
            'platform' => 'instagram',
            'category' => 'follow',
            'name' => 'Instagram Recommendation Test',
            'description' => null,
            'sell_price_per_1000' => 150000,
            'min_quantity' => 100,
            'max_quantity' => 1000,
            'is_active' => true,
            'sort_order' => 0,
        ], $overrides);
    }

    private function source(): SocialProviderService
    {
        $provider = SocialProvider::create([
            'name' => 'Recommendation Test Provider',
            'slug' => 'recommendation-test-provider',
            'driver' => 'vietnamfb_v2',
            'api_url' => 'https://example.com/api/v2',
            'status' => 'active',
            'currency' => 'VND',
            'exchange_rate_to_vnd' => 1,
            'price_multiplier' => 1,
        ]);

        return SocialProviderService::create([
            'social_provider_id' => $provider->id,
            'provider_service_id' => 'TEST-RECOMMENDATION-001',
            'provider_service_name' => 'Instagram Followers Test',
            'cost_price_per_1000' => 50000,
            'min_quantity' => 100,
            'max_quantity' => 1000,
            'provider_availability' => 'available',
            'provider_data' => [
                'min' => 100,
                'max' => 1000,
            ],
            'priority' => 100,
            'is_active' => true,
        ]);
    }

    public function test_default_is_false(): void
    {
        $service = SocialService::create(
            $this->payload()
        );

        $this->assertFalse(
            $service->fresh()->is_recommended
        );
    }

    public function test_admin_can_create_recommended_service(): void
    {
        $this->postJson(
            '/api/admin/social/services',
            $this->payload([
                'is_recommended' => true,
            ])
        )
            ->assertCreated()
            ->assertJsonPath('data.is_recommended', true);

        $this->assertDatabaseHas('social_services', [
            'code' => 'TEST-RECOMMENDATION',
            'is_recommended' => true,
        ]);
    }

    public function test_admin_create_without_flag_defaults_false(): void
    {
        $this->postJson(
            '/api/admin/social/services',
            $this->payload()
        )
            ->assertCreated()
            ->assertJsonPath('data.is_recommended', false);
    }

    public function test_admin_can_enable_and_disable_recommendation(): void
    {
        $service = SocialService::create(
            $this->payload()
        );

        $url = "/api/admin/social/services/{$service->id}";

        $this->putJson($url, $this->payload([
            'is_recommended' => true,
        ]))
            ->assertOk()
            ->assertJsonPath('data.is_recommended', true);

        $this->assertTrue(
            $service->fresh()->is_recommended
        );

        $this->putJson($url, $this->payload([
            'is_recommended' => false,
        ]))
            ->assertOk()
            ->assertJsonPath('data.is_recommended', false);

        $this->assertFalse(
            $service->fresh()->is_recommended
        );

        $this->assertEquals(
            150000,
            $service->fresh()->sell_price_per_1000
        );

        $this->assertEquals(
            100,
            $service->fresh()->min_quantity
        );

        $this->assertEquals(
            1000,
            $service->fresh()->max_quantity
        );
    }

    public function test_omitted_flag_preserves_existing_value(): void
    {
        $service = SocialService::create(
            $this->payload([
                'is_recommended' => true,
            ])
        );

        $this->putJson(
            "/api/admin/social/services/{$service->id}",
            $this->payload([
                'name' => 'Updated Test Name',
            ])
        )->assertOk();

        $this->assertTrue(
            $service->fresh()->is_recommended
        );
    }

    public function test_invalid_flag_is_rejected(): void
    {
        $service = SocialService::create(
            $this->payload()
        );

        $this->putJson(
            "/api/admin/social/services/{$service->id}",
            $this->payload([
                'is_recommended' => 'invalid-value',
            ])
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('is_recommended');

        $this->assertFalse(
            $service->fresh()->is_recommended
        );
    }

    public function test_new_mapping_saves_recommendation(): void
    {
        $source = $this->source();

        $response = $this->postJson(
            "/api/admin/social/provider-services/{$source->id}/map",
            $this->payload([
                'is_recommended' => true,
                'priority' => 100,
            ])
        )
            ->assertOk()
            ->assertJsonPath('data.is_recommended', true);

        $service = SocialService::findOrFail(
            $response->json('data.id')
        );

        $this->assertTrue($service->is_recommended);

        $this->assertSame(
            $service->id,
            $source->fresh()->social_service_id
        );

        $this->assertEquals(
            100,
            $source->fresh()->priority
        );
    }

    public function test_new_mapping_without_flag_defaults_false(): void
    {
        $source = $this->source();

        $this->postJson(
            "/api/admin/social/provider-services/{$source->id}/map",
            $this->payload()
        )
            ->assertOk()
            ->assertJsonPath('data.is_recommended', false);
    }

    public function test_existing_mapping_preserves_recommendation(): void
    {
        $source = $this->source();

        $service = SocialService::create(
            $this->payload([
                'is_recommended' => true,
            ])
        );

        $this->postJson(
            "/api/admin/social/provider-services/{$source->id}/map",
            [
                'social_service_id' => $service->id,
                'is_recommended' => false,
            ]
        )->assertOk();

        $this->assertTrue(
            $service->fresh()->is_recommended
        );
    }

    public function test_invalid_mapping_flag_is_rejected(): void
    {
        $source = $this->source();

        $this->postJson(
            "/api/admin/social/provider-services/{$source->id}/map",
            $this->payload([
                'is_recommended' => 'invalid-value',
            ])
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('is_recommended');

        $this->assertNull(
            $source->fresh()->social_service_id
        );
    }

    public function test_admin_list_returns_recommendation(): void
    {
        $source = $this->source();

        $service = SocialService::create(
            $this->payload([
                'is_recommended' => true,
            ])
        );

        $source->update([
            'social_service_id' => $service->id,
        ]);

        $this->getJson(
            '/api/admin/social/provider-services'
        )
            ->assertOk()
            ->assertJsonPath(
                'data.0.service.is_recommended',
                true
            );
    }

    public function test_public_api_returns_boolean(): void
    {
        $source = $this->source();

        $service = SocialService::create(
            $this->payload([
                'is_recommended' => true,
            ])
        );

        $source->update([
            'social_service_id' => $service->id,
        ]);

        $this->getJson('/api/social/services')
            ->assertOk()
            ->assertJsonPath(
                'data.0.is_recommended',
                true
            );

        $this->getJson(
            "/api/social/services/{$service->id}"
        )
            ->assertOk()
            ->assertJsonPath(
                'data.is_recommended',
                true
            );

        $service->update([
            'is_recommended' => false,
        ]);

        $this->getJson('/api/social/services')
            ->assertOk()
            ->assertJsonPath(
                'data.0.is_recommended',
                false
            );
    }
}
