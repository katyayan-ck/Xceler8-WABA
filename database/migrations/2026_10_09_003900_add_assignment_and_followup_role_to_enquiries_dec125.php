<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-125 (owner 09-10, lite): CRE / CRM assignment on the enquiry (employee codes + when), and which role wrote an
 * enquiry follow-up (`FSC` / `CRM`; CRE follow-ups keep their own table). Guarded; down() drops only these columns.
 */
return new class extends Migration
{
    private const ENQUIRY_COLUMNS = ['assigned_cre_code', 'assigned_cre_at', 'assigned_crm_code', 'assigned_crm_at'];

    public function up(): void
    {
        if (Schema::hasTable('xlr8_crm_enquiries') && ! Schema::hasColumn('xlr8_crm_enquiries', 'assigned_cre_code')) {
            Schema::table('xlr8_crm_enquiries', function (Blueprint $table) {
                $table->string('assigned_cre_code', 25)->nullable()->after('sc_mile_id')->index();
                $table->dateTime('assigned_cre_at')->nullable()->after('assigned_cre_code');
                $table->string('assigned_crm_code', 25)->nullable()->after('assigned_cre_at')->index();
                $table->dateTime('assigned_crm_at')->nullable()->after('assigned_crm_code');
            });
        }
        if (Schema::hasTable('xlr8_crm_enquiries_fup') && ! Schema::hasColumn('xlr8_crm_enquiries_fup', 'fup_role')) {
            Schema::table('xlr8_crm_enquiries_fup', function (Blueprint $table) {
                $table->string('fup_role', 10)->nullable()->after('sc_mile_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_crm_enquiries') && Schema::hasColumn('xlr8_crm_enquiries', 'assigned_cre_code')) {
            Schema::table('xlr8_crm_enquiries', function (Blueprint $table) {
                $table->dropIndex(['assigned_cre_code']);
                $table->dropIndex(['assigned_crm_code']);
                $table->dropColumn(self::ENQUIRY_COLUMNS);
            });
        }
        if (Schema::hasTable('xlr8_crm_enquiries_fup') && Schema::hasColumn('xlr8_crm_enquiries_fup', 'fup_role')) {
            Schema::table('xlr8_crm_enquiries_fup', function (Blueprint $table) {
                $table->dropIndex(['fup_role']);
                $table->dropColumn('fup_role');
            });
        }
    }
};
