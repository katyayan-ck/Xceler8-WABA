<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-303 (owner 24-11): the service concerns carry the code of their Concern Source (its category is the "Rules"
 * column) and the service description tree as codes — Category by CXH, Sub-category by CXH, Cause. The free-text
 * columns they replace (`category_by_cxh`, `sub_category_by_cxh`, `dealer_cause`) were empty and are dropped.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_oem_svc_concerns';

    private const ADD = ['concern_source_code', 'cxh_category_code', 'cxh_sub_category_code', 'cxh_cause_code'];

    private const DROP = ['category_by_cxh' => 255, 'sub_category_by_cxh' => 255, 'dealer_cause' => 'text'];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $t) {
            foreach (self::ADD as $column) {
                if (! Schema::hasColumn(self::TABLE, $column)) {
                    $t->string($column, 150)->nullable();
                }
            }
        });
        $drop = array_values(array_filter(array_keys(self::DROP), fn (string $c) => Schema::hasColumn(self::TABLE, $c)));
        if ($drop !== []) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropColumn($drop));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $t) {
            foreach (self::DROP as $column => $type) {
                if (! Schema::hasColumn(self::TABLE, $column)) {
                    is_int($type) ? $t->string($column, $type)->nullable() : $t->text($column)->nullable();
                }
            }
        });
        $drop = array_values(array_filter(self::ADD, fn (string $c) => Schema::hasColumn(self::TABLE, $c)));
        if ($drop !== []) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropColumn($drop));
        }
    }
};
