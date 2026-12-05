<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-289 (owner 22-11): capture the new columns of the owner's UserData workbook on the employee as they come — no rules
 * on them yet (their logic is defined later): OEM Mile training status / expiry, actual skill status, the expense rule
 * approver and authenticator, and from the HRMS sheets the CUG SIM number, HRMS employee type / status, sub department
 * and office location. Nullable columns only; down() drops them.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_admin_employee';

    /** Add the columns that are missing (after `mile_id`). */
    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            $after = 'mile_id';
            foreach ($this->columns() as $name => $define) {
                if (! Schema::hasColumn(self::TABLE, $name)) {
                    $define($table, $name)->nullable()->after($after);
                }
                $after = $name;
            }
        });
    }

    /** Drop the columns again. */
    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        $present = array_values(array_filter(array_keys($this->columns()), fn (string $name) => Schema::hasColumn(self::TABLE, $name)));
        if ($present !== []) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($present));
        }
    }

    /** @return array<string, callable(Blueprint, string): ColumnDefinition> */
    private function columns(): array
    {
        $text = fn (int $length) => fn (Blueprint $t, string $name) => $t->string($name, $length);

        return [
            'mile_training_status' => $text(50),
            'mile_training_expiry' => fn (Blueprint $t, string $name) => $t->date($name),
            'actual_skill_status' => $text(50),
            'expense_rule_approval' => $text(150),
            'expense_authenticator' => $text(150),
            'cug_sim_number' => $text(20),
            'hrms_employee_type' => $text(50),
            'hrms_employee_status' => $text(50),
            'sub_department' => $text(100),
            'office_location' => $text(150),
        ];
    }
};
