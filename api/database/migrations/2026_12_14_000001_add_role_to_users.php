<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * More than one admin account (2026-12-14). The main admin (`owner`, the
 * account seeded from ADMIN_EMAIL) manages the others and chooses which admin
 * pages each may use (`permissions`); the main admin has them all. A disabled
 * account cannot log in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('admin');
            $table->timestamp('disabled_at')->nullable();
            $table->jsonb('permissions')->nullable();
        });

        // Until now there was one account, the seeded one: it is the main admin.
        $email = (string) config('app.admin_email');
        if ($email !== '') {
            DB::table('users')->where('email', $email)->update(['role' => 'owner']);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'disabled_at', 'permissions']);
        });
    }
};
