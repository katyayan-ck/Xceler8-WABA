<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per imported worksheet (Utilities → Imports → Sales): its cut-off date and when it is meant to be consumed.
 * A sheet is `source` (rto / finance / insurance / enquiries) + `sheet_key` (the Google GID or the tab name).
 * Sales team 03-11; not used by the code yet — the schedule columns of the imports list are display-only (DEC-234).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('import_sheet_settings')) {
            return;
        }
        Schema::create('import_sheet_settings', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->string('sheet_key', 100);
            $table->date('cut_off_date')->nullable();
            $table->string('consumption_frequency', 20)->nullable();
            $table->date('consumption_date')->nullable();
            $table->time('consumption_time')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['source', 'sheet_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_sheet_settings');
    }
};
