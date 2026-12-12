<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * DEC-368 (WhatsApp meeting 05-12, to-do 1.132): the purpose of a WhatsApp campaign.
 * - keyword master `WABA_CAMPAIGN_PURPOSE` with the owner's five values (renamed / extended on Utilities → Key values);
 * - `xlr8_waba_campaigns.purpose_code` (the value's code; blank on campaigns made before).
 * down() drops the column and the keyword with its values.
 */
return new class extends Migration
{
    private const KEYWORD = 'WABA_CAMPAIGN_PURPOSE';

    private const VALUES = [
        'NEW_ENQUIRY' => 'New Enquiry Generation',
        'FOLLOW_UP' => 'Follow-up',
        'SERVICE_REMINDER' => 'Service Reminder',
        'INSURANCE_RENEWAL' => 'Insurance Renewal',
        'OFFER_EVENT' => 'Offer / Event',
    ];

    public function up(): void
    {
        if (Schema::hasTable('xlr8_waba_campaigns') && ! Schema::hasColumn('xlr8_waba_campaigns', 'purpose_code')) {
            Schema::table('xlr8_waba_campaigns', function (Blueprint $table) {
                $table->string('purpose_code', 30)->nullable()->after('name');
                $table->index('purpose_code', 'xlr8_waba_campaigns_purpose_code_index');
            });
        }
        if (Schema::hasTable('xlr8_utils_keyword_master') && ! DB::table('xlr8_utils_keyword_master')->where('code', self::KEYWORD)->exists()) {
            DB::table('xlr8_utils_keyword_master')->insert(['code' => self::KEYWORD, 'keyword' => 'WhatsApp Campaign Purpose',
                'description' => 'Purpose of a WhatsApp campaign (DEC-368)', 'details' => 'DEC-368', 'is_recursive' => 0, 'status' => 1,
                'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (Schema::hasTable('xlr8_utils_keyvalue')) {
            foreach (self::VALUES as $code => $value) {
                if (! DB::table('xlr8_utils_keyvalue')->where('keyword_code', self::KEYWORD)->where('code', $code)->exists()) {
                    DB::table('xlr8_utils_keyvalue')->insert(['keyword_code' => self::KEYWORD, 'code' => $code, 'value' => $value,
                        'details' => 'DEC-368', 'parent_id' => null, 'level' => 0, 'status' => 1, 'is_active' => 1,
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_waba_campaigns') && Schema::hasColumn('xlr8_waba_campaigns', 'purpose_code')) {
            Schema::table('xlr8_waba_campaigns', function (Blueprint $table) {
                $table->dropIndex('xlr8_waba_campaigns_purpose_code_index');
                $table->dropColumn('purpose_code');
            });
        }
        if (Schema::hasTable('xlr8_utils_keyvalue')) {
            DB::table('xlr8_utils_keyvalue')->where('keyword_code', self::KEYWORD)->delete();
        }
        if (Schema::hasTable('xlr8_utils_keyword_master')) {
            DB::table('xlr8_utils_keyword_master')->where('code', self::KEYWORD)->delete();
        }
    }
};
