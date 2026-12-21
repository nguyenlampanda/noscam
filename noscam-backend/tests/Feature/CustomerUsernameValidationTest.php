<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerUsernameValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function registerUsername(mixed $username)
    {
        return $this->postJson('/api/auth/register', [
            'username' => $username,
            'password' => 'TestPassword123!',
            'password_confirmation' => 'TestPassword123!',
        ]);
    }

    public function test_valid_username_is_normalized(): void
    {
        $this->registerUsername('NoScam123')
            ->assertCreated()
            ->assertJsonPath('data.user.username', 'noscam123');

        $this->assertDatabaseHas('users', [
            'username' => 'noscam123',
        ]);
    }

    public function test_special_characters_are_rejected(): void
    {
        $invalid = [
            'noscam_123',
            'noscam.123',
            'noscam@123',
            'noscam-123',
            'noscam!123',
            'noscam 123',
            ' noscam123',
            'noscam123 ',
            "noscam123\n",
            "\tnoscam123",

            'nguyễn123',
            'abc/123',
            'abc+123',
            'abc#123',
            'abc😀',
            'abc<script>',
            "abc\n123",
            "abc\t123",
            "abc\u{200B}123",
        ];

        $before = User::count();

        foreach ($invalid as $username) {
            $this->registerUsername($username)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('username');
        }

        $this->assertSame($before, User::count());
    }

    public function test_invalid_lengths_and_types_are_rejected(): void
    {
        foreach ([
            '',
            'ab',
            str_repeat('a', 31),
            null,
            ['abc'],
            12345,
        ] as $username) {
            $this->registerUsername($username)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('username');
        }
    }

    public function test_form_username_whitespace_is_rejected(): void
    {
        $this->post('/api/auth/register', [
            'username' => ' noscam123 ',
            'password' => 'TestPassword123!',
            'password_confirmation' => 'TestPassword123!',
        ], [
            'Accept' => 'application/json',
        ])->assertUnprocessable()
          ->assertJsonValidationErrors('username');
    }

    public function test_boundary_lengths_are_accepted(): void
    {
        $this->registerUsername('abc')->assertCreated();

        $this->registerUsername(str_repeat('b', 30))
            ->assertCreated();
    }

    public function test_duplicate_username_is_case_insensitive(): void
    {
        $this->registerUsername('noscam123')
            ->assertCreated();

        $this->registerUsername('NOSCAM123')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->assertSame(
            1,
            User::where('username', 'noscam123')->count()
        );
    }

    public function test_legacy_username_can_still_login(): void
    {
        $user = User::create([
            'name' => 'Legacy customer',
            'username' => 'legacy.user_123',
            'email' => null,
            'password' => 'TestPassword123!',
            'role' => 'user',
        ]);

        $this->postJson('/api/auth/login', [
            'username' => 'legacy.user_123',
            'password' => 'TestPassword123!',
        ])->assertOk()
          ->assertJsonPath(
              'data.user.username',
              'legacy.user_123'
          );

        $this->assertSame(
            'legacy.user_123',
            $user->fresh()->username
        );
    }
}
