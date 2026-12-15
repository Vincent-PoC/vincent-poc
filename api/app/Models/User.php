<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * An admin account. `owner` is the main admin, seeded from ADMIN_EMAIL: it
 * manages the other accounts and has every admin page. An `admin` account has
 * the pages the main admin gave it (`permissions`).
 *
 * @property string $role
 * @property Carbon|null $disabled_at
 * @property list<string>|null $permissions
 */
#[Fillable(['name', 'email', 'password', 'role', 'disabled_at', 'permissions'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_OWNER = 'owner';

    public const ROLE_ADMIN = 'admin';

    /**
     * The admin pages the main admin can give: Import (upload, correct,
     * confirm, discard, roll back, download the kept files) and Ops. Users and
     * the Audit log are the main admin's only.
     */
    public const PAGES = ['imports', 'ops'];

    /** What a new admin gets unless the main admin chooses otherwise. */
    public const DEFAULT_PAGES = ['imports'];

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    /** @return list<string> the pages this account may use, in PAGES order */
    public function pages(): array
    {
        if ($this->isOwner()) {
            return self::PAGES;
        }

        $given = $this->permissions ?? [];

        return array_values(array_filter(self::PAGES, fn (string $page): bool => in_array($page, $given, true)));
    }

    public function canUse(string $page): bool
    {
        return in_array($page, $this->pages(), true);
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * The account as the admin API returns it.
     *
     * @return array{id: int, name: string, email: string, role: string, permissions: list<string>, disabled_at: string|null, created_at: string|null}
     */
    public static function present(self $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'permissions' => $user->pages(),
            'disabled_at' => $user->disabled_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'disabled_at' => 'datetime',
            'permissions' => 'array',
        ];
    }
}
