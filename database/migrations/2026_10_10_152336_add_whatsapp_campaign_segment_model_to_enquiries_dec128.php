<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-128 (owner 10-10, lite): the WhatsApp campaign's segment and model on the enquiry. The dev/admin form and list
 * used these fields, but the columns never existed. Guarded; down() drops only these two columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_crm_enquiries') && ! Schema::hasColumn('xlr8_crm_enquiries', 'wapp_campaign_segment')) {
            Schema::table('xlr8_crm_enquiries', function (Blueprint $table) {
                $table->string('wapp_campaign_segment', 50)->nullable()->after('wapp_campaign_date');
                $table->string('wapp_campaign_model', 150)->nullable()->after('wapp_campaign_segment');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_crm_enquiries') && Schema::hasColumn('xlr8_crm_enquiries', 'wapp_campaign_segment')) {
            Schema::table('xlr8_crm_enquiries', function (Blueprint $table) {
                $table->dropColumn(['wapp_campaign_segment', 'wapp_campaign_model']);
            });
        }
    }
};
