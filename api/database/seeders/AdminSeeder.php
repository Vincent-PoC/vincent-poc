<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the main admin account (owner) from ADMIN_EMAIL / ADMIN_PASSWORD, or updates
 * its password when it exists. Skips when either is empty, so a deploy without
 * them has no admin.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) config('app.admin_email');
        $password = (string) config('app.admin_password');

        if ($email === '' || $password === '') {
            $this->command?->warn('ADMIN_EMAIL or ADMIN_PASSWORD is empty: no admin account created.');

            return;
        }

        User::updateOrCreate(['email' => $email], ['name' => 'Admin', 'password' => $password, 'role' => User::ROLE_OWNER, 'disabled_at' => null]);
    }
}
