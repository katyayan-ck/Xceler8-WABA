<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * To-do S9 / 1.6 (DEC-107): the register of signed-in browsers shown on My account → Security. One row per web session:
 * the SHA-256 of the session id (never the raw id), where it came from and when it was last used. `signed_out_at` is
 * set when the user signs out there or ends it from another browser; the admin middleware `TrackWebSession` then ends
 * that browser's session on its next request. Written only by `App\Services\IAM\WebSessionService`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xlr8_iam_web_session')) {
            return;
        }

        Schema::create('xlr8_iam_web_session', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->char('session_hash', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('device_label', 100)->nullable();
            $table->timestamp('last_active_at')->nullable()->index();
            $table->timestamp('signed_out_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xlr8_iam_web_session');
    }
};
