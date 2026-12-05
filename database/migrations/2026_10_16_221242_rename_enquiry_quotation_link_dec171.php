<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-171 (owner 16-10-2026): the enquiry knows its Xceler8 quotation.
 *
 * `xlr8_crm_enquiries.quotation_no` / `quotation_date` were DMS-dump columns that nothing fills (empty on all 60,924 local
 * rows); the owner asked to drop them. The enquiry needs `x8_quotation_no` / `x8_quotation_date` (like `x8_booking_no` /
 * `x8_booking_date`), so the empty columns are renamed to them. Where an environment holds DMS values in the old
 * columns they are left untouched and the new columns are added beside them (nothing is lost; the owner decides).
 * Safe to run twice; `down()` restores the old names.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_crm_enquiries';

    /** @var array<string, array{0: string, 1: string}> old name => [new name, column type] */
    private const COLUMNS = [
        'quotation_no' => ['x8_quotation_no', 'string'],
        'quotation_date' => ['x8_quotation_date', 'dateTime'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach (self::COLUMNS as $from => [$to, $type]) {
            if (Schema::hasColumn(self::TABLE, $to)) {
                continue;
            }

            if (Schema::hasColumn(self::TABLE, $from) && ! $this->holdsData($from)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->renameColumn($from, $to));

                continue;
            }

            Schema::table(self::TABLE, function (Blueprint $table) use ($to, $type) {
                $type === 'string' ? $table->string($to, 50)->nullable() : $table->dateTime($to)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach (self::COLUMNS as $from => [$to, $type]) {
            if (! Schema::hasColumn(self::TABLE, $to)) {
                continue;
            }

            if (Schema::hasColumn(self::TABLE, $from)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($to));
            } else {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->renameColumn($to, $from));
            }
        }
    }

    /** Whether any row has a value in the column (migrations stay independent of models, DEC-093 exemption). */
    private function holdsData(string $column): bool
    {
        return DB::table(self::TABLE)->whereNotNull($column)->where($column, '<>', '')->exists();
    }
};
