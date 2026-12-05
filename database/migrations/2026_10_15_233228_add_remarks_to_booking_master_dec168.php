<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-168 (testing team / owner 15-10-2026): a booking keeps its own remark, entered once when the booking is created.
 * Until now the booking form wrote its remark over the enquiry's remark (the booking table had no column for it).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_booking_master') && ! Schema::hasColumn('xlr8_booking_master', 'remarks')) {
            Schema::table('xlr8_booking_master', function (Blueprint $table) {
                $table->text('remarks')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_booking_master') && Schema::hasColumn('xlr8_booking_master', 'remarks')) {
            Schema::table('xlr8_booking_master', function (Blueprint $table) {
                $table->dropColumn('remarks');
            });
        }
    }
};
