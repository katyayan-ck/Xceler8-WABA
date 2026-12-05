<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-216 / finding D-15 (owner 24-10 "retire"): the colour master screen (Vehicle → Colour, `admin/vehicle/color`,
 * never in the menu, 0 rows) is removed, so its rights `veh.clr.vw / cr / ed / dl` guard nothing. They are removed with
 * their designation / user grants and denials. The exact rows removed are saved first to
 * `storage/app/private/migration-backups/dec216-veh-clr-{database}.json` (one file per database); down() puts them back from that file. The table
 * `xlr8_vehicle_color` stays (the lead form references it — D-18 on hold — and Track B migrates it); the VEH process
 * code `CLR` keeps its response-code number.
 */
return new class extends Migration
{
    private const NAMES = ['veh.clr.vw', 'veh.clr.cr', 'veh.clr.ed', 'veh.clr.dl'];

    private function backupFile(): string
    {
        return storage_path('app/private/migration-backups/dec216-veh-clr-'.DB::connection()->getDatabaseName().'.json');
    }

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions')) {
            return;
        }
        $permissions = DB::table('xlr8_iam_permissions')->whereIn('name', self::NAMES)->where('guard_name', 'web')->get();
        if ($permissions->isEmpty()) {
            return;
        }
        $ids = $permissions->pluck('id')->all();
        $backup = [
            'permissions' => $permissions->map(fn ($p) => (array) $p)->all(),
            'role_has_permissions' => DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->get()->map(fn ($r) => (array) $r)->all(),
            'model_has_permissions' => DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->get()->map(fn ($r) => (array) $r)->all(),
            'denials' => Schema::hasTable('xlr8_iam_user_permission_denials')
                ? DB::table('xlr8_iam_user_permission_denials')->whereIn('permission_id', $ids)->get()->map(fn ($r) => (array) $r)->all() : [],
        ];
        File::ensureDirectoryExists(dirname($this->backupFile()));
        File::put($this->backupFile(), json_encode($backup, JSON_PRETTY_PRINT));

        DB::table('xlr8_iam_role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('xlr8_iam_model_has_permissions')->whereIn('permission_id', $ids)->delete();
        if (Schema::hasTable('xlr8_iam_user_permission_denials')) {
            DB::table('xlr8_iam_user_permission_denials')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('xlr8_iam_permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || ! File::exists($this->backupFile())) {
            return;
        }
        $backup = json_decode((string) File::get($this->backupFile()), true) ?: [];
        foreach ($backup['permissions'] ?? [] as $row) {
            DB::table('xlr8_iam_permissions')->insertOrIgnore($row);
        }
        foreach (['role_has_permissions' => 'xlr8_iam_role_has_permissions', 'model_has_permissions' => 'xlr8_iam_model_has_permissions',
            'denials' => 'xlr8_iam_user_permission_denials'] as $key => $table) {
            if (Schema::hasTable($table)) {
                foreach ($backup[$key] ?? [] as $row) {
                    DB::table($table)->insertOrIgnore($row);
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
