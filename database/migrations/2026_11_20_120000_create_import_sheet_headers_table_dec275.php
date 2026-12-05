<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-297 (owner 20-11): the header row of the last upload of each sheet of an import-page workbook that has no Workbook
 * headers registry (CRM Data) — titles only, in the file's order — so the next blank export mirrors it. One row per
 * workbook (import type) + sheet name; written only by `ImportSheetHeaderService`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_utils_import_sheet_headers')) {
            return;
        }
        Schema::create('xlr8_utils_import_sheet_headers', function (Blueprint $t) {
            $t->id();
            $t->string('workbook', 50);
            $t->string('sheet_name', 100);
            $t->json('headers');
            $t->unsignedBigInteger('import_log_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->unsignedBigInteger('deleted_by')->nullable();

            $t->unique(['workbook', 'sheet_name'], 'xlr8_utils_import_sheet_headers_book_sheet_unique');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_utils_import_sheet_headers')) {
            Schema::drop('xlr8_utils_import_sheet_headers');
        }
    }
};
