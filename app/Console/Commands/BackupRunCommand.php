<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Platform\Notify\BusinessNotifier;
use App\Services\System\BackupService;
use Illuminate\Console\Command;

/**
 * DEC-191: take a database backup of a tier (6h, weekly, fortnightly, monthly, manual) and apply the retention.
 * Scheduled in routes/console.php; run by hand: `php artisan backup:run manual`.
 */
class BackupRunCommand extends Command
{
    protected $signature = 'backup:run {tier=manual : 6h, weekly, fortnightly, monthly or manual}';

    protected $description = 'Take a compressed database backup of a tier and prune old backups';

    /** Run the backup and report the result. */
    public function handle(BackupService $backups): int
    {
        $result = $backups->run((string) $this->argument('tier'));
        $result->ok ? $this->info($result->message) : $this->error($result->message);
        if (! $result->ok) {
            app(BusinessNotifier::class)->system('backup_failed', (string) $this->argument('tier').': '.$result->message, true);   // DEC-214 Y1
        }

        return $result->ok ? self::SUCCESS : self::FAILURE;
    }
}
