<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per licence row of the latest import, after exact duplicates
        // are removed. Each import replaces the whole table.
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('imports');
            $table->unsignedInteger('source_row');
            $table->string('source_no');
            $table->string('licence_no')->index();
            $table->string('licence_no_raw');
            $table->string('holder_name')->index();
            $table->string('holder_name_raw');
            $table->text('address');
            $table->string('state')->index();
            $table->string('district')->index();
            $table->string('district_raw');
            $table->text('charger_spec');
            // Parsed spec: [{"type": "AC"|"DC", "kw": float, "units": int}, ...]; empty when spec_parsed is false.
            $table->jsonb('chargers');
            $table->boolean('spec_parsed');
            $table->decimal('spec_kw', 10, 2)->nullable();
            $table->unsignedInteger('units_total');
            $table->unsignedInteger('units_ac');
            $table->unsignedInteger('units_dc');
            $table->decimal('capacity_kw', 10, 2);
            $table->string('validity_raw');
            $table->date('valid_from')->nullable()->index();
            $table->date('valid_to')->nullable();
            $table->unsignedInteger('bays_total');
            $table->unsignedInteger('bays_ac');
            $table->unsignedInteger('bays_dc');

            $table->unique(['import_id', 'source_row']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sites');
    }
};
