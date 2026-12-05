<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-167 (owner 15-10-2026): one name per column, project-wide.
 *
 * - `xlr8_booking_stock_master.chasis_no` → `chassis_no` (the typo; every other table says `chassis_no`).
 * - `users.employee_code` → `emp_code` (as `xlr8_admin_employee_history.emp_code`).
 *
 * A rename keeps the data, type and indexes. Each step runs only when the old column is there and the new one is not,
 * so it is safe to run twice; `down()` renames back.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string, 2: string}> table, old name, new name */
    private const RENAMES = [
        ['xlr8_booking_stock_master', 'chasis_no', 'chassis_no'],
        ['users', 'employee_code', 'emp_code'],
    ];

    public function up(): void
    {
        foreach (self::RENAMES as [$table, $from, $to]) {
            $this->rename($table, $from, $to);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMES as [$table, $from, $to]) {
            $this->rename($table, $to, $from);
        }
    }

    /** Rename one column when the table has `$from` and not yet `$to`. */
    private function rename(string $table, string $from, string $to): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $from) || Schema::hasColumn($table, $to)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($from, $to) {
            $blueprint->renameColumn($from, $to);
        });
    }
};
