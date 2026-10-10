<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A job that failed for good (`config('queue.failed.table')`, `xlr8_system_failed_jobs`). Read-only here:
 * `queue:retry` / `queue:forget` own the rows. Used by `MonitorService` for the failed-job alert and `app:preflight` (DEC-114).
 *
 * @property int $id
 * @property string $uuid
 * @property string $connection
 * @property string $queue
 * @property string $exception
 * @property Carbon $failed_at
 */
class FailedJob extends Model
{
    /** The table comes from `config/queue.php` (the failed-job table), so a renamed table needs no code change. */
    public function getTable(): string
    {
        return (string) config('queue.failed.table', 'xlr8_system_failed_jobs');
    }

    public $timestamps = false;

    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['failed_at' => 'datetime'];
    }
}
