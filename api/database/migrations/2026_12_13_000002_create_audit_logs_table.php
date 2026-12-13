<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the admin (or someone trying to log in) did: append only,
        // kept for a year (App\Audit\Audit::KEEP_DAYS).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at')->index();
            $table->string('action', 40)->index();
            // The admin account, or for a failed login the email that was tried.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor', 255)->nullable();
            // What it was done to, e.g. "import #12".
            $table->string('target', 100)->nullable();
            $table->jsonb('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
