<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * DEC-370 (WhatsApp meeting 05-12, to-do 1.134): event messages (booking confirmation, vehicle received, RC information,
 * delivery congratulations) are grouped as date-wise campaigns — `xlr8_waba_campaigns.event_code` names the event.
 * down() drops the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_waba_campaigns') && ! Schema::hasColumn('xlr8_waba_campaigns', 'event_code')) {
            Schema::table('xlr8_waba_campaigns', function (Blueprint $table) {
                $table->string('event_code', 30)->nullable()->after('purpose_code');
                $table->index(['event_code', 'account_code'], 'xlr8_waba_campaigns_event_account_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_waba_campaigns') && Schema::hasColumn('xlr8_waba_campaigns', 'event_code')) {
            Schema::table('xlr8_waba_campaigns', function (Blueprint $table) {
                $table->dropIndex('xlr8_waba_campaigns_event_account_index');
                $table->dropColumn('event_code');
            });
        }
    }
};
