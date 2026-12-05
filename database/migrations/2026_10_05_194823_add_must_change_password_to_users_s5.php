<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * To-do S5 / 1.2 (DEC-106): `users.must_change_password` — set when an administrator creates a user or sets someone
 * else's password while Settings `account.force_change_after_admin_reset` is on; cleared when the user chooses their own
 * password. `EnforcePasswordExpiry` sends a flagged user to My Account until then. Existing rows start unflagged.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('must_change_password')->default(false)->after('password_changed_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'must_change_password')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('must_change_password');
            });
        }
    }
};
