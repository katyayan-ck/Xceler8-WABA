<?php

namespace App\Console\Commands;

use App\Services\Platform\PreflightService;
use Illuminate\Console\Command;

/**
 * `php artisan app:preflight [--strict]` (DEC-112): read-only environment checks before / after a deploy — debug off,
 * key, HTTPS, drivers, writable folders, pending migrations, scheduler and queue heartbeats. The deploy hook runs it as a
 * report; `--strict` exits 1 on any FAIL (for a manual go / no-go).
 */
class PreflightCommand extends Command
{
    protected $signature = 'app:preflight {--strict : Exit with code 1 when any check fails}';

    protected $description = 'Check the environment is ready to serve (debug, key, HTTPS, drivers, storage, migrations, cron, worker)';

    /** Run the checks and print them as a table; returns 1 on a FAIL with --strict, else 0. */
    public function handle(PreflightService $preflight): int
    {
        $rows = $preflight->checks();
        $this->table(['Check', 'Status', 'Detail'], array_map(fn (array $r) => [$r['check'], $r['status'], $r['detail']], $rows));
        $failed = $preflight->failed($rows);
        $failed ? $this->error('Preflight: at least one check FAILED.') : $this->info('Preflight: no failures.');

        return $failed && $this->option('strict') ? self::FAILURE : self::SUCCESS;
    }
}
