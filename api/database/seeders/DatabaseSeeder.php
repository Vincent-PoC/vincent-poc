<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Runs on every container start (AUTORUN_LARAVEL_MIGRATION_SEED), so every
 * seeder here must be safe to repeat. Site data comes from evcs:import or the
 * admin upload, never from a seeder.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AdminSeeder::class);
    }
}
