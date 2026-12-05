<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-207 D-02 (BT-108): the VOTF number lives in `xlr8_booking_master.votf_no` (the transaction sheet writes it there and
 * in `final_data`); rows saved before the column was filled get it from their JSON, and the column is indexed, so
 * numbering and the duplicate check read one indexed column instead of decoding every booking's JSON. down() drops
 * the index only (the copied values are the same numbers the JSON holds).
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_booking_master';

    private const INDEX = 'xlr8_booking_master_votf_no_index';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'votf_no') || ! Schema::hasColumn(self::TABLE, 'final_data')) {
            return;
        }
        DB::statement('UPDATE '.self::TABLE." SET votf_no = NULLIF(NULLIF(TRIM(JSON_UNQUOTE(JSON_EXTRACT(final_data, '$.votf_no'))), ''), 'null')
            WHERE (votf_no IS NULL OR votf_no = '') AND final_data IS NOT NULL AND JSON_VALID(final_data)");
        if (! collect(Schema::getIndexes(self::TABLE))->contains(fn (array $i) => $i['name'] === self::INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->index('votf_no', self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && collect(Schema::getIndexes(self::TABLE))->contains(fn (array $i) => $i['name'] === self::INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropIndex(self::INDEX));
        }
    }
};
