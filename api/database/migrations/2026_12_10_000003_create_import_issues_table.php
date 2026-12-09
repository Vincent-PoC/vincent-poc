<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every cleaning rule writes here with a stable code (App\Cleaning\IssueCode).
        // Linked to the spreadsheet row, so exact duplicates that never became a
        // site are still traceable, and history survives later imports.
        Schema::create('import_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('imports')->cascadeOnDelete();
            $table->unsignedInteger('source_row');
            $table->string('code', 32);
            $table->string('message');
            $table->jsonb('context')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['import_id', 'code']);
            $table->index(['import_id', 'source_row']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_issues');
    }
};
