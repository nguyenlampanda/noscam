<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicSpaHttpStatusTest extends TestCase
{
    private string $spaPath;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'seo_spa_test',

            'database.connections.seo_spa_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],

            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);

        DB::purge('seo_spa_test');

        $db = DB::connection();

        $this->assertSame(
            'sqlite',
            $db->getDriverName()
        );

        $this->assertSame(
            ':memory:',
            $db->getDatabaseName()
        );

        foreach ([
            new \App\Models\DigitalService(),
            new \App\Models\Mediator(),
        ] as $model) {
            $this->assertSame(
                'sqlite',
                $model->getConnection()->getDriverName()
            );

            $this->assertSame(
                ':memory:',
                $model->getConnection()->getDatabaseName()
            );
        }

        $this->spaPath = tempnam(
            sys_get_temp_dir(),
            'noscam-spa-'
        );

        File::put(
            $this->spaPath,
            '<!doctype html><html><head>'
            .'<meta name="robots" content="noindex, follow">'
            .'</head><body><div id="root"></div>'
            .'</body></html>'
        );

        config([
            'public_spa.path' => $this->spaPath,
        ]);

        $db->statement(
            'CREATE TABLE digital_services (
                id INTEGER PRIMARY KEY,
                is_active BOOLEAN,
                pricing_type VARCHAR(30),
                price_vnd INTEGER
            )'
        );

        $db->table('digital_services')->insert([
            [
                'id' => 1,
                'is_active' => true,
                'pricing_type' => 'fixed',
                'price_vnd' => 50000,
            ],
            [
                'id' => 2,
                'is_active' => true,
                'pricing_type' => 'quote',
                'price_vnd' => null,
            ],
            [
                'id' => 3,
                'is_active' => false,
                'pricing_type' => 'fixed',
                'price_vnd' => 50000,
            ],
        ]);

        $db->statement(
            'CREATE TABLE mediators (
                id INTEGER PRIMARY KEY,
                code VARCHAR(100),
                is_public BOOLEAN,
                status VARCHAR(30)
            )'
        );

        $db->table('mediators')->insert([
            [
                'id' => 1,
                'code' => 'SEO-TEST-PUBLIC',
                'is_public' => true,
                'status' => 'active',
            ],
            [
                'id' => 2,
                'code' => 'SEO-TEST-PRIVATE',
                'is_public' => false,
                'status' => 'active',
            ],
            [
                'id' => 3,
                'code' => 'SEO-TEST-REMOVED',
                'is_public' => true,
                'status' => 'removed',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->spaPath)) {
            File::delete($this->spaPath);
        }

        DB::disconnect('seo_spa_test');

        parent::tearDown();
    }

    private function assertSpa(
        string $url,
        int $status
    ): void {
        $response = $this->get($url);

        $response
            ->assertStatus($status)
            ->assertHeader(
                'X-Robots-Tag',
                'noindex, follow'
            )
            ->assertSee(
                '<div id="root"></div>',
                false
            );

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get(
                'Cache-Control',
                ''
            )
        );

        $this->assertSame(
            File::get($this->spaPath),
            $response->getContent()
        );
    }

    public function test_active_fixed_service(): void
    {
        $this->assertSpa('/digital-services/1', 200);
    }

    public function test_active_quote_service(): void
    {
        $this->assertSpa('/digital-services/2', 200);
    }

    public function test_inactive_service(): void
    {
        $this->assertSpa('/digital-services/3', 404);
    }

    public function test_unknown_service(): void
    {
        $this->assertSpa(
            '/digital-services/999999999',
            404
        );
    }

    public function test_invalid_service_id(): void
    {
        $this->get('/digital-services/not-a-number')
            ->assertNotFound();
    }

    public function test_public_mediator(): void
    {
        $this->assertSpa(
            '/mediators/SEO-TEST-PUBLIC',
            200
        );
    }

    public function test_lowercase_mediator(): void
    {
        $this->assertSpa(
            '/mediators/seo-test-public',
            200
        );
    }

    public function test_private_mediator(): void
    {
        $this->assertSpa(
            '/mediators/SEO-TEST-PRIVATE',
            404
        );
    }

    public function test_unknown_mediator(): void
    {
        $this->assertSpa(
            '/mediators/SEO-TEST-MISSING',
            404
        );
    }

    public function test_existing_removed_policy(): void
    {
        $this->assertSpa(
            '/mediators/SEO-TEST-REMOVED',
            200
        );
    }

    public function test_query_string_preserved(): void
    {
        $this->assertSpa(
            '/digital-services/1?utm_source=seo-test',
            200
        );
    }

    public function test_head_request(): void
    {
        $this->call(
            'HEAD',
            '/digital-services/1'
        )
            ->assertOk()
            ->assertHeader(
                'X-Robots-Tag',
                'noindex, follow'
            );
    }

    public function test_service_status_changes(): void
    {
        $this->assertSpa('/digital-services/1', 200);

        DB::table('digital_services')
            ->where('id', 1)
            ->update(['is_active' => false]);

        $this->assertSpa('/digital-services/1', 404);

        DB::table('digital_services')
            ->where('id', 1)
            ->update(['is_active' => true]);

        $this->assertSpa('/digital-services/1', 200);
    }

    public function test_mediator_visibility_changes(): void
    {
        $url = '/mediators/SEO-TEST-PUBLIC';

        $this->assertSpa($url, 200);

        DB::table('mediators')
            ->where('id', 1)
            ->update(['is_public' => false]);

        $this->assertSpa($url, 404);
    }

    public function test_missing_spa_returns_503(): void
    {
        config([
            'public_spa.path' =>
                $this->spaPath.'.missing',
        ]);

        $this->get('/digital-services/1')
            ->assertStatus(503);
    }

    public function test_existing_seo_routes(): void
    {
        $routes = app('router')->getRoutes();

        foreach ([
            '/blog' => 'blog',
            '/sitemap.xml' => 'sitemap',
            '/tang-follow-facebook' => 'article',
        ] as $url => $method) {
            $route = $routes->match(
                \Illuminate\Http\Request::create(
                    $url,
                    'GET'
                )
            );

            $this->assertSame(
                \App\Http\Controllers\Api\PublicSeoController::class.'@'.$method,
                $route->getActionName()
            );
        }
    }
}
