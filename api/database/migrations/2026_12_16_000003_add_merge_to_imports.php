<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An upload merged into the live data: the live licences the file does not
 * have were kept. Holds the import they came from and how many licences and
 * rows were kept; null for an upload that replaced the live data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->jsonb('merge')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn('merge');
        });
    }
};
