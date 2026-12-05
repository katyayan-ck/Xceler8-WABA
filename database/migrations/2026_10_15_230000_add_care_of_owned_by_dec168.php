<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-168 (testing team / owner 15-10-2026): the key-value keyword CARE_OF_TYPE is the Care Of master for enquiry,
 * quotation and booking. The booking form also offers "Owned By" (code 5, firms), which the master lacked — added here.
 *
 * - Inserted only when missing, so it is safe to re-run. Written with the query builder like every data migration
 *   (migrations must not depend on models, DEC-093). The cached look-ups are cleared by the deploy (`optimize:clear`).
 * - down() removes only the row inserted here (marked DEC-168).
 */
return new class extends Migration
{
    private const MARK = 'DEC-168';

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }

        if (DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'CARE_OF_TYPE')->where('code', '5')->exists()) {
            return;
        }

        $now = now();
        DB::table('xlr8_utils_keyvalue')->insert([
            'keyword_code' => 'CARE_OF_TYPE', 'code' => '5', 'value' => 'Owned By', 'details' => self::MARK,
            'parent_id' => null, 'level' => 0, 'status' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }

        DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'CARE_OF_TYPE')->where('code', '5')
            ->where('details', self::MARK)->delete();
    }
};
