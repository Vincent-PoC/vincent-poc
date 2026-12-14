<?php

use App\Audit\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->owner()->create(['name' => 'Main', 'email' => 'owner@example.test']);
});

/** Logs in through the API and returns the bearer token. */
function loginToken(string $email, string $password): string
{
    return test()->postJson('/api/admin/login', ['email' => $email, 'password' => $password])
        ->assertOk()->json('data.token');
}

describe('the main admin manages accounts', function () {
    it('lists the accounts, main admin first', function () {
        User::factory()->create(['name' => 'Aisyah']);

        $this->actingAs($this->owner, 'sanctum')->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.role', 'owner')
            ->assertJsonPath('data.1.name', 'Aisyah')
            ->assertJsonStructure(['data' => [['id', 'name', 'email', 'role', 'disabled_at', 'created_at']]]);
    });

    it('adds an admin who can then log in, and records it', function () {
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/admin/users', [
            'name' => 'Aisyah', 'email' => 'Aisyah@Example.test', 'password' => 'a long first password',
        ])->assertCreated()->assertJsonPath('data.role', 'admin')->assertJsonPath('data.email', 'aisyah@example.test');

        $log = AuditLog::where('action', AuditAction::UserCreated)->sole();
        expect($log->target)->toBe('aisyah@example.test')->and($log->user_id)->toBe($this->owner->id);

        auth()->forgetGuards();
        $this->postJson('/api/admin/login', ['email' => 'aisyah@example.test', 'password' => 'a long first password'])
            ->assertOk()->assertJsonPath('data.user.role', 'admin');
    });

    it('validates a new account', function (array $body, string $field) {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($this->owner, 'sanctum')->postJson('/api/admin/users', $body)
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'short password' => [['name' => 'A', 'email' => 'a@example.test', 'password' => 'short'], 'password'],
        'email taken' => [['name' => 'A', 'email' => 'taken@example.test', 'password' => 'a long first password'], 'email'],
        'not an email' => [['name' => 'A', 'email' => 'nope', 'password' => 'a long first password'], 'email'],
        'no name' => [['email' => 'a@example.test', 'password' => 'a long first password'], 'name'],
    ]);

    it('resets a password and signs the account out', function () {
        User::factory()->create(['email' => 'aisyah@example.test', 'password' => 'the old long password']);
        $token = loginToken('aisyah@example.test', 'the old long password');
        $admin = User::where('email', 'aisyah@example.test')->sole();

        $this->actingAs($this->owner, 'sanctum')->patchJson("/api/admin/users/{$admin->id}", ['password' => 'the new long password'])
            ->assertOk();

        expect(Hash::check('the new long password', $admin->fresh()->password))->toBeTrue()
            ->and($admin->tokens()->count())->toBe(0)
            ->and(AuditLog::where('action', AuditAction::UserPasswordReset)->count())->toBe(1);

        auth()->forgetGuards();
        $this->withToken($token)->getJson('/api/admin/me')->assertUnauthorized();
    });

    it('disables an account: its token stops working and it cannot log in', function () {
        User::factory()->create(['email' => 'aisyah@example.test', 'password' => 'a long first password']);
        $token = loginToken('aisyah@example.test', 'a long first password');
        $admin = User::where('email', 'aisyah@example.test')->sole();

        $this->actingAs($this->owner, 'sanctum')->patchJson("/api/admin/users/{$admin->id}", ['disabled' => true])
            ->assertOk()->assertJsonPath('data.id', $admin->id);
        expect($admin->fresh()->disabled_at)->not->toBeNull();

        auth()->forgetGuards();
        $this->withToken($token)->getJson('/api/admin/me')->assertUnauthorized();
        $this->postJson('/api/admin/login', ['email' => 'aisyah@example.test', 'password' => 'a long first password'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email' => 'These credentials do not match our records.']);

        $failed = AuditLog::where('action', AuditAction::LoginFailed)->sole();
        expect($failed->details)->toEqual(['reason' => 'account disabled'])
            ->and(AuditLog::where('action', AuditAction::UserDisabled)->count())->toBe(1);
    });

    it('enables a disabled account again', function () {
        $admin = User::factory()->disabled()->create(['email' => 'aisyah@example.test', 'password' => 'a long first password']);

        $this->actingAs($this->owner, 'sanctum')->patchJson("/api/admin/users/{$admin->id}", ['disabled' => false])
            ->assertOk()->assertJsonPath('data.disabled_at', null);

        auth()->forgetGuards();
        loginToken('aisyah@example.test', 'a long first password');
        expect(AuditLog::where('action', AuditAction::UserEnabled)->count())->toBe(1);
    });

    it('renames an account and records the change', function () {
        $admin = User::factory()->create(['name' => 'Aisyah']);

        $this->actingAs($this->owner, 'sanctum')->patchJson("/api/admin/users/{$admin->id}", ['name' => 'Aisyah Rahman'])
            ->assertOk()->assertJsonPath('data.name', 'Aisyah Rahman');

        expect(AuditLog::where('action', AuditAction::UserUpdated)->sole()->details)
            ->toEqual(['from' => 'Aisyah', 'to' => 'Aisyah Rahman']);
    });

    it('records nothing when nothing changed', function () {
        $admin = User::factory()->create(['name' => 'Aisyah']);

        $this->actingAs($this->owner, 'sanctum')->patchJson("/api/admin/users/{$admin->id}", ['name' => 'Aisyah', 'disabled' => false])
            ->assertOk();

        expect(AuditLog::count())->toBe(0);
    });

    it('does not change the main admin account here', function () {
        $this->actingAs($this->owner, 'sanctum')->patchJson("/api/admin/users/{$this->owner->id}", ['disabled' => true])
            ->assertUnprocessable();

        expect($this->owner->fresh()->disabled_at)->toBeNull();
    });

    it('returns 404 for an unknown account', function () {
        $this->actingAs($this->owner, 'sanctum')->patchJson('/api/admin/users/999999', ['name' => 'X'])->assertNotFound();
    });
});

describe('other admins', function () {
    it('cannot see Ops or manage accounts', function (string $method, string $uri) {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->json($method, str_replace('{owner}', (string) $this->owner->id, $uri), ['name' => 'X', 'email' => 'x@example.test', 'password' => 'a long first password', 'period' => 'daily'])
            ->assertForbidden()->assertJson(['message' => 'Only the main admin can do this.']);
    })->with([
        ['GET', '/api/admin/ops'],
        ['GET', '/api/admin/ops/digest?period=daily'],
        ['POST', '/api/admin/ops/digest/send'],
        ['GET', '/api/admin/users'],
        ['POST', '/api/admin/users'],
        ['PATCH', '/api/admin/users/{owner}'],
    ]);

    it('can still use imports and the audit log', function () {
        $admin = User::factory()->create();

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/imports')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/audit-logs')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/me')->assertOk()->assertJsonPath('data.role', 'admin');
    });

    it('need a login for the accounts endpoints', function () {
        $this->getJson('/api/admin/users')->assertUnauthorized();
    });
});
