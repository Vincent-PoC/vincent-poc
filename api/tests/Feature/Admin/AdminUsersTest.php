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
            ->assertJsonStructure(['data' => [['id', 'name', 'email', 'role', 'permissions', 'disabled_at', 'created_at']]]);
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

describe('page access', function () {
    it('gives a new admin Data management unless chosen otherwise', function () {
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/admin/users', [
            'name' => 'A', 'email' => 'a@example.test', 'password' => 'a long first password',
        ])->assertCreated()->assertJsonPath('data.permissions', ['imports']);

        $this->actingAs($this->owner, 'sanctum')->postJson('/api/admin/users', [
            'name' => 'B', 'email' => 'b@example.test', 'password' => 'a long first password', 'permissions' => ['ops', 'imports'],
        ])->assertCreated()->assertJsonPath('data.permissions', ['imports', 'ops']);

        expect(AuditLog::where('action', AuditAction::UserCreated)->latest('id')->first()->details)
            ->toEqual(['name' => 'B', 'pages' => 'imports, ops']);
    });

    it('refuses a page that does not exist', function () {
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/admin/users', [
            'name' => 'A', 'email' => 'a@example.test', 'password' => 'a long first password', 'permissions' => ['billing'],
        ])->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
    });

    it('needs CONFIRM typed to change the pages', function (?string $confirm) {
        $admin = User::factory()->create();

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/admin/users/{$admin->id}", array_filter(['permissions' => ['ops'], 'confirm' => $confirm]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['confirm' => 'Type CONFIRM to change what this admin can open.']);

        expect($admin->fresh()->pages())->toBe(['imports']);
    })->with(['missing' => [null], 'lower case' => ['confirm'], 'other text' => ['yes']]);

    it('changes the pages, records it, and the API follows', function () {
        $admin = User::factory()->create();

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/admin/users/{$admin->id}", ['permissions' => ['ops'], 'confirm' => 'CONFIRM'])
            ->assertOk()->assertJsonPath('data.permissions', ['ops']);

        expect(AuditLog::where('action', AuditAction::UserPermissionsChanged)->sole()->details)
            ->toEqual(['from' => 'imports', 'to' => 'ops']);

        $admin = $admin->fresh();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/ops')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/imports')
            ->assertForbidden()->assertJson(['message' => 'You have not been given access to this page.']);
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/audit-logs')->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/me')->assertOk()->assertJsonPath('data.permissions', ['ops']);
    });

    it('can take every page away', function () {
        $admin = User::factory()->create();

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/admin/users/{$admin->id}", ['permissions' => [], 'confirm' => 'CONFIRM'])
            ->assertOk()->assertJsonPath('data.permissions', []);

        $this->actingAs($admin->fresh(), 'sanctum')->getJson('/api/admin/imports')->assertForbidden();
        $this->actingAs($admin->fresh(), 'sanctum')->getJson('/api/admin/me')->assertOk();
    });

    it('gives the main admin every page', function () {
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/admin/me')
            ->assertOk()->assertJsonPath('data.permissions', ['imports', 'ops', 'audit', 'users']);
    });

    it('can give the Audit log and Users to another admin', function () {
        $admin = User::factory()->create();

        $this->actingAs($this->owner, 'sanctum')
            ->patchJson("/api/admin/users/{$admin->id}", ['permissions' => ['audit', 'users'], 'confirm' => 'CONFIRM'])
            ->assertOk()->assertJsonPath('data.permissions', ['audit', 'users']);

        $admin = $admin->fresh();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/audit-logs')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/users')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/imports')->assertForbidden();
    });
});

describe('other admins', function () {
    it('cannot see Ops unless given it', function (string $method, string $uri) {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->json($method, $uri, ['period' => 'daily'])
            ->assertForbidden()->assertJson(['message' => 'You have not been given access to this page.']);
    })->with([
        ['GET', '/api/admin/ops'],
        ['GET', '/api/admin/ops/digest?period=daily'],
        ['POST', '/api/admin/ops/digest/send'],
    ]);

    it('cannot manage accounts or read the audit log unless given them', function (string $method, string $uri) {
        $this->actingAs(User::factory()->create(['permissions' => ['imports', 'ops']]), 'sanctum')
            ->json($method, str_replace('{owner}', (string) $this->owner->id, $uri), ['name' => 'X', 'email' => 'x@example.test', 'password' => 'a long first password'])
            ->assertForbidden()->assertJson(['message' => 'You have not been given access to this page.']);
    })->with([
        ['GET', '/api/admin/users'],
        ['POST', '/api/admin/users'],
        ['PATCH', '/api/admin/users/{owner}'],
        ['GET', '/api/admin/audit-logs'],
        ['GET', '/api/admin/audit-logs/export'],
    ]);

    it('with Users, never changes the main admin or their own account', function () {
        $manager = User::factory()->create(['permissions' => ['users']]);

        $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/users/{$this->owner->id}", ['disabled' => true])->assertUnprocessable();
        $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/users/{$manager->id}", ['permissions' => User::PAGES, 'confirm' => 'CONFIRM'])
            ->assertForbidden();
        $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/users/{$manager->id}", ['disabled' => true])->assertForbidden();

        expect($this->owner->fresh()->disabled_at)->toBeNull()
            ->and($manager->fresh()->pages())->toBe(['users'])
            ->and($manager->fresh()->disabled_at)->toBeNull();
    });

    it('with Users, gives and takes away only the pages they have', function () {
        $manager = User::factory()->create(['permissions' => ['imports', 'users']]);
        $other = User::factory()->create(['permissions' => ['ops']]);

        // A page the manager does not have cannot be given, to a new or an existing admin.
        $this->actingAs($manager, 'sanctum')->postJson('/api/admin/users', [
            'name' => 'C', 'email' => 'c@example.test', 'password' => 'a long first password', 'permissions' => ['imports', 'audit'],
        ])->assertUnprocessable()->assertJson(['message' => 'You can only give pages you can open yourself.']);
        $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/users/{$other->id}", ['permissions' => ['ops', 'audit'], 'confirm' => 'CONFIRM'])
            ->assertUnprocessable();

        // Giving Data management works; Ops, which the manager does not have, stays even when left out.
        $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/users/{$other->id}", ['permissions' => ['imports'], 'confirm' => 'CONFIRM'])
            ->assertOk()->assertJsonPath('data.permissions', ['imports', 'ops']);
        // A new admin with the manager's pages, and a new password for another admin.
        $this->actingAs($manager, 'sanctum')->postJson('/api/admin/users', [
            'name' => 'D', 'email' => 'd@example.test', 'password' => 'a long first password', 'permissions' => ['imports', 'users'],
        ])->assertCreated()->assertJsonPath('data.permissions', ['imports', 'users']);
        $this->actingAs($manager, 'sanctum')->patchJson("/api/admin/users/{$other->id}", ['password' => 'another long password'])->assertOk();
        expect(AuditLog::where('action', AuditAction::UserPasswordReset)->sole()->actor)->toBe($manager->email);
    });

    it('need a login for the accounts endpoints', function () {
        $this->getJson('/api/admin/users')->assertUnauthorized();
    });
});
