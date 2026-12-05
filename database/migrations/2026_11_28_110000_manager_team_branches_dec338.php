<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * DEC-338 (owner 28-11): branch access stays the rule for who sees what, and these 14 managers get the branches where
 * their team works. For each one: every branch of an active employee below them on the reporting chain that they have no
 * active branch scope for is added (a revoked row is reactivated, as UserScopeService::grant()). Nothing is removed. What
 * it adds is noted in `storage/app/private/migration-backups/dec338-{database}.json`, so down() deactivates exactly that.
 */
return new class extends Migration
{
    /** The managers found on 28-11 (health report item 5). */
    private const MANAGERS = ['BMPL-0001', 'BMPL-0014', 'BMPL-0031', 'BMPL-0034', 'BMPL-0038', 'BMPL-0070', 'BMPL-0082',
        'BMPL-0088', 'BMPL-0092', 'BMPL-0094', 'BMPL-0118', 'BMPL-0121', 'BMPL-0212', 'BMPL-0225'];

    public function up(): void
    {
        foreach (['xlr8_admin_user_scopes', 'xlr8_admin_employee', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }
        $employees = DB::table('xlr8_admin_employee')->whereNull('deleted_at')->whereNull('separation_date')
            ->get(['code', 'reporting_manager_code', 'primary_branch_code']);
        $children = [];
        $branchOf = [];
        foreach ($employees as $e) {
            $code = strtoupper((string) $e->code);
            $branchOf[$code] = (string) $e->primary_branch_code;
            if ($e->reporting_manager_code) {
                $children[strtoupper((string) $e->reporting_manager_code)][] = $code;
            }
        }
        $note = [];
        $today = now()->toDateString();
        foreach (self::MANAGERS as $manager) {
            $userId = DB::table('users')->where('emp_code', $manager)->where('is_active', 1)->value('id');
            if ($userId === null) {
                continue;
            }
            $active = DB::table('xlr8_admin_user_scopes')->where('user_id', $userId)->where('scope_type', 'branch')
                ->where('is_active', 1)->whereNull('deleted_at')->pluck('scope_code')->all();
            if ($active === []) {
                continue;   // no branch rows = every branch already
            }
            $branches = [];
            $stack = $children[$manager] ?? [];
            $seen = [];
            while ($stack !== []) {
                $code = array_pop($stack);
                if (isset($seen[$code])) {
                    continue;
                }
                $seen[$code] = true;
                if (($branchOf[$code] ?? '') !== '') {
                    $branches[$branchOf[$code]] = true;
                }
                foreach ($children[$code] ?? [] as $child) {
                    $stack[] = $child;
                }
            }
            foreach (array_diff(array_keys($branches), $active) as $branch) {
                $row = DB::table('xlr8_admin_user_scopes')->where(['user_id' => $userId, 'scope_type' => 'branch', 'scope_code' => $branch])->first();
                if ($row) {
                    DB::table('xlr8_admin_user_scopes')->where('id', $row->id)
                        ->update(['is_active' => 1, 'deleted_at' => null, 'deleted_by' => null, 'from_date' => $today, 'to_date' => null, 'updated_at' => now()]);
                    $note[] = ['id' => $row->id, 'reactivated' => true];
                } else {
                    $id = DB::table('xlr8_admin_user_scopes')->insertGetId(['user_id' => $userId, 'scope_type' => 'branch', 'scope_code' => $branch,
                        'is_active' => 1, 'from_date' => $today, 'created_at' => now(), 'updated_at' => now()]);
                    $note[] = ['id' => $id, 'reactivated' => false];
                }
            }
        }
        Storage::disk('local')->put($this->notePath(), (string) json_encode($note));
    }

    public function down(): void
    {
        $note = Storage::disk('local')->exists($this->notePath()) ? (array) json_decode((string) Storage::disk('local')->get($this->notePath()), true) : [];
        if ($note === [] || ! Schema::hasTable('xlr8_admin_user_scopes')) {
            return;
        }
        foreach ($note as $n) {
            DB::table('xlr8_admin_user_scopes')->where('id', $n['id'])->update(['is_active' => 0, 'to_date' => now()->toDateString(), 'updated_at' => now()]);
        }
        Storage::disk('local')->delete($this->notePath());
    }

    /** Where up() notes what it added (per database). */
    private function notePath(): string
    {
        return 'private/migration-backups/dec338-'.DB::connection()->getDatabaseName().'.json';
    }
};
