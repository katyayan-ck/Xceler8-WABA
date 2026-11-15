<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-270 (owner 16-11): each vehicle segment holds the WhatsApp Business phone number id its Sales, Service and
 * Insurance CRM teams send from (letters and digits, max 15; blank = not set). The numbers live in the WhatsApp
 * account, not in a table here, so there is no foreign key. Guarded; down() removes what it adds.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_segment';

    /** @var array<string, string> column => comment */
    private const COLUMNS = [
        'sales_waba_id' => 'DEC-270: WhatsApp phone number id of the Sales CRM team (SLS)',
        'service_waba_id' => 'DEC-270: WhatsApp phone number id of the Service CRM team (SRV)',
        'insurance_waba_id' => 'DEC-270: WhatsApp phone number id of the Insurance CRM team (INS)',
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        $after = 'name';
        foreach (self::COLUMNS as $column => $comment) {
            if (! Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, function (Blueprint $table) use ($column, $comment, $after) {
                    $table->string($column, 15)->nullable()->after($after)->index()->comment($comment);
                });
            }
            $after = $column;
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        foreach (array_keys(self::COLUMNS) as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, function (Blueprint $table) use ($column) {
                    $table->dropIndex([$column]);
                    $table->dropColumn($column);
                });
            }
        }
    }
};
