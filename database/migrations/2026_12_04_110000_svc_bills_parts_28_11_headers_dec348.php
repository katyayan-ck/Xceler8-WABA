<?php

use App\Services\Vehicle\Pricing\SheetHeaderService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-348 (owner 04-12): RO Billed and Parts Issued on the 28-11 Sarathi headers.
 * 1. New columns — RO Billed: invoice_type, labour_total, rsa_expiry_date, shield_expiry_date; Parts Issued:
 *    quantity_returned, mrp, ndp, ro_line_amount, ro_line_tax (all nullable).
 * 2. The Workbook headers registry rows of RO Billed take the new titles and keep the old ones as aliases, so both the
 *    older and the new files import (the catalogue, `OemSheets`, carries the new titles).
 * down() drops the columns and puts the old titles back (removing the alias it added).
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> table => [column => type] */
    private const COLUMNS = [
        'xlr8_oem_svc_bills' => ['invoice_type' => 'string', 'labour_total' => 'amount', 'rsa_expiry_date' => 'date', 'shield_expiry_date' => 'date'],
        'xlr8_oem_svc_part_issues' => ['quantity_returned' => 'amount', 'mrp' => 'amount', 'ndp' => 'amount', 'ro_line_amount' => 'amount', 'ro_line_tax' => 'amount'],
    ];

    private const REGISTRY = 'xlr8_vehicle_pricing_sheet_headers';

    private const SHEET = 'OEM_SVC_RO_BILLED';

    /** @var array<string, array{0: string, 1: string}> field => [old title, new title] */
    private const RETITLE = [
        'bill_status' => ['Bill Status', 'Status'],
        'ro_number' => ['RO Number', 'Repair Order Number'],
        'sa_name' => ['SA Name', 'RO Service Advisor'],
        'local_parts_total' => ['Local Parts Total', 'Local Parts Total Amount'],
        'oil_consumables_total' => ['Oil & Consumables Total', 'Oil and Consumable Total Amount'],
        'maxi_care_total' => ['Maxi Care Total', 'Maxicare Total Amount'],
        'mfg_accessories_total' => ['Mfg Accessories Total', 'Mfg Accessories Total Amount'],
        'local_accessories_total' => ['Local Accessories Total', 'Local Accessories Total Amount'],
        'maximile_total' => ['Maximile Total', 'Maximile Total Amount'],
        'total_amount' => ['Total Amount', 'Total Amount (Without Tax)'],
    ];

    /** @var array<string, list<string>> field => extra accepted titles (the title stays) — the 28-11 file writes "Bill No" */
    private const ALIASES = ['bill_no' => ['Bill No']];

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
                    match ($type) {
                        'string' => $t->string($column, 60)->nullable()->comment('DEC-348'),
                        'date' => $t->date($column)->nullable()->comment('DEC-348'),
                        default => $t->decimal($column, 15, 2)->nullable()->comment('DEC-348'),
                    };
                }
            });
        }
        if (Schema::hasTable(self::REGISTRY)) {
            foreach (self::RETITLE as $field => [$old, $new]) {
                $row = DB::table(self::REGISTRY)->where('sheet_code', self::SHEET)->where('field_code', $field)->whereNull('deleted_at')->first();
                if ($row === null || $row->label === $new) {
                    continue;
                }
                $aliases = array_values(array_unique(array_filter([...((array) json_decode((string) $row->aliases, true)), $old])));
                DB::table(self::REGISTRY)->where('id', $row->id)->update(['label' => $new, 'aliases' => json_encode($aliases), 'updated_at' => now()]);
            }
            foreach (self::ALIASES as $field => $extra) {
                $row = DB::table(self::REGISTRY)->where('sheet_code', self::SHEET)->where('field_code', $field)->whereNull('deleted_at')->first();
                if ($row !== null) {
                    $aliases = array_values(array_unique([...((array) json_decode((string) $row->aliases, true)), ...$extra]));
                    DB::table(self::REGISTRY)->where('id', $row->id)->update(['aliases' => json_encode($aliases), 'updated_at' => now()]);
                }
            }
            $this->forget();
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
        if (Schema::hasTable(self::REGISTRY)) {
            foreach (self::ALIASES as $field => $extra) {
                $row = DB::table(self::REGISTRY)->where('sheet_code', self::SHEET)->where('field_code', $field)->whereNull('deleted_at')->first();
                if ($row !== null) {
                    DB::table(self::REGISTRY)->where('id', $row->id)->update(['aliases' => json_encode(array_values(array_diff((array) json_decode((string) $row->aliases, true), $extra))), 'updated_at' => now()]);
                }
            }
            foreach (self::RETITLE as $field => [$old, $new]) {
                $row = DB::table(self::REGISTRY)->where('sheet_code', self::SHEET)->where('field_code', $field)->whereNull('deleted_at')->first();
                if ($row === null || $row->label !== $new) {
                    continue;
                }
                $aliases = array_values(array_diff((array) json_decode((string) $row->aliases, true), [$old]));
                DB::table(self::REGISTRY)->where('id', $row->id)->update(['label' => $old, 'aliases' => json_encode($aliases), 'updated_at' => now()]);
            }
            $this->forget();
        }
    }

    private function forget(): void
    {
        app(SheetHeaderService::class)->forgetCache(self::SHEET);
    }
};
