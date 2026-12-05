<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-207 P-23 (BT-111): CRE follow-ups (`xlr8_cre_enquiry_fup`) name their enquiry in `x8_enq_no` as the bare id or
 * `XENQ-{id}`, and the table had no index but the primary key — every "has a CRE follow-up" check scanned it with an
 * `= id OR = CONCAT('XENQ-', id)` match. This adds the indexed `enquiry_id` (filled from both spellings; other values stay
 * null, as they never matched) and an index on `x8_enq_no` for the look-ups by reference. down() removes both.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_cre_enquiry_fup';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'x8_enq_no')) {
            return;
        }
        if (! Schema::hasColumn(self::TABLE, 'enquiry_id')) {
            Schema::table(self::TABLE, function (Blueprint $t): void {
                $t->unsignedBigInteger('enquiry_id')->nullable()->after('x8_enq_no')->index('xlr8_cre_enquiry_fup_enquiry_id_index');
            });
        }
        if (! $this->hasIndex('xlr8_cre_enquiry_fup_x8_enq_no_index')) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->index('x8_enq_no', 'xlr8_cre_enquiry_fup_x8_enq_no_index'));
        }
        DB::statement('UPDATE '.self::TABLE." SET enquiry_id = CAST(TRIM(x8_enq_no) AS UNSIGNED)
            WHERE enquiry_id IS NULL AND TRIM(x8_enq_no) REGEXP '^[0-9]+$'");
        DB::statement('UPDATE '.self::TABLE." SET enquiry_id = CAST(SUBSTRING(TRIM(x8_enq_no), 6) AS UNSIGNED)
            WHERE enquiry_id IS NULL AND UPPER(TRIM(x8_enq_no)) REGEXP '^XENQ-[0-9]+$'");
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        if ($this->hasIndex('xlr8_cre_enquiry_fup_x8_enq_no_index')) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropIndex('xlr8_cre_enquiry_fup_x8_enq_no_index'));
        }
        if (Schema::hasColumn(self::TABLE, 'enquiry_id')) {
            Schema::table(self::TABLE, function (Blueprint $t): void {
                $t->dropIndex('xlr8_cre_enquiry_fup_enquiry_id_index');
                $t->dropColumn('enquiry_id');
            });
        }
    }

    private function hasIndex(string $name): bool
    {
        return collect(Schema::getIndexes(self::TABLE))->contains(fn (array $i) => $i['name'] === $name);
    }
};
