<?php

use App\Models\User;
use App\Services\IAM\DesignationPermissionMapService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-218 / B-2 (owner 24-10, "do a strict reset"): every designation holds exactly the rights of
 * `config/designation_permissions.php` (the owner's `permission-roles.xlsx`), a designation not listed holds none, and
 * every per-user direct grant and denial is removed. The superadmin's rows are not touched. The rows replaced are saved
 * first to `storage/app/private/migration-backups/dec218-designation-permissions-{database}.json`; down() puts them back.
 * The write goes through `DesignationPermissionMapService::apply()` (the same path as the seeder and the command).
 */
return new class extends Migration
{
    private function backupFile(): string
    {
        return storage_path('app/private/migration-backups/dec218-designation-permissions-'.DB::connection()->getDatabaseName().'.json');
    }

    /** @return list<int> designation ids other than the superadmin */
    private function roleIds(): array
    {
        return DB::table('xlr8_admin_designation')->where('guard_name', 'web')->where('name', '!=', 'superadmin')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_role_has_permissions') || ! Schema::hasTable('xlr8_admin_designation')) {
            return;
        }
        $userType = (new User)->getMorphClass();
        $backup = [
            'role_has_permissions' => DB::table('xlr8_iam_role_has_permissions')->whereIn('role_id', $this->roleIds())->get()->map(fn ($r) => (array) $r)->all(),
            'model_has_permissions' => DB::table('xlr8_iam_model_has_permissions')->where('model_type', $userType)->get()->map(fn ($r) => (array) $r)->all(),
            'denials' => Schema::hasTable('xlr8_iam_user_permission_denials')
                ? DB::table('xlr8_iam_user_permission_denials')->get()->map(fn ($r) => (array) $r)->all() : [],
        ];
        File::ensureDirectoryExists(dirname($this->backupFile()));
        File::put($this->backupFile(), json_encode($backup, JSON_PRETTY_PRINT));

        $report = app(DesignationPermissionMapService::class)->apply();
        if ($report['unknown'] !== []) {
            throw new RuntimeException('DEC-218: config/designation_permissions.php names unknown codes: '.implode(', ', $report['unknown']));
        }
    }

    public function down(): void
    {
        if (! File::exists($this->backupFile())) {
            return;
        }
        $backup = json_decode((string) File::get($this->backupFile()), true) ?: [];
        DB::transaction(function () use ($backup): void {
            DB::table('xlr8_iam_role_has_permissions')->whereIn('role_id', $this->roleIds())->delete();
            DB::table('xlr8_iam_model_has_permissions')->where('model_type', (new User)->getMorphClass())->delete();
            if (Schema::hasTable('xlr8_iam_user_permission_denials')) {
                DB::table('xlr8_iam_user_permission_denials')->delete();
            }
            foreach (['role_has_permissions' => 'xlr8_iam_role_has_permissions', 'model_has_permissions' => 'xlr8_iam_model_has_permissions',
                'denials' => 'xlr8_iam_user_permission_denials'] as $key => $table) {
                if (Schema::hasTable($table)) {
                    foreach (array_chunk($backup[$key] ?? [], 500) as $rows) {
                        DB::table($table)->insert($rows);
                    }
                }
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
