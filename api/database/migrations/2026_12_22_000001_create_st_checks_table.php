<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The daily check of ST's website (st-check.yml): what its licence register
 * held compared with the live import. The fetched CSV is kept (base64, about
 * 0.7 MB) only on the latest check that found changes, for the admin to review.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('st_checks', function (Blueprint $table) {
            $table->id();
            $table->string('status', 16);
            $table->string('file_hash', 64)->nullable();
            $table->unsignedInteger('rows')->nullable();
            $table->unsignedBigInteger('against_import_id')->nullable();
            $table->json('result')->nullable();
            $table->text('content')->nullable();
            $table->text('error')->nullable();
            $table->string('run_url')->nullable();
            $table->timestamp('checked_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('st_checks');
    }
};
