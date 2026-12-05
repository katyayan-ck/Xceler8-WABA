<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-347 (owner 04-12): the Labour sheet of the Service Business Data workbook also brings "Verbatim Name" and
 * "Standard Hours" (highlighted in the 28-11 Sarathi file). Nullable columns only; down() drops them.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_oem_svc_labour';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $t) {
            if (! Schema::hasColumn(self::TABLE, 'verbatim_name')) {
                $t->string('verbatim_name', 255)->nullable()->after('labour_description')->comment('DEC-347: Labour "Verbatim Name"');
            }
            if (! Schema::hasColumn(self::TABLE, 'standard_hours')) {
                $t->decimal('standard_hours', 15, 2)->nullable()->after('verbatim_name')->comment('DEC-347: Labour "Standard Hours"');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        $drop = array_values(array_filter(['verbatim_name', 'standard_hours'], fn (string $c) => Schema::hasColumn(self::TABLE, $c)));
        if ($drop !== []) {
            Schema::table(self::TABLE, fn (Blueprint $t) => $t->dropColumn($drop));
        }
    }
};
