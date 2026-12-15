<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** A token for $user whose last use was $minutes ago. */
function idleToken(User $user, int $minutes): string
{
    $token = $user->createToken('admin', ['*'], now()->addHours(8));
    $token->accessToken->forceFill(['last_used_at' => now()->subMinutes($minutes)])->save();

    return $token->plainTextToken;
}

it('logs an admin out after 30 minutes without a request', function () {
    $token = idleToken(User::factory()->create(), 31);

    $this->withToken($token)->getJson('/api/admin/me')->assertUnauthorized();
});

it('keeps an admin logged in while they use it', function () {
    $user = User::factory()->create();
    $token = idleToken($user, 29);

    $this->withToken($token)->getJson('/api/admin/me')->assertOk();
    // That request counted as use: the clock starts again.
    expect($user->tokens()->sole()->last_used_at->diffInSeconds(now()))->toBeLessThan(5);
});

it('times a token that was never used from when it was made', function () {
    $user = User::factory()->create();
    $token = $user->createToken('admin');
    $token->accessToken->forceFill(['created_at' => now()->subMinutes(31)])->save();

    $this->withToken($token->plainTextToken)->getJson('/api/admin/me')->assertUnauthorized();
});

it('can be turned off with SANCTUM_IDLE_TIMEOUT=0', function () {
    config(['sanctum.idle_timeout' => 0]);
    $token = idleToken(User::factory()->create(), 120);

    $this->withToken($token)->getJson('/api/admin/me')->assertOk();
});
