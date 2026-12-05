<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Models\User;
use App\Services\IAM\AuditLogService;
use App\Support\Result;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * System → House-keeping (DEC-192, owner 19-10): a fixed whitelist of Artisan commands a superadmin can run from the
 * admin panel — no shell, no Composer, no free text, nothing long-running (`queue:restart` instead of `queue:work`).
 * Every run is written to the audit log (event `housekeeping`) with the command, exit code and duration.
 *
 *   app(HouseKeepingService::class)->groups();                 // [group => [key => {label, command, hint, confirm}]]
 *   app(HouseKeepingService::class)->run('view-clear', $user);  // Result ok {key, command, exit, seconds, output} | fail UNKNOWN / FAILED
 */
final class HouseKeepingService
{
    /**
     * key => [group, label, artisan command, arguments, hint, confirm?]. The only commands this screen can run.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: array<string, mixed>, 4: string, 5?: bool}>
     */
    public const COMMANDS = [
        'optimize-clear' => ['Caches', 'Clear all caches', 'optimize:clear', [], 'Config, routes, views, events and the application cache in one go.'],
        'cache-clear' => ['Caches', 'Application cache', 'cache:clear', [], 'Cached lookups (keyword values, org lists, price lists …).'],
        'config-clear' => ['Caches', 'Config cache', 'config:clear', [], 'Read the .env and config files again.'],
        'route-clear' => ['Caches', 'Route cache', 'route:clear', [], 'Read the route files again.'],
        'view-clear' => ['Caches', 'Compiled views', 'view:clear', [], 'Recompile the Blade screens.'],
        'event-clear' => ['Caches', 'Event cache', 'event:clear', [], 'Discover the event listeners again.'],
        'permission-cache-reset' => ['Caches', 'Roles & permissions cache', 'permission:cache-reset', [], 'After roles or permissions were changed outside the screens.'],
        'queue-restart' => ['Queue', 'Restart queue workers', 'queue:restart', [], 'Running workers finish their job and restart with the new code.'],
        'queue-failed' => ['Queue', 'List failed jobs', 'queue:failed', [], 'Shows the jobs that failed.'],
        'queue-retry' => ['Queue', 'Retry all failed jobs', 'queue:retry', ['id' => ['all']], 'Puts every failed job back on the queue.', true],
        'queue-flush' => ['Queue', 'Delete all failed jobs', 'queue:flush', [], 'Removes every failed job for good.', true],
        'basset-clear' => ['Assets', 'Clear asset cache', 'basset:clear', [], 'Removes the cached CDN files (CSS / JS).'],
        'basset-cache' => ['Assets', 'Cache assets', 'basset:cache', [], 'Downloads the CDN files the screens use into the cache.'],
        'basset-fresh' => ['Assets', 'Rebuild asset cache', 'basset:fresh', [], 'Clear + cache again (may take a minute).'],
        'storage-link' => ['Storage', 'Re-create the storage link', 'storage:link', [], 'Removes and re-creates public/storage so uploaded files show again.', true],
        'about' => ['Information', 'About the application', 'about', [], 'Versions, environment, cache and driver settings.'],
        'schedule-list' => ['Information', 'Scheduled tasks', 'schedule:list', [], 'Every scheduled job and when it runs next.'],
        'migrate-status' => ['Information', 'Migration status', 'migrate:status', [], 'Which database migrations have run.'],
    ];

    /** Inject the audit log every run is written to. */
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * The commands by group, for the screen.
     *
     * @return array<string, array<string, array{label: string, command: string, hint: string, confirm: bool}>>
     */
    public function groups(): array
    {
        $out = [];
        foreach (self::COMMANDS as $key => $c) {
            $out[$c[0]][$key] = ['label' => $c[1], 'command' => $c[2], 'hint' => $c[4], 'confirm' => (bool) ($c[5] ?? false)];
        }

        return $out;
    }

    /** Run one whitelisted command as $actor; an unknown key never reaches Artisan. */
    public function run(string $key, User $actor): Result
    {
        $c = self::COMMANDS[$key] ?? null;
        if ($c === null) {
            return Result::fail('UNKNOWN', 'This command is not on the house-keeping list.');
        }
        @set_time_limit(300);
        $started = microtime(true);
        try {
            $exit = $key === 'storage-link' ? $this->relinkStorage() : Artisan::call($c[2], $c[3]);
            $output = trim(Artisan::output());
        } catch (Throwable $e) {
            $exit = 1;
            $output = $e->getMessage();
            Log::warning('House-keeping command failed', ['key' => $key, 'user_id' => $actor->getKey(), 'error' => $e->getMessage()]);
        }
        $seconds = round(microtime(true) - $started, 2);
        $this->audit->record('housekeeping', $actor, $actor, ['command' => $c[2], 'exit' => $exit, 'seconds' => $seconds], 'housekeeping');

        $data = ['key' => $key, 'command' => $c[2], 'exit' => $exit, 'seconds' => $seconds, 'output' => $output !== '' ? $output : 'Done.'];

        return $exit === 0 ? Result::ok($data, $c[1].' — done.') : Result::fail('FAILED', $c[1].' — failed (exit '.$exit.').', $data);
    }

    /**
     * Remove `public/storage` when it is a link (never a real folder) and run `storage:link` again.
     */
    private function relinkStorage(): int
    {
        $link = public_path('storage');
        if (is_link($link)) {
            // Windows junctions / directory links are removed with rmdir, others with unlink
            if (! @unlink($link)) {
                @rmdir($link);
            }
        } elseif (file_exists($link)) {
            throw new \RuntimeException('public/storage is a real folder, not a link — move it away by hand first.');
        }

        return Artisan::call('storage:link');
    }
}
