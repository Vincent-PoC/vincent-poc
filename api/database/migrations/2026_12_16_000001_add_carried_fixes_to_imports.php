<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What happened, when an import was staged, to the corrections and left-out
 * rows of the live import: applied again to an unchanged row, or not (the row
 * changed in the new export). Kept on the import because the comparison is
 * worked out again after every edit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->jsonb('carried_fixes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn('carried_fixes');
        });
    }
};
