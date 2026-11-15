<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-271 (owner 16-11): a WhatsApp campaign enquiry keeps the id of the WhatsApp campaign that produced it (the
 * campaign module's own id — there is no campaign table for it here, so no foreign key). Written by
 * WhatsappEnquiryService::createCampaignEnquiry(). Guarded; down() removes what it adds.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_crm_enquiries';

    private const COLUMN = 'wapp_campaign_id';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && ! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $after = Schema::hasColumn(self::TABLE, 'wapp_campaign_name') ? 'wapp_campaign_name' : null;
                $column = $table->string(self::COLUMN, 50)->nullable()->index()->comment('DEC-271: id of the WhatsApp campaign the enquiry came from');
                if ($after !== null) {
                    $column->after($after);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropIndex([self::COLUMN]);
                $table->dropColumn(self::COLUMN);
            });
        }
    }
};
