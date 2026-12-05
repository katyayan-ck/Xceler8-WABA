<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-302 (owner 24-11): the follow-up log of the concern forms — Pre Sales, Post Sales, ITC (Sales → Concern) and the
 * service concerns (Service → Concern). One row per follow-up: the concern (`concern_page` + `concern_id`), remarks, the
 * next follow-up date and time; the files are in the media library (`attachments`). "Done by" and the date / time are
 * the audit columns. Written only by `ConcernFollowupService`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_oem_concern_followups')) {
            return;
        }
        Schema::create('xlr8_oem_concern_followups', function (Blueprint $t) {
            $t->id();
            $t->string('concern_page', 10);
            $t->unsignedBigInteger('concern_id');
            $t->text('remarks');
            $t->dateTime('next_followup_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->unsignedBigInteger('deleted_by')->nullable();

            $t->index(['concern_page', 'concern_id'], 'xlr8_oem_concern_followups_concern_index');
            $t->index('next_followup_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('xlr8_oem_concern_followups')) {
            Schema::drop('xlr8_oem_concern_followups');
        }
    }
};
