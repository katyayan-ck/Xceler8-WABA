<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-257 (owner 14-11): pricing changes made outside a run that wait for the Recalculate — one row per changed rule row
 * (table + id) or setting (key), with its old and new values. Written only by `PendingChangeService`; cleared when the
 * recalculation finishes or the change is discarded. down() drops it only while it is empty.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_pricing_pending_changes';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('table_name', 64)->comment('the rule table, or "settings"');
            $table->string('row_key', 150)->comment('the row id, or the setting key');
            $table->string('action', 20)->comment('insert / update / delete / hard_delete / setting');
            $table->string('label', 255)->nullable()->comment('what changed, in words');
            $table->json('before')->nullable()->comment('the values before the first pending change');
            $table->json('after')->nullable()->comment('the values now');
            $table->timestamps();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->index(['table_name', 'row_key'], 'xlr8_vp_pending_row_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->count() === 0) {
            Schema::drop(self::TABLE);
        }
    }
};
