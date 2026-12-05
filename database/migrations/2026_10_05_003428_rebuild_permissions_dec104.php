<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * DEC-104 (F5): permissions become lower-case dotted short codes `{module}.{process}.{activity}` (`sls.bkng.cr`).
 *
 * - every `MOD_PROC_ACT` / `MOD_ACT` row is renamed in place (ids kept, so role / user grants and denials survive);
 *   the process part is the IAM process code lower-cased, `{MOD}_GEN` written `gen`; standard activities shortened
 *   (VIEW vw, CREATE cr, EDIT ed, DELETE dl, MANAGE mg, EXPORT ex, IMPORT im, REPORT rp, ADMIN ad, APPROVE ap),
 *   business steps lower-cased (`order_verify`);
 * - the two legacy names still checked by code are renamed (`admin.dashboard` → `sys.dash.vw`,
 *   `performance.view` → `sys.perf.vw`) under new IAM processes SYS.DASH / SYS.PERF;
 * - every other legacy name (`*`, `branch.view` …, none checked by code) is retired with its grants.
 *
 * Rule-based, so it gives the same result on every environment. Everything touched is first copied to
 * `xlr8_iam_permission_backup_dec104`; down() restores the names, the retired rows and their grants from it.
 */
return new class extends Migration
{
    private const BACKUP = 'xlr8_iam_permission_backup_dec104';

    private const ACTIVITIES = ['VIEW' => 'vw', 'CREATE' => 'cr', 'EDIT' => 'ed', 'DELETE' => 'dl', 'MANAGE' => 'mg',
        'EXPORT' => 'ex', 'IMPORT' => 'im', 'REPORT' => 'rp', 'ADMIN' => 'ad', 'APPROVE' => 'ap', 'UPDATE' => 'ed'];

    private const LEGACY_KEEP = ['admin.dashboard' => ['sys.dash.vw', 'SYS', 'DASH'], 'performance.view' => ['sys.perf.vw', 'SYS', 'PERF']];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_iam_permissions') || Schema::hasTable(self::BACKUP)) {
            return;   // done already
        }
        Schema::create(self::BACKUP, function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);            // PERM | ROLE | MODEL | DENIAL
            $t->unsignedBigInteger('permission_id');
            $t->json('row');
            $t->timestamp('created_at')->nullable();
        });

        $now = now();
        foreach (['DASH' => 'Dashboard', 'PERF' => 'Performance report'] as $code => $name) {
            if (Schema::hasTable('xlr8_iam_process') && ! DB::table('xlr8_iam_process')->where('module_code', 'SYS')->where('code', $code)->exists()) {
                DB::table('xlr8_iam_process')->insert(['module_code' => 'SYS', 'code' => $code, 'name' => $name,
                    'description' => 'DEC-104', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        DB::transaction(function () use ($now) {
            foreach (DB::table('xlr8_iam_permissions')->orderBy('id')->get() as $p) {
                $new = $this->newName($p);
                DB::table(self::BACKUP)->insert(['kind' => 'PERM', 'permission_id' => $p->id, 'row' => json_encode((array) $p), 'created_at' => $now]);
                if ($new === null) {
                    $this->backupGrants($p->id, $now);
                    DB::table('xlr8_iam_role_has_permissions')->where('permission_id', $p->id)->delete();
                    DB::table('xlr8_iam_model_has_permissions')->where('permission_id', $p->id)->delete();
                    if (Schema::hasTable('xlr8_iam_user_permission_denials')) {
                        DB::table('xlr8_iam_user_permission_denials')->where('permission_id', $p->id)->delete();
                    }
                    DB::table('xlr8_iam_permissions')->where('id', $p->id)->delete();

                    continue;
                }
                [$name, $module, $process] = $new;
                DB::table('xlr8_iam_permissions')->where('id', $p->id)->update(['name' => $name, 'module_code' => $module, 'process_code' => $process, 'updated_at' => $now]);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            return;
        }
        DB::transaction(function () {
            foreach (DB::table(self::BACKUP)->where('kind', 'PERM')->get() as $b) {
                $row = json_decode($b->row, true);
                DB::table('xlr8_iam_permissions')->updateOrInsert(['id' => $row['id']], $row);
            }
            $grants = ['ROLE' => 'xlr8_iam_role_has_permissions', 'MODEL' => 'xlr8_iam_model_has_permissions', 'DENIAL' => 'xlr8_iam_user_permission_denials'];
            foreach ($grants as $kind => $table) {
                foreach (DB::table(self::BACKUP)->where('kind', $kind)->get() as $b) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->insertOrIgnore(json_decode($b->row, true));
                    }
                }
            }
        });
        if (Schema::hasTable('xlr8_iam_process')) {
            DB::table('xlr8_iam_process')->where('module_code', 'SYS')->whereIn('code', ['DASH', 'PERF'])->where('description', 'DEC-104')->delete();
        }
        Schema::drop(self::BACKUP);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array{0: string, 1: string, 2: string}|null new name, module, process — null = retire */
    private function newName(object $p): ?array
    {
        $n = (string) $p->name;
        if (isset(self::LEGACY_KEEP[$n])) {
            return self::LEGACY_KEEP[$n];
        }
        $act = fn (string $a) => self::ACTIVITIES[$a] ?? strtolower($a);
        if (preg_match('/^([A-Z]+)_([A-Z0-9]+)_([A-Z_]+)$/', $n, $m)) {
            $proc = ($p->process_code && str_starts_with(substr($n, strlen($m[1]) + 1), $p->process_code.'_')) ? $p->process_code : $m[2];
            $rest = substr($n, strlen($m[1]) + 1 + strlen($proc) + 1);
            $short = $proc === $m[1].'_GEN' ? 'gen' : strtolower($proc);

            return [strtolower($m[1]).'.'.$short.'.'.$act($rest), $m[1], $proc];
        }
        if (preg_match('/^([A-Z]+)_([A-Z_]+)$/', $n, $m)) {
            return [strtolower($m[1]).'.gen.'.$act($m[2]), $m[1], $m[1].'_GEN'];
        }

        return null;
    }

    private function backupGrants(int $id, $now): void
    {
        foreach (['ROLE' => 'xlr8_iam_role_has_permissions', 'MODEL' => 'xlr8_iam_model_has_permissions', 'DENIAL' => 'xlr8_iam_user_permission_denials'] as $kind => $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->where('permission_id', $id)->get() as $g) {
                DB::table(self::BACKUP)->insert(['kind' => $kind, 'permission_id' => $id, 'row' => json_encode((array) $g), 'created_at' => $now]);
            }
        }
    }
};
