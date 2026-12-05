<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\System\BackupService;
use Illuminate\Console\Command;

/**
 * DEC-218 / U-5: a reference copy — only the masters, pricing, users, roles and permissions (`backup.reference_tables`)
 * — to load into another server with `backup:restore reference/{file}`. On the target, `--check=reference/{file}`
 * first compares the copy's users with its own (enquiries and bookings record their actors by user id).
 * Runbook FRS 37 §2.1.
 */
class BackupReferenceCommand extends Command
{
    protected $signature = 'backup:reference {--check= : a reference copy id (reference/…sql.gz) to compare with this database}';

    protected $description = 'Dump only the masters, pricing, users, roles and permissions (or check such a copy)';

    /** Take the copy, or with --check compare one with this database's users. */
    public function handle(BackupService $backups): int
    {
        $check = (string) $this->option('check');
        if ($check === '') {
            $result = $backups->run('reference');
            $result->ok ? $this->info($result->message.' Tables: '.count($backups->referenceTables()).'.') : $this->error($result->message);

            return $result->ok ? self::SUCCESS : self::FAILURE;
        }

        $report = $backups->referenceCheck($check);
        if ($report === null) {
            $this->error("{$check} is not a listed reference copy (put the .sql.gz and its .json in the backups' reference folder).");

            return self::FAILURE;
        }
        $this->info("Users with the same id and username: {$report['same']}; only in the copy: {$report['only_copy']}.");
        if ($report['different'] !== []) {
            $this->warn(count($report['different']).' user ids name a different user in the copy — records made by them here would show the other user:');
            $this->table(['Id', 'Here', 'In the copy'], array_map(fn (array $r) => [$r['id'], $r['here'], $r['copy']], array_slice($report['different'], 0, 50)));
        }
        if ($report['only_here'] !== []) {
            $this->warn(count($report['only_here']).' users exist only here — they are removed by the copy:');
            $this->table(['Id', 'Username'], array_map(fn (array $r) => [$r['id'], $r['username']], array_slice($report['only_here'], 0, 50)));
        }

        return $report['different'] === [] && $report['only_here'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
