<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\Core\FailedJob;
use App\Models\Core\QueuedJob;
use App\Models\User;
use App\Services\Platform\Notify\Audience;
use App\Services\Platform\Settings\SettingsService;
use App\Support\Facades\Notify;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * System health without a monitoring package (DEC-114, to-do 3.6 O5). Read-only checks of the queue, disk, database
 * and log; `alert()` sends each problem to the holders of `monitor.alert_permission` at most once a day.
 *   $snap = app(MonitorService::class)->snapshot();
 *   app(MonitorService::class)->problems($snap);   // list<array{code: string, message: string}>
 *   app(MonitorService::class)->alert();           // number of alerts sent (0 while monitor.alerts_enabled is off)
 */
class MonitorService
{
    /** How much of the end of the log file is read for the error count. */
    private const LOG_TAIL_BYTES = 5 * 1024 * 1024;

    /** Inject the settings reader (thresholds, switch, audience). */
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Current figures. Any figure that cannot be read is null.
     *
     * @return array{failed_last_hour: int|null, failed_last_day: int|null, failed_total: int|null, queue_pending: int|null,
     *     queue_oldest_minutes: int|null, disk_free_percent: float|null, disk_free_gb: float|null, db_size_mb: float|null,
     *     log_errors_last_hour: int|null}
     */
    public function snapshot(): array
    {
        $failed = $this->safely(fn () => [
            FailedJob::query()->where('failed_at', '>=', now()->subHour())->count(),
            FailedJob::query()->where('failed_at', '>=', now()->subDay())->count(),
            FailedJob::query()->count(),
        ]) ?? [null, null, null];
        $queue = $this->safely(fn () => [
            QueuedJob::query()->count(),
            QueuedJob::query()->min('available_at'),
        ]) ?? [null, null];
        $oldest = $queue[1] !== null ? max(0, (int) floor((now()->getTimestamp() - (int) $queue[1]) / 60)) : null;
        $total = @disk_total_space(storage_path());
        $free = @disk_free_space(storage_path());

        return [
            'failed_last_hour' => $failed[0],
            'failed_last_day' => $failed[1],
            'failed_total' => $failed[2],
            'queue_pending' => $queue[0],
            'queue_oldest_minutes' => $queue[0] ? $oldest : null,
            'disk_free_percent' => $total && $free !== false ? round($free / $total * 100, 1) : null,
            'disk_free_gb' => $free !== false ? round($free / 1024 ** 3, 1) : null,
            'db_size_mb' => $this->safely(fn () => round(array_sum(array_column(Schema::getTables(), 'size')) / 1024 ** 2, 1)),
            'log_errors_last_hour' => $this->logErrorsLastHour(),
        ];
    }

    /**
     * Snapshot figures beyond their thresholds, each with a code and a message for the alert.
     *
     * @param  array<string, int|float|null>  $snap  from snapshot()
     * @return list<array{code: string, message: string}>
     */
    public function problems(array $snap): array
    {
        $out = [];
        if (($snap['failed_last_hour'] ?? 0) > 0) {
            $out[] = ['code' => 'failed_jobs', 'message' => __('utils.monitor.failed_jobs', ['count' => $snap['failed_last_hour'], 'total' => $snap['failed_total']])];
        }
        if (($snap['queue_oldest_minutes'] ?? 0) > (int) $this->settings->get('monitor.queue_max_wait_minutes', 30)) {
            $out[] = ['code' => 'queue_backlog', 'message' => __('utils.monitor.queue_backlog', ['count' => $snap['queue_pending'], 'minutes' => $snap['queue_oldest_minutes']])];
        }
        if ($snap['disk_free_percent'] !== null && $snap['disk_free_percent'] < (float) $this->settings->get('monitor.disk_free_min_pct', 10)) {
            $out[] = ['code' => 'disk_low', 'message' => __('utils.monitor.disk_low', ['percent' => $snap['disk_free_percent'], 'gb' => $snap['disk_free_gb']])];
        }
        if (($snap['log_errors_last_hour'] ?? 0) > (int) $this->settings->get('monitor.errors_per_hour_max', 20)) {
            $out[] = ['code' => 'log_errors', 'message' => __('utils.monitor.log_errors', ['count' => $snap['log_errors_last_hour']])];
        }

        return $out;
    }

    /**
     * Send each current problem to the active holders of `monitor.alert_permission`, at most once a day per problem
     * (Notify idempotency key). Returns the number of alerts sent; 0 while `monitor.alerts_enabled` is off.
     */
    public function alert(): int
    {
        if (! $this->settings->get('monitor.alerts_enabled', false)) {
            return 0;
        }
        $problems = $this->problems($this->snapshot());
        if ($problems === []) {
            return 0;
        }
        $recipients = $this->recipients();
        if ($recipients === []) {
            Log::warning('[Monitor] health problems found but nobody holds the alert permission', ['codes' => array_column($problems, 'code')]);

            return 0;
        }
        $sent = 0;
        foreach ($problems as $problem) {
            $result = Notify::audience(Audience::users($recipients))->kind('A')
                ->title(__('utils.monitor.title', ['problem' => str_replace('_', ' ', $problem['code'])]))
                ->body($problem['message'])
                ->idempotency('monitor:'.$problem['code'].':'.now()->toDateString())
                ->send();
            $sent += $result->ok ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Active users holding the alert permission (directly or through their designation).
     *
     * @return list<int>
     */
    private function recipients(): array
    {
        $permission = (string) $this->settings->get('monitor.alert_permission', 'utl.supp.ad');

        return $this->safely(fn () => User::permission($permission)->where('is_active', 1)->pluck('id')->map(fn ($id) => (int) $id)->values()->all()) ?? [];
    }

    /** ERROR / CRITICAL / ALERT / EMERGENCY lines in the app log during the last hour, or null without a readable log. */
    private function logErrorsLastHour(): ?int
    {
        $daily = storage_path('logs/laravel-'.now()->toDateString().'.log');
        $file = is_file($daily) ? $daily : storage_path('logs/laravel.log');
        if (! is_readable($file)) {
            return null;
        }
        $size = (int) filesize($file);
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }
        fseek($handle, max(0, $size - self::LOG_TAIL_BYTES));
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        $since = now()->subHour()->format('Y-m-d H:i:s');
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY):/m', $tail, $m);

        return count(array_filter($m[1], fn (string $at) => str_replace('T', ' ', $at) >= $since));
    }

    /**
     * Run a read and return null instead of throwing (a missing table must not break the health check).
     *
     * @template T
     *
     * @param  callable(): T  $read
     * @return T|null
     */
    private function safely(callable $read): mixed
    {
        try {
            return $read();
        } catch (Throwable $e) {
            Log::notice('[Monitor] check skipped: '.$e->getMessage());

            return null;
        }
    }
}
