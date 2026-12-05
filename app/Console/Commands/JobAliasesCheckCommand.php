<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Core\FailedJob;
use App\Models\Core\QueuedJob;
use Illuminate\Console\Command;

/**
 * To-do 1.15 (DEC-113): before the 8 old job class names (`App\Jobs\Platform\{AutoCloseResolvedTickets, …,
 * SendPushNotification}` without the `Job` suffix) are deleted, every server must hold no queued or failed job that
 * still carries one of them — such a payload could not be unserialised any more. Read only; run it on each server.
 *
 *   php artisan jobs:check-aliases   // exit 0 = safe to delete the aliases here; 1 = payloads listed
 */
class JobAliasesCheckCommand extends Command
{
    /** The old (alias) class names DEC-113 kept for queued payloads. */
    public const ALIASES = [
        'AutoCloseResolvedTickets', 'FlagMissingCallRecordings', 'FlagTicketSlaBreaches', 'PurgeDeletedDocuments',
        'PurgeHelpUsage', 'PurgeSupportBundles', 'SendOutboxMessage', 'SendPushNotification',
    ];

    protected $signature = 'jobs:check-aliases';

    protected $description = 'Read only: list queued / failed jobs that still use an old DEC-113 job class name (to-do 1.15)';

    /** Count the queued and failed payloads per old class name; exit 1 when any is left. */
    public function handle(): int
    {
        $rows = [];
        $found = 0;
        foreach (self::ALIASES as $alias) {
            // the JSON payload names the class as App\\Jobs\\Platform\\{Alias} followed by a quote (not "…Job"); in LIKE the
            // backslash is the escape character, so each of the payload's backslashes is doubled once more
            $inPayload = json_encode('App\\Jobs\\Platform\\'.$alias);   // "App\\Jobs\\Platform\\Alias" with its quotes
            $needle = '%'.addcslashes(substr((string) $inPayload, 1), '\\%_').'%';
            $queued = QueuedJob::query()->where('payload', 'like', $needle)->count();
            $failed = FailedJob::query()->where('payload', 'like', $needle)->count();
            $found += $queued + $failed;
            $rows[] = [$alias, $queued, $failed];
        }
        $this->table(['Old class name', 'Queued', 'Failed'], $rows);
        if ($found > 0) {
            $this->error("{$found} job payload(s) still use an old name: let them run (or retry / forget the failed ones) before deleting the aliases.");

            return self::FAILURE;
        }
        $this->info('No payload uses an old name on this server: the DEC-113 aliases can be deleted here (to-do 1.15).');

        return self::SUCCESS;
    }
}
