<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-236 — the pricing run reverts step by step: every recorded change carries the step that made it
 * (`vehicle_pricing`, `additional`, `addons`, `rto_insurance`, `recalculate`; null = the classic process / start).
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_pricing_session_changes';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, 'step')) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('step', 20)->nullable()->after('import_session_id');
            $table->index(['import_session_id', 'step'], 'xlr8_vps_changes_session_step_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'step')) {
            return;
        }
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropIndex('xlr8_vps_changes_session_step_index');
            $table->dropColumn('step');
        });
    }
};
