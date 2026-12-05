<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\System\BackupService;
use Illuminate\Console\Command;

/** DEC-191: apply the backup retention (it also runs after every backup). */
class BackupPruneCommand extends Command
{
    protected $signature = 'backup:prune';

    protected $description = 'Delete backups outside the retention (6h → weekly → fortnightly → monthly)';

    /** Prune and list what was deleted. */
    public function handle(BackupService $backups): int
    {
        $deleted = $backups->prune();
        $this->info(count($deleted).' backup(s) deleted.');
        foreach ($deleted as $id) {
            $this->line('  '.$id);
        }

        return self::SUCCESS;
    }
}
