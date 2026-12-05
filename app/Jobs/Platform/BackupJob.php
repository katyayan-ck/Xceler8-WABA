<?php

namespace App\Jobs\Platform;

use App\Models\User;
use App\Services\System\BackupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DEC-191: a backup or a restore started from System → House-keeping, run by the queue worker (a large database takes
 * longer than a web request may run). `$restoreId` null = take a `manual` backup; otherwise restore that backup (a
 * `pre-restore` safety backup is taken first). The outcome is in the log and, for a restore, the audit log.
 */
class BackupJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Under the queue's retry_after (1900 s, BUG-230) so a long restore is never started twice; a full restore takes ~10 min. */
    public int $timeout = 1800;

    public int $tries = 1;

    /** A backup (no id) or the restore of a listed backup id, on behalf of a superadmin. */
    public function __construct(public readonly int $actorId, public readonly ?string $restoreId = null) {}

    /** Take the backup or run the restore. */
    public function handle(BackupService $backups): void
    {
        $actor = User::query()->findOrFail($this->actorId);
        $result = $this->restoreId === null ? $backups->run('manual', $actor) : $backups->restore($this->restoreId, $actor);
        $result->ok
            ? Log::info('[Backup] '.$result->message, ['actor' => $this->actorId])
            : Log::error('[Backup] '.$result->message, ['actor' => $this->actorId, 'restore' => $this->restoreId]);
    }

    /** Called by the queue when the job finally fails, so the failure is recorded. */
    public function failed(Throwable $e): void
    {
        Log::error('[Backup] job failed: '.$e->getMessage(), ['actor' => $this->actorId, 'restore' => $this->restoreId]);
    }
}
