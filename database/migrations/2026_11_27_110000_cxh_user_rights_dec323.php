<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-327 (owner 27-11): the two Customer Experience Heads get their rights as user-level permissions and the CXH
 * designation keeps none.
 * - Deepmala (BMPL-0772, Sales): enquiries, CRM Sales and concerns in full; Exchange, Finance, Refund and Claims view only;
 *   the CRM Data and Concern Data imports with the Sales imports page.
 * - Tejesvi (BMPL-0774, Service): Service → Concern in full and the service Concern Data import with the Service imports page.
 * Patterns end in `*` (every code of the process) or name one code. What it grants and removes is noted in
 * `storage/app/private/migration-backups/dec323-{database}.json`, so down() reverts exactly that.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> employee code => permission codes / patterns */
    private const GRANTS = [
        'BMPL-0772' => [
            'sls.enqr.*', 'sls.crm.*', 'sls.ocnc.*', 'sls.cncn.vw', 'sls.cncn.ed',
            'sls.exch.*', 'sls.fin.*', 'sls.rfnd.*', 'sls.clam.vw',   // these processes hold view codes only
            'sls.cncd.im', 'imp.sales.vw', 'utl.import.vw',          // CRM Data = sls.enqr.im (above)
        ],
        'BMPL-0774' => ['srv.scnc.vw', 'srv.scnc.ed', 'sls.scnd.im', 'imp.service.vw', 'utl.import.vw'],
    ];

    private const DESIGNATION = 'CXH';

    public function up(): void
    {
        foreach (['xlr8_iam_permissions', 'xlr8_iam_model_has_permissions', 'xlr8_iam_role_has_permissions', 'xlr8_admin_designation', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }
        $userClass = config('auth.providers.users.model', 'App\\Models\\User');
        $note = ['granted' => [], 'role_removed' => [], 'role_id' => null];
        foreach (self::GRANTS as $empCode => $patterns) {
            $userId = DB::table('users')->where('emp_code', $empCode)->value('id');
            if ($userId === null) {
                continue;
            }
            foreach ($this->permissionIds($patterns) as $id) {
                $exists = DB::table('xlr8_iam_model_has_permissions')
                    ->where(['permission_id' => $id, 'model_type' => $userClass, 'model_id' => $userId])->exists();
                if (! $exists) {
                    DB::table('xlr8_iam_model_has_permissions')->insert(['permission_id' => $id, 'model_type' => $userClass, 'model_id' => $userId]);
                    $note['granted'][] = ['user_id' => $userId, 'permission_id' => $id];
                }
            }
        }
        $roleId = DB::table('xlr8_admin_designation')->where('code', self::DESIGNATION)->value('id');
        if ($roleId !== null) {
            $note['role_id'] = $roleId;
            $note['role_removed'] = DB::table('xlr8_iam_role_has_permissions')->where('role_id', $roleId)->pluck('permission_id')->all();
            DB::table('xlr8_iam_role_has_permissions')->where('role_id', $roleId)->delete();
        }
        Storage::disk('local')->put($this->notePath(), (string) json_encode($note));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $note = Storage::disk('local')->exists($this->notePath()) ? (array) json_decode((string) Storage::disk('local')->get($this->notePath()), true) : [];
        if ($note === [] || ! Schema::hasTable('xlr8_iam_model_has_permissions')) {
            return;
        }
        $userClass = config('auth.providers.users.model', 'App\\Models\\User');
        foreach ($note['granted'] ?? [] as $g) {
            DB::table('xlr8_iam_model_has_permissions')
                ->where(['permission_id' => $g['permission_id'], 'model_type' => $userClass, 'model_id' => $g['user_id']])->delete();
        }
        foreach ($note['role_removed'] ?? [] as $permissionId) {
            DB::table('xlr8_iam_role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $note['role_id']]);
        }
        Storage::disk('local')->delete($this->notePath());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The ids of the web permissions named by the patterns (`x.y.*` = every code starting `x.y.`).
     *
     * @param  list<string>  $patterns
     * @return list<int>
     */
    private function permissionIds(array $patterns): array
    {
        $q = DB::table('xlr8_iam_permissions')->where('guard_name', 'web')->where(function ($q) use ($patterns) {
            foreach ($patterns as $p) {
                str_ends_with($p, '*') ? $q->orWhere('name', 'like', substr($p, 0, -1).'%') : $q->orWhere('name', $p);
            }
        });

        return array_map('intval', $q->pluck('id')->all());
    }

    private function notePath(): string
    {
        return 'private/migration-backups/dec323-'.DB::getDatabaseName().'.json';
    }
};
