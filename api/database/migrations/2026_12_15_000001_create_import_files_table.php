<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The uploaded Excel file of each kept import (the last five confirmed ones and
 * a pending one), so an admin can download it again. In the database because
 * Railway's disk is wiped on every deploy. Base64 text, about 0.4 MB per file.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->unique()->constrained('imports')->cascadeOnDelete();
            $table->string('filename');
            $table->unsignedInteger('size');
            $table->text('content');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_files');
    }
};
