<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-181 (owner 18-10-2026): test drives stored with a DMS stage code get the screen's label (Scheduled, Completed,
 * Cancelled). The original codes are kept in `xlr8_crm_testdrive_stage_dec181` (id → stage) so down() restores them.
 */
return new class extends Migration
{
    /** DMS code → label (TestDriveService::DMS_STAGES at the time of the migration). */
    private const MAP = [
        'TEST_DRIVE_BOOKED' => 'Scheduled',
        'TEST_DRIVE_IN_PROGRESS' => 'Scheduled',
        'TEST_DRIVE_COMPLETED' => 'Completed',
        'TEST_DRIVE_CANCELLED' => 'Cancelled',
        'AUTO_CANCELLED_BY_SYSTEM' => 'Cancelled',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_crm_testdrive') || Schema::hasTable('xlr8_crm_testdrive_stage_dec181')) {
            return;
        }
        Schema::create('xlr8_crm_testdrive_stage_dec181', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('stage', 100);
        });

        DB::transaction(function () {
            DB::statement('INSERT INTO xlr8_crm_testdrive_stage_dec181 (id, stage) SELECT id, stage FROM xlr8_crm_testdrive WHERE stage IN ('
                .implode(',', array_fill(0, count(self::MAP), '?')).')', array_keys(self::MAP));
            foreach (self::MAP as $code => $label) {
                DB::table('xlr8_crm_testdrive')->where('stage', $code)->update(['stage' => $label]);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_crm_testdrive_stage_dec181')) {
            return;
        }
        DB::statement('UPDATE xlr8_crm_testdrive t JOIN xlr8_crm_testdrive_stage_dec181 k ON k.id = t.id SET t.stage = k.stage');
        Schema::drop('xlr8_crm_testdrive_stage_dec181');
    }
};
