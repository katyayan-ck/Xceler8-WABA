<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-227 F / DEC-228: price groups — one price row and one snapshot set per (OEM code without its 2-character colour +
 * identical amounts). `colours` lists the group's colours as `CC:NAME,CC:NAME` on the price row (the import) and on each
 * snapshot (the active colours at publish). Guarded; down() drops only these two columns.
 */
return new class extends Migration
{
    private const TABLES = ['xlr8_vehicle_pricing', 'xlr8_vehicle_pricing_snapshots'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'colours')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('colours', 1000)->nullable()->after('model_code')->comment('price group colours CC:NAME,CC:NAME (DEC-228)');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'colours')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('colours'));
            }
        }
    }
};
