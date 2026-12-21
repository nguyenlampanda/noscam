<?php

namespace Tests\Unit;

use App\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Tests\TestCase;

class RegistrationTrimStringsTest extends TestCase
{
    public function test_registration_preserves_only_username_exception(): void
    {
        $middleware = new TrimStrings();

        $request = Request::create(
            '/api/auth/register',
            'POST',
            [
                'username' => ' testuser ',
                'name' => ' Test User ',
                'email' => ' test@example.com ',
                'password' => ' secret ',
            ]
        );

        $middleware->handle($request, function ($request) {
            $this->assertSame(
                ' testuser ',
                $request->input('username')
            );

            $this->assertSame(
                'Test User',
                $request->input('name')
            );

            $this->assertSame(
                'test@example.com',
                $request->input('email')
            );

            $this->assertSame(
                ' secret ',
                $request->input('password')
            );

            return response('OK');
        });
    }

    public function test_registration_exception_does_not_leak_into_login(): void
    {
        $middleware = new TrimStrings();

        $registration = Request::create(
            '/api/auth/register',
            'POST',
            ['username' => ' testuser ']
        );

        $middleware->handle(
            $registration,
            fn () => response('OK')
        );

        $login = Request::create(
            '/api/auth/login',
            'POST',
            ['username' => ' testuser ']
        );

        $middleware->handle($login, function ($request) {
            $this->assertSame(
                'testuser',
                $request->input('username')
            );

            return response('OK');
        });
    }
}
