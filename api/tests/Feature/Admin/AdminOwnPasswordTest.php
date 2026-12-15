<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['email' => 'aisyah@example.test', 'password' => 'old-password-123']);
});

function loginAs(string $email, string $password): string
{
    return test()->postJson('/api/admin/login', ['email' => $email, 'password' => $password])->assertOk()->json('data.token');
}

it('changes the password, keeps this session and ends the others', function () {
    $other = loginAs('aisyah@example.test', 'old-password-123');
    $mine = loginAs('aisyah@example.test', 'old-password-123');

    $this->postJson('/api/admin/me/password', [
        'current_password' => 'old-password-123',
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ], ['Authorization' => "Bearer {$mine}"])->assertNoContent();

    expect(Hash::check('new-password-456', $this->admin->fresh()->password))->toBeTrue()
        ->and($this->admin->tokens()->count())->toBe(1);

    app('auth')->forgetGuards();
    $this->getJson('/api/admin/me', ['Authorization' => "Bearer {$mine}"])->assertOk();
    app('auth')->forgetGuards();
    $this->getJson('/api/admin/me', ['Authorization' => "Bearer {$other}"])->assertUnauthorized();

    $log = AuditLog::where('action', 'user.password_changed')->sole();
    expect($log->actor)->toBe('aisyah@example.test')->and($log->target)->toBe('aisyah@example.test');
});

it('needs the right current password', function () {
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/me/password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    expect(Hash::check('old-password-123', $this->admin->fresh()->password))->toBeTrue()
        ->and(AuditLog::where('action', 'user.password_changed')->count())->toBe(0);
});

it('validates the new password', function (array $body, string $field) {
    $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/me/password', $body + ['current_password' => 'old-password-123'])
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'not repeated' => [['password' => 'new-password-456', 'password_confirmation' => 'new-password-789'], 'password'],
    'the same' => [['password' => 'old-password-123', 'password_confirmation' => 'old-password-123'], 'password'],
    'missing' => [[], 'password'],
]);

it('does not change the main admin password', function () {
    $owner = User::factory()->owner()->create(['password' => 'owner-password-123']);

    $this->actingAs($owner, 'sanctum')->postJson('/api/admin/me/password', [
        'current_password' => 'owner-password-123',
        'password' => 'new-password-456',
        'password_confirmation' => 'new-password-456',
    ])->assertUnprocessable()->assertJson(['message' => 'The main admin password is ADMIN_PASSWORD: change it in Railway.']);
});

it('needs a login', function () {
    $this->postJson('/api/admin/me/password', [])->assertUnauthorized();
});
