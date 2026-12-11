<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per CI run that reported to the CloudOps dashboard: "main"
        // (tests of the merged PR, smoke, PR scans) or "nightly" (load, spike,
        // scans, health). summary is the validated JSON CI posted.
        Schema::create('ops_reports', function (Blueprint $table) {
            $table->id();
            $table->string('source', 16);
            $table->unsignedBigInteger('run_id');
            $table->string('run_url');
            $table->string('commit', 40);
            $table->timestamp('run_at');
            $table->jsonb('summary');
            $table->timestamps();

            $table->unique(['source', 'run_id']);
            $table->index(['source', 'run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ops_reports');
    }
};
