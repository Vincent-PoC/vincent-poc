<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An upload is staged before it goes live: its rows are stored next to the live
 * import's, the admin reviews a comparison and confirms or discards it, and the
 * previous import is kept so it can be restored.
 *
 * The rows of every kept import live in "site_rows". "sites" becomes a view of
 * the live import (the latest completed one), so every read query stays as it
 * was. Writers use "site_rows". The view lists the columns as they are now:
 * a column added to site_rows later must be added to the view too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('sites', 'site_rows');

        DB::statement(<<<'SQL'
            create view sites as
            select * from site_rows
            where import_id = (select id from imports where status = 'completed' order by id desc limit 1)
            SQL);

        Schema::table('imports', function (Blueprint $table) {
            // SHA-256 of the uploaded file: an upload identical to the live import is refused.
            $table->string('file_hash', 64)->nullable();
            // Comparison with the import that was live when this one was staged.
            $table->json('comparison')->nullable();
            $table->timestamp('confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn(['file_hash', 'comparison', 'confirmed_at']);
        });

        DB::statement('drop view sites');
        // Only the live import's rows fit the old single-import table.
        DB::statement("delete from site_rows where import_id is distinct from (select id from imports where status = 'completed' order by id desc limit 1)");
        Schema::rename('site_rows', 'sites');
    }
};
