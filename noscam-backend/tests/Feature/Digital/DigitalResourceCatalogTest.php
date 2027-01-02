<?php

namespace Tests\Feature\Digital;

use App\Models\User;
use App\Services\DigitalOfficialPricing;
use App\Services\DigitalResourceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class DigitalResourceCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(string $role = 'admin'): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => $role]));
    }

    private function catalog(int $price, bool $inStock = true): array
    {
        return ['success' => true, 'sales_open' => true, 'total' => 1, 'products' => [[
            'product_id' => 'demo-adobe',
            'name' => 'Adobe All Apps 1 tháng',
            'category_key' => 'adobe',
            'price' => $price,
            'in_stock' => $inStock,
            'available_stock' => $inStock ? 14 : 0,
            'currency' => 'VND',
        ]]];
    }

    public function test_catalog_sync_keeps_admin_prices_and_does_not_create_public_services(): void
    {
        $this->loginAs();
        config(['services.trungtammmo_resources.key' => 'test-only']);
        Http::preventStrayRequests();
        Http::fake([DigitalResourceProvider::BASE.'/catalog' => Http::sequence()->push($this->catalog(100000))->push($this->catalog(120000, false))]);
        $this->postJson('/api/admin/digital/resources/sync')->assertOk()->assertJsonPath('synced', 1);
        $id = DB::table('digital_provider_resources')->value('id');
        $this->putJson("/api/admin/digital/resources/{$id}/pricing", [
            'sell_vnd' => 300000, 'official_vnd' => 400000,
            'official_url' => 'https://www.adobe.com/vn_vi/creativecloud/pro/plans.html',
            'official_plan' => 'Giá giả lập kiểm thử', 'official_confirmed' => true,
        ])->assertOk();
        $this->postJson('/api/admin/digital/resources/sync')->assertOk();
        $this->assertDatabaseHas('digital_provider_resources', ['id' => $id, 'cost_vnd' => 120000, 'sell_vnd' => 300000, 'official_vnd' => 400000, 'available' => false]);
        $this->assertDatabaseCount('digital_provider_resources', 1);
        $this->assertDatabaseCount('digital_services', 0);
        $this->getJson('/api/admin/digital/resources')->assertOk()
            ->assertJsonPath('resources.data.0.official_reference.plan', 'Creative Cloud Pro cá nhân')
            ->assertJsonMissing(['key' => 'test-only']);
        Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'test-only') && $request->method() === 'GET');
        Http::assertSentCount(2);
    }

    public function test_invalid_catalog_does_not_import_or_overwrite(): void
    {
        $this->loginAs();
        config(['services.trungtammmo_resources.key' => 'test-only']);
        Http::preventStrayRequests();
        $bad = $this->catalog(100000);
        $bad['total'] = 4;
        Http::fake([DigitalResourceProvider::BASE.'/catalog' => Http::response($bad)]);
        $this->postJson('/api/admin/digital/resources/sync')->assertUnprocessable();
        $this->assertDatabaseCount('digital_provider_resources', 0);
    }

    public function test_moderator_and_guest_cannot_access_resources(): void
    {
        $this->getJson('/api/admin/digital/resources')->assertUnauthorized();
        $this->loginAs('moderator');
        $this->getJson('/api/admin/digital/resources')->assertForbidden();
        $this->postJson('/api/admin/digital/resources/sync')->assertForbidden();
    }

    public function test_official_price_requires_source_and_plan(): void
    {
        $this->loginAs();
        $this->putJson('/api/admin/digital/resources/1/pricing', ['official_vnd' => 400000])
            ->assertUnprocessable()->assertJsonValidationErrors(['official_url', 'official_plan', 'official_confirmed']);
    }

    public function test_buy_is_disabled_and_never_calls_supplier(): void
    {
        config(['services.trungtammmo_resources.key' => 'test-only', 'services.trungtammmo_resources.purchases_enabled' => false]);
        Http::fake();
        try {
            app(DigitalResourceProvider::class)->buy('demo', 100000, 'test-key');
            $this->fail('Purchase should be disabled.');
        } catch (RuntimeException) {
            Http::assertNothingSent();
        }
    }

    public function test_missing_key_cannot_send_request(): void
    {
        $this->loginAs();
        config(['services.trungtammmo_resources.key' => null]);
        Http::fake();
        $this->postJson('/api/admin/digital/resources/sync')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_official_references_are_dated_and_not_automatically_verified(): void
    {
        $adobe = DigitalOfficialPricing::reference('Adobe All Apps 1 Tháng', 'adobe');
        $this->assertSame(890538, $adobe['amount_vnd']);
        $this->assertSame(26200, $adobe['fx_rate']);
        $this->assertStringContainsString('cam kết năm', $adobe['terms']);

        $spotify = DigitalOfficialPricing::reference('Spotify Premium 3M | FW', 'spotify');
        $this->assertSame(195000, $spotify['amount_vnd']);
        $this->assertNull($spotify['fx_rate']);

        $canva = DigitalOfficialPricing::reference('Canva Pro Nonprofits 1M', 'canva');
        $this->assertSame(0, $canva['amount_vnd']);
        $this->assertNotNull(DigitalOfficialPricing::reviewReason('Canva Pro Nonprofits 1M'));

        $api = DigitalOfficialPricing::reference('API Codex Plus 120$ Credit', 'chatgpt');
        $this->assertNull($api['amount_vnd']);
        $this->assertSame('source_only', $api['kind']);
        $this->assertSame('chatgpt', DigitalOfficialPricing::category('Slot ChatGPT Business', 'chat-gpt'));
        $this->assertSame('capcut-pro', DigitalOfficialPricing::category('CapCut Pro 1M', 'capcut'));
        $this->assertSame('adobe', DigitalOfficialPricing::category('Adobe Express 12 tháng', 'other'));
    }

    public function test_zero_balance_is_a_valid_read_only_response(): void
    {
        $this->loginAs();
        config(['services.trungtammmo_resources.key' => 'test-only']);
        Http::preventStrayRequests();
        Http::fake([DigitalResourceProvider::BASE.'/balance' => Http::response(['success' => true, 'balance' => 0, 'currency' => 'VND'])]);
        $this->getJson('/api/admin/digital/resources/balance')->assertOk()->assertJsonPath('balance', 0);
        Http::assertSent(fn ($request) => $request->method() === 'GET');
    }
}
