<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-332 (owner 28-11, with DEC-318 and DEC-327): the CXH designation holds no rights (DEC-327), so the WhatsApp rights
 * that DEC-318 gives the sales chain reach Deepmala (BMPL-0772, the CXH above the CREs) as user-level permissions: the
 * inbox `waba.winb.mg` and the dashboard `waba.wdsh.vw`. What it grants is noted in
 * `storage/app/private/migration-backups/dec332-{database}.json`, so down() removes exactly that.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> employee code => permission codes */
    private const GRANTS = ['BMPL-0772' => ['waba.winb.mg', 'waba.wdsh.vw']];

    public function up(): void
    {
        foreach (['xlr8_iam_permissions', 'xlr8_iam_model_has_permissions', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }
        $userClass = config('auth.providers.users.model', 'App\Models\User');
        $granted = [];
        foreach (self::GRANTS as $empCode => $codes) {
            $userId = DB::table('users')->where('emp_code', $empCode)->value('id');
            if ($userId === null) {
                continue;
            }
            foreach (DB::table('xlr8_iam_permissions')->whereIn('name', $codes)->where('guard_name', 'web')->pluck('id') as $id) {
                $exists = DB::table('xlr8_iam_model_has_permissions')
                    ->where(['permission_id' => $id, 'model_type' => $userClass, 'model_id' => $userId])->exists();
                if (! $exists) {
                    DB::table('xlr8_iam_model_has_permissions')->insert(['permission_id' => $id, 'model_type' => $userClass, 'model_id' => $userId]);
                    $granted[] = ['user_id' => $userId, 'permission_id' => $id];
                }
            }
        }
        Storage::disk('local')->put($this->notePath(), (string) json_encode(['granted' => $granted]));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $note = Storage::disk('local')->exists($this->notePath()) ? (array) json_decode((string) Storage::disk('local')->get($this->notePath()), true) : [];
        if ($note === [] || ! Schema::hasTable('xlr8_iam_model_has_permissions')) {
            return;
        }
        $userClass = config('auth.providers.users.model', 'App\Models\User');
        foreach ($note['granted'] ?? [] as $g) {
            DB::table('xlr8_iam_model_has_permissions')
                ->where(['permission_id' => $g['permission_id'], 'model_type' => $userClass, 'model_id' => $g['user_id']])->delete();
        }
        Storage::disk('local')->delete($this->notePath());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Where up() notes what it granted (per database, so the test copy keeps its own). */
    private function notePath(): string
    {
        return 'private/migration-backups/dec332-'.DB::connection()->getDatabaseName().'.json';
    }
};
