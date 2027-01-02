<?php

namespace Tests\Feature\Digital;

use App\Models\DigitalResourceCredential;
use App\Models\User;
use App\Services\DigitalResourceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DigitalResourceConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/admin/digital/resources/configuration';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.trungtammmo_resources.key' => null, 'services.trungtammmo_resources.purchases_enabled' => false]);
        Http::preventStrayRequests();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_admin_can_save_verified_encrypted_key_and_use_it_for_catalog_and_balance(): void
    {
        $key = 'fixture-resource-key';
        Http::fake([
            DigitalResourceProvider::BASE.'/balance' => Http::response(['success' => true, 'balance' => 0, 'currency' => 'VND']),
            DigitalResourceProvider::BASE.'/catalog' => Http::response(['success' => true, 'sales_open' => true, 'total' => 0, 'products' => []]),
        ]);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('configured', false);
        $this->putJson(self::ENDPOINT, ['api_key' => $key])->assertOk()->assertJsonPath('configured', true)->assertDontSee($key);
        $this->assertNotSame($key, DB::table('digital_resource_credentials')->value('api_key'));
        $this->assertSame($key, DigitalResourceCredential::findOrFail(1)->api_key);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('configured', true)->assertJsonPath('purchases_enabled', false)->assertDontSee($key);
        $this->getJson('/api/admin/digital/resources/balance')->assertOk()->assertJsonPath('balance', 0);
        $this->postJson('/api/admin/digital/resources/sync')->assertOk()->assertJsonPath('synced', 0);
        Http::assertSentCount(3);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('GET', $request->method());
            $this->assertTrue($request->hasHeader('x-api-key', $key));
        }
    }

    public function test_invalid_key_does_not_replace_existing_credential_and_env_remains_fallback(): void
    {
        config(['services.trungtammmo_resources.key' => 'fixture-env-key']);
        Http::fake([DigitalResourceProvider::BASE.'/balance' => Http::response(['success' => false, 'code' => 'INVALID_API_KEY'], 401)]);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('configured', true)->assertDontSee('fixture-env-key');
        $this->putJson(self::ENDPOINT, ['api_key' => 'fixture-bad-key'])->assertUnprocessable()->assertDontSee('fixture-bad-key');
        $this->assertNull(DB::table('digital_resource_credentials')->value('api_key'));
    }

    public function test_key_change_is_blocked_while_purchases_enabled(): void
    {
        config(['services.trungtammmo_resources.purchases_enabled' => true]);
        Http::fake();
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('can_change_key', false);
        $this->putJson(self::ENDPOINT, ['api_key' => 'fixture-new-key'])->assertConflict();
        Http::assertNothingSent();
    }

    public function test_customer_and_moderator_cannot_read_or_save_key(): void
    {
        Http::fake();
        foreach (['user', 'moderator'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson(self::ENDPOINT)->assertForbidden();
            $this->putJson(self::ENDPOINT, ['api_key' => 'fixture-new-key'])->assertForbidden();
        }
        Http::assertNothingSent();
    }
}
