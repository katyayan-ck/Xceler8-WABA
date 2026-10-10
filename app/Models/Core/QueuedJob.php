<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Model;

/**
 * A job waiting in the database queue (`config('queue.connections.database.table')`, `xlr8_system_jobs`).
 * Read-only here: the queue worker owns the rows. Used by `MonitorService` for the backlog check (DEC-114); a plain `Model` because the table has no audit columns.
 *
 * @property int $id
 * @property string $queue
 * @property int $attempts
 * @property int|null $reserved_at
 * @property int $available_at
 * @property int $created_at
 */
class QueuedJob extends Model
{
    /** The table comes from `config/queue.php` (the database queue's table), so a renamed table needs no code change. */
    public function getTable(): string
    {
        return (string) config('queue.connections.database.table', 'xlr8_system_jobs');
    }

    public $timestamps = false;

    protected $guarded = ['*'];
}
