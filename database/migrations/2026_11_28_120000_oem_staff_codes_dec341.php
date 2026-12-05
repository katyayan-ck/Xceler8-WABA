<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-341 (BUG-332, owner 28-11): the employee code of each staff name the OEM workbooks bring — Retail SC Name, Labour
 * FQC Name / First Technician, RO Billed SA Name — filled by the import (`EmployeeMatcher`: Mile Id, then the unique name).
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> table => [code column => after column] */
    private const COLUMNS = [
        'xlr8_oem_retail_invoices' => ['sc_employee_code' => 'sc_name'],
        'xlr8_oem_svc_labour' => ['fqc_code' => 'fqc_name', 'first_technician_code' => 'first_technician'],
        'xlr8_oem_svc_bills' => ['sa_code' => 'sa_name'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table, $columns) {
                foreach ($columns as $column => $after) {
                    if (! Schema::hasColumn($table, $column)) {
                        $definition = $t->string($column, 30)->nullable();
                        if (Schema::hasColumn($table, $after)) {
                            $definition->after($after);
                        }
                        $t->index($column);
                    }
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
                Schema::table($table, function (Blueprint $t) use ($drop) {
                    foreach ($drop as $column) {
                        $t->dropIndex([$column]);
                    }
                    $t->dropColumn($drop);
                });
            }
        }
    }
};
