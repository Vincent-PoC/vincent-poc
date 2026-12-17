<?php

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.admin_email' => 'admin@example.com', 'app.admin_password' => 'correct horse battery staple']);
    $this->seed(AdminSeeder::class);
});

describe('admin seeder', function () {
    it('creates the admin from the environment', function () {
        $admin = User::sole();

        expect($admin->email)->toBe('admin@example.com')
            ->and($admin->role)->toBe(User::ROLE_OWNER)
            ->and(Hash::check('correct horse battery staple', $admin->password))->toBeTrue();
    });

    it('updates the password on the next run instead of adding a user', function () {
        config(['app.admin_password' => 'a new long password']);
        $this->seed(AdminSeeder::class);

        expect(User::count())->toBe(1)
            ->and(Hash::check('a new long password', User::sole()->password))->toBeTrue();
    });

    it('creates no admin without credentials', function () {
        User::query()->delete();
        config(['app.admin_password' => '']);
        $this->seed(AdminSeeder::class);

        expect(User::count())->toBe(0);
    });
});

describe('login', function () {
    it('returns a bearer token that expires', function () {
        $this->freezeTime();

        $response = $this->postJson('/api/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'correct horse battery staple',
        ])->assertOk()->assertJsonStructure(['data' => ['token', 'expires_at', 'user' => ['name', 'email', 'role']]])->assertJsonPath('data.user.role', 'owner');

        expect($response->json('data.user'))->toBe(['name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'owner', 'permissions' => ['imports', 'ops', 'audit', 'users']])
            ->and($response->json('data.expires_at'))->toBe(now()->addMinutes(480)->toIso8601String())
            ->and(PersonalAccessToken::sole()->expires_at?->toIso8601String())->toBe($response->json('data.expires_at'));

        $this->withToken($response->json('data.token'))->getJson('/api/admin/me')
            ->assertOk()->assertExactJson(['data' => ['name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'owner', 'permissions' => ['imports', 'ops', 'audit', 'users']]]);
    });

    it('rejects a wrong password or an unknown email with the same message', function (string $email, string $password) {
        $this->postJson('/api/admin/login', ['email' => $email, 'password' => $password])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'These credentials do not match our records.']);

        expect(PersonalAccessToken::count())->toBe(0);
    })->with([
        ['admin@example.com', 'wrong'],
        ['nobody@example.com', 'correct horse battery staple'],
    ]);

    it('validates the input', function () {
        $this->postJson('/api/admin/login', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    });

    it('allows 5 attempts a minute', function () {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/admin/login', ['email' => 'admin@example.com', 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/api/admin/login', ['email' => 'admin@example.com', 'password' => 'correct horse battery staple'])
            ->assertTooManyRequests();
    });
});

describe('logout', function () {
    it('revokes the token', function () {
        $token = User::sole()->createToken('admin')->plainTextToken;

        $this->withToken($token)->postJson('/api/admin/logout')->assertNoContent();

        expect(PersonalAccessToken::count())->toBe(0);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/admin/me')->assertUnauthorized();
    });
});

describe('protected routes', function () {
    it('return 401 without a valid token', function (string $method, string $uri) {
        $this->json($method, $uri)->assertUnauthorized();
        $this->withToken('1|not-a-real-token')->json($method, $uri)->assertUnauthorized();
    })->with([
        ['GET', '/api/admin/me'],
        ['POST', '/api/admin/logout'],
        ['GET', '/api/admin/imports'],
        ['POST', '/api/admin/imports'],
    ]);

    it('return 401 JSON to a browser request too', function () {
        $this->get('/api/admin/me')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    });

    it('reject an expired token', function () {
        $token = User::sole()->createToken('admin', ['*'], now()->addMinute())->plainTextToken;

        $this->travel(2)->minutes();

        $this->withToken($token)->getJson('/api/admin/me')->assertUnauthorized();
    });
});
