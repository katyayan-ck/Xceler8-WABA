<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-172 (owner 17-10-2026): one Finance page for enquiry and booking.
 *
 * An enquiry fills its finance row before there is a booking, so `xlr8_booking_finance.bid` must allow NULL until a
 * booking takes the row over (the enquiry save used to put the enquiry id there because the column was NOT NULL).
 * `enq_no` gets an index — every enquiry finance lookup goes through it. Safe to run twice; `down()` puts 0 into the
 * empty `bid` values and restores NOT NULL.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_booking_finance';

    private const ENQ_INDEX = 'idx_bkfin_enq_no';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'bid')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->integer('bid')->nullable()->change();
        });

        if (Schema::hasColumn(self::TABLE, 'enq_no') && ! Schema::hasIndex(self::TABLE, self::ENQ_INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->index('enq_no', self::ENQ_INDEX));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'bid')) {
            return;
        }

        if (Schema::hasIndex(self::TABLE, self::ENQ_INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex(self::ENQ_INDEX));
        }

        DB::table(self::TABLE)->whereNull('bid')->update(['bid' => 0]);

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->integer('bid')->nullable(false)->change();
        });
    }
};
