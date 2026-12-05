<?php

declare(strict_types=1);

namespace App\Services\Platform;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Read-only checks of the running environment before / after a deploy (DEC-112, to-do 3.5 S11 / 3.2 O2). Each check is
 * PASS, WARN or FAIL with a one-line detail; nothing is changed.
 *   app(PreflightService::class)->checks();   // list<array{check: string, status: 'PASS'|'WARN'|'FAIL', detail: string}>
 *   php artisan app:preflight [--strict]      // table; --strict exits 1 on any FAIL
 */
class PreflightService
{
    /** Heartbeat stamped every minute by the scheduler (routes/console.php). */
    public const SCHEDULER_HEARTBEAT = 'scheduler';

    /** Heartbeat stamped by QueueHeartbeatJob when a worker runs it. */
    public const QUEUE_HEARTBEAT = 'queue';

    /** Inject the migrator (pending migrations) and the health monitor (disk, failed jobs — DEC-114). */
    public function __construct(private readonly Migrator $migrator, private readonly MonitorService $monitor) {}

    /**
     * Every check, in order.
     *
     * @return list<array{check: string, status: string, detail: string}>
     */
    public function checks(): array
    {
        $env = (string) config('app.env');
        $local = in_array($env, ['local', 'testing'], true);
        $https = str_starts_with((string) config('app.url'), 'https://');
        $rows = [];
        $add = function (string $check, string $status, string $detail) use (&$rows): void {
            $rows[] = ['check' => $check, 'status' => $status, 'detail' => $detail];
        };

        $add('Environment', $local ? 'WARN' : 'PASS', "APP_ENV={$env}".($local ? ' (a server should not run as local / testing)' : ''));
        $add('Debug mode', config('app.debug') ? ($local ? 'WARN' : 'FAIL') : 'PASS', config('app.debug') ? 'APP_DEBUG is on — stack traces would reach users' : 'APP_DEBUG off');
        $add('Application key', (string) config('app.key') !== '' ? 'PASS' : 'FAIL', (string) config('app.key') !== '' ? 'APP_KEY set' : 'APP_KEY missing — sessions and encryption fail');
        $add('HTTPS URL', $https ? 'PASS' : ($local ? 'WARN' : 'FAIL'), 'APP_URL='.config('app.url'));
        $secure = (bool) config('session.secure');
        $add('Secure session cookie', $secure || ! $https ? 'PASS' : 'WARN', $secure ? 'SESSION_SECURE_COOKIE on' : 'SESSION_SECURE_COOKIE off'.($https ? ' — set it on HTTPS' : ''));
        // a `stack` channel has no level of its own — the channels it writes to carry it (crm 07-11: LOG_LEVEL=warning
        // was reported as debug); the most talkative of them counts
        $default = (string) config('logging.default');
        $channels = config("logging.channels.{$default}.driver") === 'stack' ? (array) config("logging.channels.{$default}.channels", []) : [$default];
        $order = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];
        $levels = array_map(fn ($c) => strtolower((string) config('logging.channels.'.trim((string) $c).'.level', 'debug')), $channels ?: [$default]);
        usort($levels, fn ($a, $b) => (array_search($a, $order, true) ?: 0) <=> (array_search($b, $order, true) ?: 0));
        $level = $levels[0];
        $add('Log level', $level === 'debug' && ! $local ? 'WARN' : 'PASS', "LOG_LEVEL={$level}");
        $queue = (string) config('queue.default');
        $add('Queue connection', $queue === 'sync' ? 'FAIL' : 'PASS', "QUEUE_CONNECTION={$queue}".($queue === 'sync' ? ' — imports and pricing would run inside the web request' : ''));
        $cache = (string) config('cache.default');
        // DEC-217 (B-13): `file` is the chosen store on shared hosting (database cache was the slow path, to-do 1.52)
        $add('Cache store', in_array($cache, ['array', 'null'], true) ? 'FAIL' : 'PASS', "CACHE_STORE={$cache}");
        $session = (string) config('session.driver');
        $add('Session driver', $session === 'array' ? 'FAIL' : 'PASS', "SESSION_DRIVER={$session}");
        $mailer = (string) config('mail.default');
        $add('Mailer', $mailer === 'log' && ! $local ? 'WARN' : 'PASS', "MAIL_MAILER={$mailer}".($mailer === 'log' ? ' (mail is only logged)' : ''));
        $devTools = config('platform.dev_ui_kit') || config('platform.dev_docs');
        $add('Developer pages', $devTools && ! $local ? 'WARN' : 'PASS', $devTools ? 'XL_DEV_UI_KIT / XL_DEV_DOCS on' : 'UI kit and developer docs off');
        $add('Config cached', app()->configurationIsCached() || $local ? 'PASS' : 'WARN', app()->configurationIsCached() ? 'config cached' : 'config not cached (php artisan optimize)');
        if (app()->configurationIsCached() && ($newer = $this->configNewerThanCache()) !== null) {
            // BUG-244: a cache older than a config file silently runs the old settings (e.g. a missing middleware)
            $add('Config cache fresh', 'FAIL', "config/{$newer} changed after the cache was built — run php artisan config:cache");
        }

        foreach (['storage/app' => storage_path('app'), 'storage/logs' => storage_path('logs'), 'storage/framework' => storage_path('framework'), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $path) {
            $add("Writable {$label}", is_writable($path) ? 'PASS' : 'FAIL', is_writable($path) ? 'writable' : 'not writable by the web user');
        }

        $pending = $this->pendingMigrations();
        $add('Migrations', $pending === null ? 'WARN' : ($pending === [] ? 'PASS' : 'FAIL'), $pending === null ? 'could not read the migrations table' : ($pending === [] ? 'all migrations ran' : count($pending).' pending: '.implode(', ', array_slice($pending, 0, 3))));

        $snap = $this->monitor->snapshot();
        $disk = $snap['disk_free_percent'];
        $add('Disk space', $disk === null ? 'WARN' : ($disk < 5 ? 'FAIL' : ($disk < 10 ? 'WARN' : 'PASS')), $disk === null ? 'free space could not be read' : "{$disk}% free ({$snap['disk_free_gb']} GB)");
        $failed = $snap['failed_last_day'];
        $add('Failed jobs (24 h)', $failed === null ? 'WARN' : ($failed > 0 ? 'WARN' : 'PASS'), $failed === null ? 'failed_jobs could not be read' : "{$failed} in the last 24 h, {$snap['failed_total']} in total".($failed > 0 ? ' — php artisan queue:failed' : ''));

        $add('Scheduler (cron)', ...$this->heartbeat(self::SCHEDULER_HEARTBEAT, 5, 'php artisan schedule:run every minute'));
        $add('Queue worker', ...$this->heartbeat(self::QUEUE_HEARTBEAT, 15, 'php artisan queue:work'));

        return $rows;
    }

    /**
     * Stamp a heartbeat now. Stored as a file under storage/app/preflight, not in the cache, because the deploy hook's
     * `optimize:clear` empties the cache and every deploy would otherwise report a dead scheduler / worker.
     */
    public static function beat(string $name): void
    {
        File::ensureDirectoryExists(self::stampDirectory());
        File::put(self::stampDirectory().DIRECTORY_SEPARATOR.$name.'.stamp', now()->toIso8601String());
    }

    /** Folder holding the heartbeat stamp files. */
    public static function stampDirectory(): string
    {
        return storage_path('app'.DIRECTORY_SEPARATOR.'preflight');
    }

    /**
     * True when any check failed.
     *
     * @param  list<array{check: string, status: string, detail: string}>  $rows
     */
    public function failed(array $rows): bool
    {
        return in_array('FAIL', array_column($rows, 'status'), true);
    }

    /**
     * The first config file (relative to config/) changed after the config cache was built, or null when the cache is
     * fresh. `$cachePath` defaults to the app's cached-config file (tests pass their own).
     */
    public function configNewerThanCache(?string $cachePath = null): ?string
    {
        $cache = $cachePath ?? app()->getCachedConfigPath();
        $built = is_file($cache) ? (int) filemtime($cache) : 0;
        $dir = config_path();
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (str_ends_with($file->getFilename(), '.php') && $file->getMTime() > $built) {
                return str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            }
        }

        return null;
    }

    /**
     * Names of migration files not yet run, or null when the migrations table cannot be read.
     *
     * @return list<string>|null
     */
    private function pendingMigrations(): ?array
    {
        try {
            if (! $this->migrator->repositoryExists()) {
                return null;
            }
            $ran = $this->migrator->getRepository()->getRan();
            $files = array_keys($this->migrator->getMigrationFiles([database_path('migrations')]));

            return array_values(array_diff($files, $ran));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Status of a heartbeat stamp file: PASS when younger than $minutes.
     *
     * @return array{0: string, 1: string}
     */
    private function heartbeat(string $key, int $minutes, string $needs): array
    {
        $file = self::stampDirectory().DIRECTORY_SEPARATOR.$key.'.stamp';
        $stamp = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($stamp === '') {
            return ['FAIL', "no heartbeat yet — is `{$needs}` running?"];
        }
        $age = (int) Carbon::parse((string) $stamp)->diffInMinutes(now());

        return $age <= $minutes ? ['PASS', "last beat {$age} min ago"] : ['FAIL', "last beat {$age} min ago — check `{$needs}`"];
    }
}
