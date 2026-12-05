<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BUG-327: the Price List screens read the snapshots table by full scan (payloads included) — about 5 s per query on 25k
 * rows, 2 s more for the cache stamp. Indexes for the list query (channel, VIN type, WEF), for a WEF / expiry range and for
 * the stamp (`max(updated_at)`) and for the Price History lookup by `variant_code`; `PriceListService` compares the DATE columns without `date()` so they apply. Adding
 * indexes only — no data changes; down() drops them.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_pricing_snapshots';

    /** index name => columns */
    private const INDEXES = [
        'idx_snap_list_query' => ['channel', 'vin_type', 'wef_date'],
        'idx_snap_wef_expired' => ['wef_date', 'expired_on'],
        'idx_snap_updated_at' => ['updated_at'],
        'idx_snap_variant_code' => ['variant_code'],   // Price History: model_code IN … OR variant_code IN …
    ];

    /** Add the indexes when missing. */
    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        foreach (self::INDEXES as $name => $columns) {
            if (! Schema::hasIndex(self::TABLE, $name)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->index($columns, $name));
            }
        }
    }

    /** Drop them again. */
    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        foreach (array_keys(self::INDEXES) as $name) {
            if (Schema::hasIndex(self::TABLE, $name)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
    }
};
