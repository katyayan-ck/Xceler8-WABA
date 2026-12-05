<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VOTF progress on the booking (Sales team build, merged by DEC-131): 0 not started, 1 VOTF in progress, 2 ready to
 * invoice, 3 completed. Guarded so it is a no-op where the column already exists (the booking team's DB).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xlr8_booking_master') || Schema::hasColumn('xlr8_booking_master', 'votf_status')) {
            return;
        }
        Schema::table('xlr8_booking_master', function (Blueprint $table) {
            $table->unsignedTinyInteger('votf_status')
                ->default(0)
                ->after('inv_date')
                ->comment('0=Not Started, 1=VOTF In Progress, 2=Ready to Invoice, 3=Completed');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('xlr8_booking_master', 'votf_status')) {
            return;
        }
        Schema::table('xlr8_booking_master', function (Blueprint $table) {
            $table->dropColumn('votf_status');
        });
    }
};
