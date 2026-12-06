<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-360 (to-do 1.138): when each user last saw a sales record's chat tabs (WhatsApp, Team) — the per-user unread count
 * of the floating chat bubble. Written only by `App\Services\Sales\Chat\RecordChatService`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_sales_chat_reads')) {
            return;
        }
        Schema::create('xlr8_sales_chat_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('record_type', 20)->comment('ENQUIRY / OTF / QUOTE / BOOKING');
            $table->unsignedBigInteger('record_id');
            $table->string('tab', 10)->comment('WA = WhatsApp, TEAM = team chat');
            $table->timestamp('seen_at');
            $table->timestamps();
            $table->unique(['user_id', 'record_type', 'record_id', 'tab'], 'sales_chat_reads_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_sales_chat_reads');
    }
};
