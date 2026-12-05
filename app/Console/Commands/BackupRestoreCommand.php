<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\System\BackupService;
use Illuminate\Console\Command;

/**
 * DEC-191: restore a backup from the command line (for a large database or when the site is down). Takes a safety
 * backup first. `php artisan backup:restore` lists the backups; `php artisan backup:restore weekly/xlrm-….sql.gz`.
 */
class BackupRestoreCommand extends Command
{
    protected $signature = 'backup:restore {id? : tier/file as listed} {--force : skip the confirmation}';

    protected $description = 'Restore a database backup (a safety backup is taken first)';

    /** List the backups, or restore the one named. */
    public function handle(BackupService $backups): int
    {
        $id = (string) $this->argument('id');
        if ($id === '') {
            $this->table(['Backup', 'Taken', 'Size'], array_map(fn ($b) => [$b['id'], $b['at']->format('d-m-Y H:i'), $b['human']], $backups->list()));

            return self::SUCCESS;
        }
        $what = str_starts_with($id, 'reference/') ? 'the masters, pricing, users, roles and permissions' : 'the whole database';   // DEC-218
        if (! $this->option('force') && ! $this->confirm("Replace {$what} with {$id}?", false)) {
            return self::SUCCESS;
        }
        $actor = User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->orderBy('id')->first();
        if ($actor === null) {
            $this->error('No superadmin account to record the restore against.');

            return self::FAILURE;
        }
        $result = $backups->restore($id, $actor);
        $result->ok ? $this->info($result->message) : $this->error($result->message);

        return $result->ok ? self::SUCCESS : self::FAILURE;
    }
}
