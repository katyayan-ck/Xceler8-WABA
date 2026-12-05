<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Models\User;
use App\Services\IAM\AuditLogService;
use App\Support\Result;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tiered database backups and restore (DEC-191, owner 19-10). A backup is a full `mysqldump` of the application
 * database, gzip-compressed, in `{path}/{tier}/{database}-{Ymd-His}.sql.gz` with a `.json` manifest beside it (time,
 * sizes, seconds, sha256). The password goes through the environment, never the command line.
 *
 * Tiers: `6h`, `weekly`, `fortnightly`, `monthly` (scheduled) and `manual`, `pre-restore`, `pre-reset` (on demand).
 * Retention after every run: 6h older than the latest weekly are deleted; weekly older than the latest fortnightly;
 * fortnightly older than the latest monthly; monthly beyond the newest `backup.monthly_keep` (setting, 12); each
 * on-demand kind beyond the newest `backup.keep_on_demand` (10).
 *
 *   app(BackupService::class)->run('6h');                         // Result ok {id, file, size, seconds} | fail TOOL / FAILED
 *   app(BackupService::class)->list();                            // newest first: {id, tier, file, at, size}
 *   app(BackupService::class)->restore('weekly/xlrm-20261019-003000.sql.gz', $user);   // safety backup first
 *
 * Reference copy (DEC-218, U-5): `run('reference')` dumps only `backup.reference_tables` (masters, pricing, users,
 * roles, permissions); its manifest also lists every user (id, username, emp code, person code) so the target can
 * compare before loading it (`referenceCheck()`). Restoring it replaces only those tables.
 */
final class BackupService
{
    public const SCHEDULED = ['6h', 'weekly', 'fortnightly', 'monthly'];

    public const ON_DEMAND = ['manual', 'pre-restore', 'pre-reset', 'reference'];

    /** Each tier is pruned against the latest backup of the next one up. */
    private const PRUNED_BY = ['6h' => 'weekly', 'weekly' => 'fortnightly', 'fortnightly' => 'monthly'];

    /** Inject the audit log (restores are recorded). */
    public function __construct(private readonly AuditLogService $audit) {}

    /** The backup folder (config `backup.path`). */
    public function root(): string
    {
        return rtrim((string) config('backup.path'), '\\/');
    }

    /** @return array{dump: string, restore: string, database: string} the binaries and database in use */
    public function tools(): array
    {
        $dir = (string) config('backup.mysql_bin_dir');
        $bin = fn (string $name): string => $dir !== '' ? rtrim($dir, '\\/').DIRECTORY_SEPARATOR.$name : $name;

        return ['dump' => $bin('mysqldump'), 'restore' => $bin('mysql'), 'database' => (string) config('database.connections.mysql.database')];
    }

    /** Take a backup of the given tier, then apply the retention. */
    public function run(string $tier, ?User $actor = null): Result
    {
        if (! in_array($tier, [...self::SCHEDULED, ...self::ON_DEMAND], true)) {
            return Result::fail('TIER', "Unknown backup tier {$tier}.");
        }
        @set_time_limit(0);
        $tools = $this->tools();
        $stamp = now()->format('Ymd-His');
        $dir = $this->root().DIRECTORY_SEPARATOR.$tier;
        File::ensureDirectoryExists($dir, 0750);
        $sql = $dir.DIRECTORY_SEPARATOR.$tools['database'].'-'.$stamp.'.sql';
        $gz = $sql.'.gz';
        $started = microtime(true);

        $reference = $tier === 'reference';
        $tables = $reference ? $this->referenceTables() : [];
        $result = Process::timeout(3600)->env(['MYSQL_PWD' => (string) config('database.connections.mysql.password')])->run([
            $tools['dump'], ...$this->auth(), '--single-transaction', '--quick', '--no-tablespaces',
            ...($reference ? [] : ['--routines', '--triggers']),
            '--default-character-set=utf8mb4', '--result-file='.$sql, $tools['database'], ...$tables,
        ]);
        if ($result->failed() || ! is_file($sql)) {
            @unlink($sql);
            $error = trim($result->errorOutput()) ?: 'mysqldump did not run — is it installed (config backup.mysql_bin_dir / MYSQL_BIN_DIR)?';
            Log::error('Backup failed', ['tier' => $tier, 'error' => mb_substr($error, 0, 500)]);

            return Result::fail('FAILED', 'The backup failed: '.mb_substr($error, 0, 300));
        }

        $sqlSize = (int) filesize($sql);
        $this->gzip($sql, $gz);
        @unlink($sql);
        $seconds = round(microtime(true) - $started, 1);
        $manifest = ['tier' => $tier, 'at' => now()->toIso8601String(), 'database' => $tools['database'], 'sql_bytes' => $sqlSize,
            'gz_bytes' => (int) filesize($gz), 'seconds' => $seconds, 'sha256' => hash_file('sha256', $gz), 'by' => $actor?->getKey()];
        if ($reference) {
            $manifest += ['tables' => $tables, 'users' => $this->userKeys()];
        }
        File::put(preg_replace('/\.sql\.gz$/', '.json', $gz), (string) json_encode($manifest, JSON_PRETTY_PRINT));

        $deleted = $this->prune();
        Log::info('Backup taken', ['tier' => $tier, 'file' => basename($gz), 'bytes' => $manifest['gz_bytes'], 'pruned' => count($deleted)]);

        return Result::ok(['id' => $tier.'/'.basename($gz), 'file' => $gz, 'size' => $manifest['gz_bytes'], 'seconds' => $seconds, 'pruned' => $deleted],
            'Backup taken ('.$tier.', '.self::human($manifest['gz_bytes']).').');
    }

    /**
     * Every backup on disk, newest first.
     *
     * @return list<array{id: string, tier: string, file: string, at: Carbon, size: int, human: string}>
     */
    public function list(): array
    {
        $out = [];
        foreach ([...self::SCHEDULED, ...self::ON_DEMAND] as $tier) {
            foreach (glob($this->root().DIRECTORY_SEPARATOR.$tier.DIRECTORY_SEPARATOR.'*.sql.gz') ?: [] as $file) {
                if (! preg_match('/-(\d{8}-\d{6})\.sql\.gz$/', $file, $m)) {
                    continue;
                }
                $size = (int) filesize($file);
                $out[] = ['id' => $tier.'/'.basename($file), 'tier' => $tier, 'file' => $file,
                    'at' => Carbon::createFromFormat('Ymd-His', $m[1]), 'size' => $size, 'human' => self::human($size)];
            }
        }
        usort($out, fn ($a, $b) => $b['at'] <=> $a['at']);

        return $out;
    }

    /** The file of a listed backup id (`tier/name.sql.gz`), or null — only ids from list() resolve (no path tricks). */
    public function find(string $id): ?string
    {
        foreach ($this->list() as $backup) {
            if ($backup['id'] === $id) {
                return $backup['file'];
            }
        }

        return null;
    }

    /**
     * Apply the retention; returns the deleted backup ids.
     *
     * @return list<string>
     */
    public function prune(): array
    {
        $byTier = [];
        foreach ($this->list() as $backup) {
            $byTier[$backup['tier']][] = $backup;   // newest first
        }
        $doomed = [];
        foreach (self::PRUNED_BY as $tier => $parent) {
            $cut = $byTier[$parent][0]['at'] ?? null;
            if ($cut === null) {
                continue;   // nothing above yet: keep everything
            }
            foreach ($byTier[$tier] ?? [] as $backup) {
                if ($backup['at'] < $cut) {
                    $doomed[] = $backup;
                }
            }
        }
        $keepMonthly = max(1, (int) setting('backup.monthly_keep', 12));
        array_push($doomed, ...array_slice($byTier['monthly'] ?? [], $keepMonthly));
        foreach (self::ON_DEMAND as $kind) {
            array_push($doomed, ...array_slice($byTier[$kind] ?? [], max(1, (int) config('backup.keep_on_demand', 10))));
        }

        foreach ($doomed as $backup) {
            @unlink($backup['file']);
            @unlink((string) preg_replace('/\.sql\.gz$/', '.json', $backup['file']));
        }

        return array_map(fn ($b) => $b['id'], $doomed);
    }

    /**
     * Load a listed backup into the application database. A `pre-restore` backup of the current data is taken first;
     * caches are cleared afterwards. Everyone's sessions follow the restored data (the restorer may need to sign in again).
     */
    public function restore(string $id, User $actor): Result
    {
        $file = $this->find($id);
        if ($file === null) {
            return Result::fail('NOT_FOUND', 'No such backup.');
        }
        $safety = $this->run('pre-restore', $actor);
        if (! $safety->ok) {
            return Result::fail('SAFETY', 'Restore stopped — the safety backup failed: '.$safety->message);
        }
        @set_time_limit(0);
        $tools = $this->tools();
        $sql = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xl-restore-'.uniqid().'.sql';
        try {
            $this->gunzip($file, $sql);
            $result = Process::timeout(3600)->env(['MYSQL_PWD' => (string) config('database.connections.mysql.password')])->run([
                $tools['restore'], ...$this->auth(), '--default-character-set=utf8mb4', '--max-allowed-packet=64M',
                '--execute=source '.str_replace('\\', '/', $sql), $tools['database'],
            ]);
        } catch (Throwable $e) {
            return Result::fail('FAILED', 'The restore failed: '.$e->getMessage());
        } finally {
            @unlink($sql);
        }
        if ($result->failed()) {
            return Result::fail('FAILED', 'The restore failed: '.mb_substr(trim($result->errorOutput()), 0, 300));
        }
        Artisan::call('optimize:clear');
        $this->audit->record('backup_restored', $actor, $actor, ['backup' => $id, 'safety' => $safety->data['id'] ?? null], 'backup');

        return Result::ok(['id' => $id, 'safety' => $safety->data['id'] ?? null], 'Restored '.$id.'. A safety backup of the data before it is '.($safety->data['id'] ?? '—').'.');
    }

    /**
     * The tables of a reference copy: `backup.reference_tables`, a name ending in `*` expanded to the existing tables
     * with that prefix; tables that do not exist are left out.
     *
     * @return list<string>
     */
    public function referenceTables(): array
    {
        $existing = array_map(fn (string $t) => str_contains($t, '.') ? substr($t, strrpos($t, '.') + 1) : $t,
            Schema::getTableListing(schema: (string) config('database.connections.mysql.database')));
        $out = [];
        foreach ((array) config('backup.reference_tables', []) as $name) {
            $name = (string) $name;
            $matches = str_ends_with($name, '*')
                ? array_filter($existing, fn (string $t) => str_starts_with($t, substr($name, 0, -1)))
                : array_intersect($existing, [$name]);
            array_push($out, ...array_values($matches));
        }

        return array_values(array_unique($out));
    }

    /**
     * Compare a reference copy's users with this database's before loading it: every enquiry / booking here records
     * its actors by user id, so a user id that names someone else in the copy would move those records to that person.
     *
     * @return array{same: int, different: list<array{id: int, here: string, copy: string}>, only_here: list<array{id: int, username: string}>, only_copy: int}|null null when the id is not a reference copy
     */
    public function referenceCheck(string $id): ?array
    {
        $file = $this->find($id);
        $manifest = $file ? json_decode((string) @file_get_contents((string) preg_replace('/\.sql\.gz$/', '.json', $file)), true) : null;
        if (! is_array($manifest) || ! isset($manifest['users'])) {
            return null;
        }
        $copy = collect($manifest['users'])->keyBy('id');
        $here = collect($this->userKeys())->keyBy('id');
        $out = ['same' => 0, 'different' => [], 'only_here' => [], 'only_copy' => $copy->keys()->diff($here->keys())->count()];
        foreach ($here as $userId => $user) {
            $other = $copy->get($userId);
            if ($other === null) {
                $out['only_here'][] = ['id' => (int) $userId, 'username' => (string) $user['username']];
            } elseif (strcasecmp((string) $other['username'], (string) $user['username']) === 0) {
                $out['same']++;
            } else {
                $out['different'][] = ['id' => (int) $userId, 'here' => (string) $user['username'], 'copy' => (string) $other['username']];
            }
        }

        return $out;
    }

    /** @return list<array{id: int, username: string, emp_code: string|null, person_code: string|null}> every user (deleted ones too) */
    private function userKeys(): array
    {
        return User::query()->withoutGlobalScopes()->orderBy('id')->get(['id', 'username', 'emp_code', 'person_code'])
            ->map(fn (User $u) => ['id' => (int) $u->id, 'username' => (string) $u->username, 'emp_code' => $u->emp_code, 'person_code' => $u->person_code])
            ->all();
    }

    /** @return list<string> connection options for mysqldump / mysql (password via MYSQL_PWD) */
    private function auth(): array
    {
        $c = config('database.connections.mysql');

        return ['--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username']];
    }

    /** Compress in 1 MB chunks (a dump can be larger than memory). */
    private function gzip(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = gzopen($to, 'wb6');
        while ($in && $out && ! feof($in)) {
            gzwrite($out, (string) fread($in, 1048576));
        }
        $in && fclose($in);
        $out && gzclose($out);
    }

    /** Decompress in 1 MB chunks. */
    private function gunzip(string $from, string $to): void
    {
        $in = gzopen($from, 'rb');
        $out = fopen($to, 'wb');
        while ($in && $out && ! gzeof($in)) {
            fwrite($out, (string) gzread($in, 1048576));
        }
        $in && gzclose($in);
        $out && fclose($out);
    }

    /** "12.3 MB". */
    public static function human(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < 3) {
            $value /= 1024;
            $i++;
        }

        return round($value, 1).' '.$units[$i];
    }
}
