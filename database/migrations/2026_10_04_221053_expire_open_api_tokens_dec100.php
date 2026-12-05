<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-100 (S3): app sign-in tokens expire (site setting `security.app_token_days`, 30 days). Tokens issued without an
 * expiry get one 30 days from now, so nobody is signed out at deploy time. down() cannot know which rows had none, so it
 * leaves the dates in place (expiring is the safe direction).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personal_access_tokens') || ! Schema::hasColumn('personal_access_tokens', 'expires_at')) {
            return;
        }
        DB::table('personal_access_tokens')->whereNull('expires_at')->update(['expires_at' => now()->addDays(30)]);
    }

    public function down(): void
    {
        // intentionally a no-op: see the class doc
    }
};
