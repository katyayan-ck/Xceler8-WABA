<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * To-do 1.51 (BT-052): bookings get an indexed `enquiry_id`. `enq_no` holds the enquiry as its id, `XENQ-<id>`, the
 * enquiry number or the quick-enquiry number, so the booking list and the sales badge counts joined enquiries with an
 * OR of four conditions no index can serve (≈ 1.8 s per query on 60,923 enquiries). The join now runs on this column;
 * `enq_no` stays as stored (display, history). Bookings keep it filled on save (ScopeCodeFiller::fillBooking).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xlr8_booking_master') || Schema::hasColumn('xlr8_booking_master', 'enquiry_id')) {
            return;
        }
        Schema::table('xlr8_booking_master', function (Blueprint $table) {
            $table->unsignedBigInteger('enquiry_id')->nullable()->after('enq_no');
            $table->index('enquiry_id', 'xlr8_booking_master_enquiry_id_index');
        });

        // backfill: XENQ-<id> and a bare id first, then the enquiry / quick-enquiry number
        DB::statement("UPDATE xlr8_booking_master b JOIN xlr8_crm_enquiries e
            ON e.id = CAST(SUBSTRING(b.enq_no, 6) AS UNSIGNED)
            SET b.enquiry_id = e.id
            WHERE b.enquiry_id IS NULL AND b.enq_no REGEXP '^[Xx][Ee][Nn][Qq]-[0-9]+$'");
        DB::statement("UPDATE xlr8_booking_master b JOIN xlr8_crm_enquiries e ON e.id = CAST(b.enq_no AS UNSIGNED)
            SET b.enquiry_id = e.id
            WHERE b.enquiry_id IS NULL AND b.enq_no REGEXP '^[0-9]+$'");
        DB::statement('UPDATE xlr8_booking_master b JOIN xlr8_crm_enquiries e
            ON BINARY e.enquiry_no = BINARY b.enq_no OR BINARY e.quick_enquiry_no = BINARY b.enq_no
            SET b.enquiry_id = e.id
            WHERE b.enquiry_id IS NULL AND b.enq_no IS NOT NULL AND b.enq_no <> \'\'');
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_booking_master') && Schema::hasColumn('xlr8_booking_master', 'enquiry_id')) {
            Schema::table('xlr8_booking_master', function (Blueprint $table) {
                $table->dropIndex('xlr8_booking_master_enquiry_id_index');
                $table->dropColumn('enquiry_id');
            });
        }
    }
};
