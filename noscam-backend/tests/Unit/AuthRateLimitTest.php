<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthRateLimitTest extends TestCase
{
    private function limits(
        string $name,
        mixed $username,
        string $ip = '192.0.2.10'
    ): array {
        $request = Request::create(
            '/api/auth/register',
            'POST',
            ['username' => $username],
            [],
            [],
            ['REMOTE_ADDR' => $ip]
        );

        return RateLimiter::limiter($name)($request);
    }

    public function test_customer_username_variants_share_limit(): void
    {
        $first = $this->limits('customer-auth', 'Example');
        $second = $this->limits('customer-auth', ' example ');

        $this->assertCount(2, $first);
        $this->assertSame($first[0]->key, $second[0]->key);
        $this->assertSame(10, $first[0]->maxAttempts);
        $this->assertSame(60, $first[1]->maxAttempts);
    }

    public function test_customer_ip_limit_cannot_be_changed_by_username(): void
    {
        $first = $this->limits('customer-auth', 'first');
        $second = $this->limits('customer-auth', 'second');

        $this->assertNotSame($first[0]->key, $second[0]->key);
        $this->assertSame($first[1]->key, $second[1]->key);
    }

    public function test_admin_limits_are_separate_and_stricter(): void
    {
        $first = $this->limits('admin-login', 'Admin');
        $second = $this->limits('admin-login', ' admin ');

        $this->assertCount(2, $first);
        $this->assertSame($first[0]->key, $second[0]->key);
        $this->assertSame(5, $first[0]->maxAttempts);
        $this->assertSame(20, $first[1]->maxAttempts);
    }

    public function test_invalid_username_type_is_handled(): void
    {
        $limits = $this->limits(
            'customer-auth',
            ['invalid']
        );

        $this->assertCount(2, $limits);
        $this->assertSame(60, $limits[1]->maxAttempts);
    }

    public function test_different_ips_have_different_aggregate_keys(): void
    {
        $first = $this->limits(
            'customer-auth',
            'example',
            '192.0.2.10'
        );

        $second = $this->limits(
            'customer-auth',
            'example',
            '192.0.2.11'
        );

        $this->assertNotSame(
            $first[1]->key,
            $second[1]->key
        );
    }
}
