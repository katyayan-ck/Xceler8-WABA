<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-293 (owner 25-11): the old platform WhatsApp stack retired by DEC-292 leaves two tables and one permission behind.
 * Drops `xlr8_comm_wa_thread` / `xlr8_comm_wa_message` only when they are empty (a table with rows is kept and reported,
 * never lost) and deletes `utl.comm.wa_inbox` with its designation / user links. `down()` recreates the tables as
 * DEC-061 built them (2026_09_28_130000_comms_plane_tables) and re-mints the permission.
 */
return new class extends Migration
{
    private const TABLES = ['xlr8_comm_wa_message', 'xlr8_comm_wa_thread'];

    private const PERMISSION = 'utl.comm.wa_inbox';

    /** Drop the empty tables and the permission. */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->count();
            if ($rows > 0) {
                // never drop data: keep the table and say so in the migrate output
                fwrite(STDERR, "DEC-293: {$table} kept — it has {$rows} row(s).\n");

                continue;
            }
            Schema::drop($table);
        }

        if (Schema::hasTable('xlr8_iam_permissions')) {
            $ids = DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->pluck('id');
            if ($ids->isNotEmpty()) {
                DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
                DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
                DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /** Recreate the two tables (DEC-061 shape) and the permission. */
    public function down(): void
    {
        if (! Schema::hasTable('xlr8_comm_wa_thread')) {
            Schema::create('xlr8_comm_wa_thread', function (Blueprint $t) {
                $t->id();
                $t->string('wa_id', 30)->unique();
                $t->boolean('is_group')->default(false);
                $t->string('title', 150)->nullable();
                $t->string('person_code', 50)->nullable()->index();
                $t->string('ref_type', 30)->nullable();
                $t->unsignedBigInteger('ref_id')->nullable();
                $t->unsignedBigInteger('assigned_to')->nullable()->index();
                $t->string('label', 10)->default('OPEN');
                $t->timestamp('session_expires_at')->nullable();
                $t->timestamp('last_message_at')->nullable();
                $t->unsignedInteger('unread')->default(0);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->unsignedBigInteger('deleted_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        if (! Schema::hasTable('xlr8_comm_wa_message')) {
            Schema::create('xlr8_comm_wa_message', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('thread_id')->index();
                $t->string('direction', 3);
                $t->string('type', 15)->default('TEXT');
                $t->text('text')->nullable();
                $t->unsignedBigInteger('doc_id')->nullable();
                $t->json('payload')->nullable();
                $t->string('sender_wa_id', 30)->nullable();
                $t->string('provider_message_id', 150)->nullable()->unique();
                $t->string('status', 12)->default('SENT');
                $t->unsignedBigInteger('outbox_id')->nullable();
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->timestamp('read_at')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('xlr8_iam_permissions') && ! DB::table('xlr8_iam_permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->exists()) {
            DB::table('xlr8_iam_permissions')->insert(['name' => self::PERMISSION, 'guard_name' => 'web', 'module_code' => 'UTL',
                'process_code' => 'COMM', 'description' => 'Use the shared WhatsApp inbox', 'created_at' => now(), 'updated_at' => now()]);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
