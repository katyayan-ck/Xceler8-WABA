<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-207 P-24 (BT-119): receipt and journal-voucher numbers (`{prefix}{location}{FY}{nn}`) are found with
 * `type_number LIKE 'NVSBKNF27%'` under `lockForUpdate()`. Without an index the look-up scanned — and locked — the
 * whole amounts table for every new receipt; with it, only the series' own range is read and locked. down() drops it.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_booking_amount';

    private const INDEX = 'xlr8_booking_amount_type_number_index';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'type_number') || $this->hasIndex()) {
            return;
        }
        Schema::table(self::TABLE, fn (Blueprint $t) => $t->index('type_number', self::INDEX));
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && $this->hasIndex()) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropIndex(self::INDEX));
        }
    }

    private function hasIndex(): bool
    {
        return collect(Schema::getIndexes(self::TABLE))->contains(fn (array $i) => $i['name'] === self::INDEX);
    }
};
