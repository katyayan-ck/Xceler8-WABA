<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\System\SystemResetService;
use Illuminate\Console\Command;

/**
 * `system:reset` (DEC-190): reset the whole system to a fresh state and seed it from the owner's source data (DEC-193).
 * Shows the preview (kept / partial / purged tables), asks for the typed phrase "RESET <database>", takes a mandatory
 * `pre-reset` backup, purges (the IAM catalogue, importer configuration and superadmins are kept) and seeds.
 *
 *   php artisan system:reset                          # preview, then asks for the phrase
 *   php artisan system:reset --confirm="RESET xlrm"   # unattended
 *   php artisan system:reset --preview                # only the table list
 *   php artisan system:reset --no-seed                # purge only
 */
class SystemResetCommand extends Command
{
    protected $signature = 'system:reset {--confirm= : the phrase "RESET <database>"} {--preview : list the tables only}
                            {--no-seed : purge without seeding} {--source= : folder of the source workbooks}';

    protected $description = 'Reset the system to a fresh state (backup first, IAM catalogue and superadmins kept) and seed the master data';

    /** Preview, confirm, reset, report. */
    public function handle(SystemResetService $reset): int
    {
        $preview = $reset->preview();
        $byAction = ['keep' => [], 'partial' => [], 'purge' => []];
        foreach ($preview as $table => $p) {
            $byAction[$p['action']][] = $table;
        }
        $rows = array_sum(array_column(array_intersect_key($preview, array_flip($byAction['purge'])), 'rows'));
        $this->line('Kept: '.implode(', ', $byAction['keep']));
        $this->line('Superadmin rows kept: '.implode(', ', $byAction['partial']));
        $this->line(sprintf('Purged: %d tables, %s rows.', count($byAction['purge']), number_format($rows)));
        if ($this->option('preview')) {
            return self::SUCCESS;
        }

        $phrase = $this->option('confirm') ?: $this->ask('This empties the database '.config('database.connections.mysql.database').'. Type "'.$reset->phrase().'" to continue');
        $result = $reset->run((string) $phrase, ! $this->option('no-seed'), fn (string $line) => $this->line($line), $this->option('source') ?: null);
        if (! $result->ok) {
            $this->error($result->message);

            return self::FAILURE;
        }
        foreach ($result->data['seed'] as $step => $r) {
            $this->line(sprintf('%s %-12s %s', $r['ok'] ? '✔' : '✘', $step, implode(' · ', array_map(fn ($k, $v) => "{$k} {$v}", array_keys($r['counts']), $r['counts']))));
            foreach (array_slice($r['issues'], 0, 3) as $issue) {
                $this->line('      - '.mb_substr($issue, 0, 200));
            }
        }
        $this->info($result->message);

        return self::SUCCESS;
    }
}
