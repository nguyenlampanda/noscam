<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminWebsiteHealthTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/control-center/health';

    public function test_guest_denied(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_customer_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'customer'])
        );

        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_moderator_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'moderator'])
        );

        $this->getJson(self::URL)->assertForbidden();
    }

    public function test_admin_can_read_health(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath(
                'data.database.status',
                'reachable'
            )
            ->assertJsonStructure([
                'data' => [
                    'checked_at',
                    'server',
                    'database',
                    'queue',
                    'business',
                    'providers',
                    'warnings',
                ],
            ]);
    }

    public function test_registration_count_excludes_admin(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        User::factory()->create(['role' => 'customer']);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath(
                'data.business.registrations_today',
                1
            );
    }
}
