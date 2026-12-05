<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-250 (owner 14-11): the CEO designation may open and run the Pricing Run — it gets the existing codes
 * `prc.wkfl.vw` (view), `prc.wkfl.mg` (run) and `adm.prc.vw` (the Pricing menu); no new permission is minted.
 * Guarded (designation / permission missing → nothing done). The grants it adds are noted in
 * `storage/app/private/migration-backups/dec250-{database}.json`, so down() removes only those.
 */
return new class extends Migration
{
    private const DESIGNATION = 'CEO';

    /** @var list<string> */
    private const PERMISSIONS = ['prc.wkfl.vw', 'prc.wkfl.mg', 'adm.prc.vw'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_admin_designation') || ! Schema::hasTable('xlr8_iam_role_has_permissions')) {
            return;
        }
        $role = DB::table('xlr8_admin_designation')->where('name', self::DESIGNATION)->where('guard_name', 'web')->value('id');
        if ($role === null) {
            return;
        }
        $added = [];
        foreach (DB::table('xlr8_iam_permissions')->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->pluck('id', 'name') as $name => $id) {
            if (! DB::table('xlr8_iam_role_has_permissions')->where(['permission_id' => $id, 'role_id' => $role])->exists()) {
                DB::table('xlr8_iam_role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $role]);
                $added[] = $name;
            }
        }
        Storage::disk('local')->put($this->notePath(), (string) json_encode(['role_id' => $role, 'added' => $added]));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $note = Storage::disk('local')->exists($this->notePath()) ? (array) json_decode((string) Storage::disk('local')->get($this->notePath()), true) : [];
        if (($note['added'] ?? []) === [] || ! Schema::hasTable('xlr8_iam_role_has_permissions')) {
            return;
        }
        $ids = DB::table('xlr8_iam_permissions')->whereIn('name', $note['added'])->where('guard_name', 'web')->pluck('id');
        DB::table('xlr8_iam_role_has_permissions')->where('role_id', $note['role_id'])->whereIn('permission_id', $ids)->delete();
        Storage::disk('local')->delete($this->notePath());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function notePath(): string
    {
        return 'private/migration-backups/dec250-'.DB::getDatabaseName().'.json';
    }
};
