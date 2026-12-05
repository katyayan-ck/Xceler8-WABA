<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-216 / finding D-07 (owner 24-10 "drop"): five legacy tables nothing reads or writes any more — the dated extra
 * roles, user ↔ division and user ↔ branch pivots, the old approval hierarchy and the setting-topic table (their only
 * users were the `users:reset` purge list and two models, removed in the same change). Before each drop the table's
 * definition and rows are saved to `storage/app/private/migration-backups/dec216-legacy-{database}.json`; down()
 * recreates each table from its saved definition and puts the rows back.
 */
return new class extends Migration
{
    private const TABLES = [
        'xlr8_iam_user_role_pivot',
        'xlr8_iam_user_division_pivot',
        'xlr8_user_branches',
        'xlr8_admin_approval_hierarchies',
        'xlr8_utils_system_setting_topic',
    ];

    private function backupFile(): string
    {
        return storage_path('app/private/migration-backups/dec216-legacy-'.DB::connection()->getDatabaseName().'.json');
    }

    public function up(): void
    {
        $backup = File::exists($this->backupFile()) ? (json_decode((string) File::get($this->backupFile()), true) ?: []) : [];
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $create = (array) DB::selectOne('SHOW CREATE TABLE `'.$table.'`');
            $backup[$table] = [
                'create' => (string) ($create['Create Table'] ?? array_values($create)[1] ?? ''),
                'rows' => DB::table($table)->get()->map(fn ($r) => (array) $r)->all(),
            ];
        }
        File::ensureDirectoryExists(dirname($this->backupFile()));
        File::put($this->backupFile(), json_encode($backup, JSON_PRETTY_PRINT));

        foreach (self::TABLES as $table) {
            if (isset($backup[$table]) && Schema::hasTable($table)) {
                Schema::drop($table);   // D-07: unused; definition + rows saved above
            }
        }
    }

    public function down(): void
    {
        if (! File::exists($this->backupFile())) {
            return;
        }
        $backup = json_decode((string) File::get($this->backupFile()), true) ?: [];
        foreach (self::TABLES as $table) {
            if (! isset($backup[$table]) || Schema::hasTable($table) || ($backup[$table]['create'] ?? '') === '') {
                continue;
            }
            DB::statement($backup[$table]['create']);
            foreach (array_chunk($backup[$table]['rows'] ?? [], 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }
};
