<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-294 (owner answers 17-11): Lab stores its Bill Date (`xlr8_oem_svc_labour.bill_date`, the Lab cut-off date) and
 * PRO and RO Open keep the values an upload replaced (`xlr8_oem_svc_pending_ros.pendency_history`,
 * `xlr8_oem_svc_ro_open.carryover_history`, JSON). down() removes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_oem_svc_labour') && ! Schema::hasColumn('xlr8_oem_svc_labour', 'bill_date')) {
            Schema::table('xlr8_oem_svc_labour', function (Blueprint $t) {
                $t->date('bill_date')->nullable()->after('ro_number');
                $t->index('bill_date');
            });
        }
        if (Schema::hasTable('xlr8_oem_svc_pending_ros') && ! Schema::hasColumn('xlr8_oem_svc_pending_ros', 'pendency_history')) {
            Schema::table('xlr8_oem_svc_pending_ros', function (Blueprint $t) {
                $t->json('pendency_history')->nullable()->after('pendency_remarks');
            });
        }
        if (Schema::hasTable('xlr8_oem_svc_ro_open') && ! Schema::hasColumn('xlr8_oem_svc_ro_open', 'carryover_history')) {
            Schema::table('xlr8_oem_svc_ro_open', function (Blueprint $t) {
                $t->json('carryover_history')->nullable()->after('carryover_remarks');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('xlr8_oem_svc_ro_open', 'carryover_history')) {
            Schema::table('xlr8_oem_svc_ro_open', function (Blueprint $t) {
                $t->dropColumn('carryover_history');
            });
        }
        if (Schema::hasColumn('xlr8_oem_svc_pending_ros', 'pendency_history')) {
            Schema::table('xlr8_oem_svc_pending_ros', function (Blueprint $t) {
                $t->dropColumn('pendency_history');
            });
        }
        if (Schema::hasColumn('xlr8_oem_svc_labour', 'bill_date')) {
            Schema::table('xlr8_oem_svc_labour', function (Blueprint $t) {
                $t->dropIndex(['bill_date']);
                $t->dropColumn('bill_date');
            });
        }
    }
};
