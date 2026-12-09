<?php

namespace Tests\Feature\CustomerHomepage;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPreferenceTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/customer/preferences';

    private function customer(string $role = 'user'): User
    {
        return User::factory()->create([
            'username' => 'pref_'.Str::random(12),
            'role' => $role,
        ]);
    }

    private function service(bool $active = true): int
    {
        return DB::table('social_services')->insertGetId([
            'code' => 'PREF-'.Str::random(12),
            'name' => 'Test Instagram Follow',
            'platform' => 'instagram',
            'category' => 'follow',
            'min_quantity' => 10,
            'max_quantity' => 10000,
            'sell_price_per_1000' => 50000,
            'is_active' => $active,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function link(array $extra = []): array
    {
        return array_merge([
            'label' => 'Instagram cá nhân',
            'platform' => 'instagram',
            'target' => 'https://www.instagram.com/test-account/',
        ], $extra);
    }

    public function test_guest_cannot_read_or_write_preferences(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $this->putJson(self::API.'/favorites/1')->assertUnauthorized();
        $this->deleteJson(self::API.'/favorites/1')->assertUnauthorized();
        $this->postJson(self::API.'/links', $this->link())->assertUnauthorized();
        $this->deleteJson(self::API.'/links/1')->assertUnauthorized();
        $this->putJson(self::API.'/recent/1')->assertUnauthorized();
        $this->deleteJson(self::API.'/recent')->assertUnauthorized();
    }

    public function test_admin_cannot_access_customer_preferences(): void
    {
        Sanctum::actingAs($this->customer('admin'));

        $this->getJson(self::API)->assertForbidden();
        $this->postJson(self::API.'/links', $this->link())
            ->assertForbidden();
    }

    public function test_new_customer_has_empty_private_preferences(): void
    {
        Sanctum::actingAs($this->customer());

        $response = $this->getJson(self::API)
            ->assertOk()
            ->assertJsonCount(0, 'data.favorites')
            ->assertJsonCount(0, 'data.saved_links')
            ->assertJsonCount(0, 'data.recent_services');

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control')
        );
    }

    public function test_favorite_is_idempotent_and_removable(): void
    {
        Sanctum::actingAs($this->customer());

        $id = $this->service();

        $this->putJson(self::API.'/favorites/'.$id)->assertOk();
        $this->putJson(self::API.'/favorites/'.$id)->assertOk();

        $this->assertDatabaseCount('customer_favorite_services', 1);

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('data.favorites.0.id', $id);

        $this->deleteJson(self::API.'/favorites/'.$id)->assertOk();

        $this->assertDatabaseCount('customer_favorite_services', 0);
    }

    public function test_inactive_service_cannot_be_added(): void
    {
        Sanctum::actingAs($this->customer());

        $id = $this->service(false);

        $this->putJson(self::API.'/favorites/'.$id)
            ->assertUnprocessable();

        $this->putJson(self::API.'/recent/'.$id)
            ->assertUnprocessable();
    }

    public function test_preferences_are_isolated_between_accounts(): void
    {
        $owner = $this->customer();
        $other = $this->customer();

        $serviceId = $this->service();

        Sanctum::actingAs($owner);

        $this->putJson(self::API.'/favorites/'.$serviceId)->assertOk();
        $this->putJson(self::API.'/recent/'.$serviceId)->assertOk();

        $linkId = $this->postJson(self::API.'/links', $this->link())
            ->assertOk()
            ->json('data.id');

        Sanctum::actingAs($other);

        $this->getJson(self::API.'?user_id='.$owner->id)
            ->assertOk()
            ->assertJsonCount(0, 'data.favorites')
            ->assertJsonCount(0, 'data.recent_services')
            ->assertJsonCount(0, 'data.saved_links');

        $this->deleteJson(self::API.'/links/'.$linkId)
            ->assertNotFound();

        $this->deleteJson(self::API.'/favorites/'.$serviceId)
            ->assertOk();

        $this->deleteJson(self::API.'/recent')->assertOk();

        $this->assertDatabaseCount('customer_favorite_services', 1);
        $this->assertDatabaseCount('customer_recent_services', 1);
        $this->assertDatabaseCount('customer_saved_links', 1);
    }

    public function test_duplicate_link_is_not_created(): void
    {
        Sanctum::actingAs($this->customer());

        $first = $this->postJson(self::API.'/links', $this->link())
            ->assertOk()
            ->json('data.id');

        $second = $this->postJson(self::API.'/links', $this->link())
            ->assertOk()
            ->json('data.id');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('customer_saved_links', 1);

        $this->deleteJson(self::API.'/links/'.$first)->assertOk();

        $this->assertDatabaseCount('customer_saved_links', 0);
    }

    public function test_unsafe_link_schemes_are_rejected(): void
    {
        Sanctum::actingAs($this->customer());

        foreach ([
            'javascript:alert(1)',
            'data:text/html,test',
            'file:///etc/passwd',
            'https://user:password@example.com',
            '<script>alert(1)</script>',
        ] as $target) {
            $this->postJson(
                self::API.'/links',
                $this->link(['target' => $target])
            )->assertUnprocessable();
        }

        $this->assertDatabaseCount('customer_saved_links', 0);
    }

    public function test_saved_link_limit(): void
    {
        $user = $this->customer();

        Sanctum::actingAs($user);

        for ($i = 1; $i <= 30; $i++) {
            DB::table('customer_saved_links')->insert([
                'user_id' => $user->id,
                'label' => 'Account '.$i,
                'target' => 'account'.$i,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->postJson(self::API.'/links', $this->link())
            ->assertUnprocessable();

        $this->assertDatabaseCount('customer_saved_links', 30);
    }

    public function test_favorite_limit(): void
    {
        $user = $this->customer();

        Sanctum::actingAs($user);

        for ($i = 0; $i < 50; $i++) {
            DB::table('customer_favorite_services')->insert([
                'user_id' => $user->id,
                'social_service_id' => $this->service(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->putJson(self::API.'/favorites/'.$this->service())
            ->assertUnprocessable();

        $this->assertDatabaseCount('customer_favorite_services', 50);
    }

    public function test_recent_services_are_bounded_and_clearable(): void
    {
        Sanctum::actingAs($this->customer());

        for ($i = 0; $i < 21; $i++) {
            $this->travel(1)->seconds();

            $id = $this->service();

            $this->putJson(self::API.'/recent/'.$id)->assertOk();
        }

        $this->assertDatabaseCount('customer_recent_services', 20);

        $this->putJson(self::API.'/recent/'.$id)->assertOk();

        $this->assertDatabaseCount('customer_recent_services', 20);

        $this->getJson(self::API)
            ->assertOk()
            ->assertJsonPath('data.recent_services.0.id', $id);

        $this->deleteJson(self::API.'/recent')->assertOk();

        $this->assertDatabaseCount('customer_recent_services', 0);
    }

    public function test_preferences_do_not_create_financial_records(): void
    {
        Sanctum::actingAs($this->customer());

        $id = $this->service();

        $this->putJson(self::API.'/favorites/'.$id)->assertOk();
        $this->putJson(self::API.'/recent/'.$id)->assertOk();
        $this->postJson(self::API.'/links', $this->link())->assertOk();

        foreach ([
            'wallet_transactions',
            'wallet_topups',
            'social_orders',
            'digital_orders',
            'custom_service_orders',
        ] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_saved_links_preserve_case_sensitive_paths(): void
    {
        $user = \App\Models\User::factory()->create([
            'role' => 'user',
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($user);

        $url = '/api/customer/preferences/links';

        foreach (['AbCd123', 'abcd123', 'AbCd123'] as $path) {
            $this->postJson($url, [
                'label' => 'QA link',
                'platform' => 'youtube',
                'target' => 'https://youtu.be/'.$path,
            ])->assertOk();
        }

        $this->assertDatabaseCount('customer_saved_links', 2);

        $this->getJson('/api/customer/preferences')
            ->assertOk()
            ->assertJsonCount(2, 'data.saved_links');
    }

}
