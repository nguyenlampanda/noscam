<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Monitoring\SystemSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSystemMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private const URL =
        '/api/admin/control-center/system';

    public function test_guest_denied(): void
    {
        $this->getJson(self::URL)
            ->assertUnauthorized();
    }

    public function test_customer_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'customer'])
        );

        $this->getJson(self::URL)
            ->assertForbidden();
    }

    public function test_moderator_denied(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'moderator'])
        );

        $this->getJson(self::URL)
            ->assertForbidden();
    }

    public function test_admin_can_read_system(): void
    {
        Sanctum::actingAs(
            User::factory()->create(['role' => 'admin'])
        );

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'system',
                    'security',
                    'audit',
                ],
            ]);
    }

    public function test_missing_snapshot_is_unavailable(): void
    {
        $data = app(SystemSnapshot::class)
            ->read('/nonexistent/noscam-system.json');

        $this->assertFalse($data['available']);
        $this->assertTrue($data['stale']);
    }

    public function test_snapshot_freshness(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'noscam-');

        try {
            foreach ([0, 10] as $minutes) {
                file_put_contents($file, json_encode([
                    'checked_at' =>
                        now()->subMinutes($minutes)
                            ->toIso8601String(),
                    'services' => [],
                ]));

                $data = app(SystemSnapshot::class)
                    ->read($file);

                $this->assertTrue($data['available']);
                $this->assertSame(
                    $minutes > 3,
                    $data['stale']
                );
            }
        } finally {
            unlink($file);
        }
    }

    public function test_invalid_snapshot_is_unavailable(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'noscam-');

        try {
            file_put_contents($file, 'invalid json');

            $this->assertFalse(
                app(SystemSnapshot::class)
                    ->read($file)['available']
            );
        } finally {
            unlink($file);
        }
    }
}
