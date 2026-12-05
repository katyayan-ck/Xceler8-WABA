<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-216 / finding D-22 (owner 24-10 "also store the enquiry id"): a test drive linked its enquiry only by the DMS
 * enquiry number, so an Xceler8 enquiry without one could not be linked and the data scope could not place the test
 * drive. Adds the indexed `enquiry_id` and fills it once for the existing rows whose enquiry number matches an enquiry
 * (DMS number, quick-enquiry number or `XENQ-{id}`). From now on `TestDriveService` fills it on every save.
 * down() drops the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xlr8_crm_testdrive') || Schema::hasColumn('xlr8_crm_testdrive', 'enquiry_id')) {
            return;
        }
        Schema::table('xlr8_crm_testdrive', function (Blueprint $table) {
            $table->unsignedBigInteger('enquiry_id')->nullable()->after('enquiry_no')->index();
        });
        if (! Schema::hasTable('xlr8_crm_enquiries')) {
            return;
        }
        // one-time backfill: the DMS enquiry number, then the quick-enquiry number, then an XENQ-{id} reference
        DB::statement('UPDATE xlr8_crm_testdrive t JOIN xlr8_crm_enquiries e ON e.enquiry_no = t.enquiry_no COLLATE utf8mb4_unicode_ci
            SET t.enquiry_id = e.id WHERE t.enquiry_id IS NULL AND t.enquiry_no IS NOT NULL AND t.enquiry_no <> \'\'');
        DB::statement('UPDATE xlr8_crm_testdrive t JOIN xlr8_crm_enquiries e ON e.quick_enquiry_no = t.enquiry_no COLLATE utf8mb4_unicode_ci
            SET t.enquiry_id = e.id WHERE t.enquiry_id IS NULL AND t.enquiry_no IS NOT NULL AND t.enquiry_no <> \'\'');
        DB::statement('UPDATE xlr8_crm_testdrive t JOIN xlr8_crm_enquiries e ON t.enquiry_no LIKE \'XENQ-%\' AND e.id = CAST(SUBSTRING(t.enquiry_no, 6) AS UNSIGNED)
            SET t.enquiry_id = e.id WHERE t.enquiry_id IS NULL');
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_crm_testdrive') && Schema::hasColumn('xlr8_crm_testdrive', 'enquiry_id')) {
            Schema::table('xlr8_crm_testdrive', function (Blueprint $table) {
                $table->dropIndex(['enquiry_id']);
                $table->dropColumn('enquiry_id');
            });
        }
    }
};
