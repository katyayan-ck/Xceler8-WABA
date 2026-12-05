<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-265: the Stock sheet of the OEM dealer reports is imported into the existing `xlr8_booking_stock_master` (owner
 * 12-11: emptied and re-imported on every upload). Adds the sheet's columns the table did not have, the derived branch /
 * location codes and the import run; widens `v_status` / `stock_type` (OEM values such as "In Transit" / "Unalloted"
 * need more than 10 characters). down() removes the added columns and restores the widths.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_booking_stock_master';

    /** New column => definition. */
    private const COLUMNS = [
        'dealer_location_code' => ['string', 20],
        'dealer_location_name' => ['string', 100],
        'location_code' => ['string', 25],
        'branch_code' => ['string', 25],
        'emission' => ['string', 20],
        'charge_amount' => ['decimal', null],
        'vin' => ['string', 30],
        'engine_no' => ['string', 30],
        'key_no' => ['string', 20],
        'demo_vehicle' => ['string', 10],
        'customer_name' => ['string', 150],
        'import_log_id' => ['bigint', null],
        'source_row' => ['int', null],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $t) {
            foreach (self::COLUMNS as $name => [$type, $length]) {
                if (Schema::hasColumn(self::TABLE, $name)) {
                    continue;
                }
                match ($type) {
                    'string' => $t->string($name, $length)->nullable(),
                    'decimal' => $t->decimal($name, 15, 2)->nullable(),
                    'bigint' => $t->unsignedBigInteger($name)->nullable(),
                    'int' => $t->unsignedInteger($name)->nullable(),
                };
            }
        });
        Schema::table(self::TABLE, function (Blueprint $t) {
            $t->string('v_status', 30)->change();
            $t->string('stock_type', 30)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $t) {
            foreach (array_keys(self::COLUMNS) as $name) {
                if (Schema::hasColumn(self::TABLE, $name)) {
                    $t->dropColumn($name);
                }
            }
        });
        Schema::table(self::TABLE, function (Blueprint $t) {
            $t->string('v_status', 10)->change();
            $t->string('stock_type', 10)->change();
        });
    }
};
