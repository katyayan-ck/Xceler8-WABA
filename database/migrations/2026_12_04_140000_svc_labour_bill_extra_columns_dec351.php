<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-351 (owner 04-12): Labour "RO Status" and RO Billed "Total Tax Amount" / "Round Off Amount" are imported (the Labour
 * Wise / Bill Wise Detail screens show them). Nullable columns only; down() drops them.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> table => [column => type] */
    private const COLUMNS = [
        'xlr8_oem_svc_labour' => ['ro_status' => 'string'],
        'xlr8_oem_svc_bills' => ['total_tax_amount' => 'amount', 'round_off_amount' => 'amount'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table, $columns) {
                foreach ($columns as $column => $type) {
                    if (Schema::hasColumn($table, $column)) {
                        continue;
                    }
                    $type === 'string'
                        ? $t->string($column, 30)->nullable()->comment('DEC-351')
                        : $t->decimal($column, 15, 2)->nullable()->comment('DEC-351');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $drop = array_values(array_filter(array_keys($columns), fn (string $c) => Schema::hasColumn($table, $c)));
            if ($drop !== []) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($drop));
            }
        }
    }
};
