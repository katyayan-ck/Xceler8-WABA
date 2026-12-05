<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\IAM\DesignationPermissionMapService;
use Illuminate\Console\Command;

/**
 * DEC-218 / DEC-335: make every designation hold exactly its rights in `config/designation_permissions.php`, every person
 * listed in `config/user_permissions.php` hold exactly their extra rights, and remove the per-user grants / denials of
 * everyone not listed. Reports only, unless `--apply` is given: `php artisan iam:apply-designation-permissions --apply`.
 */
class ApplyDesignationPermissionsCommand extends Command
{
    protected $signature = 'iam:apply-designation-permissions {--apply : write the changes (without it, only the report)}';

    protected $description = 'Apply the designation and per-user permission files (DEC-218, DEC-335)';

    /** Report (and with --apply, write) the mapping. */
    public function handle(DesignationPermissionMapService $map): int
    {
        $apply = (bool) $this->option('apply');
        $report = $map->apply(dryRun: ! $apply);
        if ($report['unknown'] !== []) {
            $this->error('Unknown in config/designation_permissions.php or config/user_permissions.php: '.implode(', ', $report['unknown']));

            return self::FAILURE;
        }
        $this->table(['Designation', 'Rights before', 'Rights after'], collect($report['changes'])
            ->map(fn (array $c, string $code) => [$code, $c['before'], $c['after']])->values()->all());
        $this->info(sprintf('%s: %d designations (%d listed), %d grants added, %d removed.',
            $apply ? 'Applied' : 'Dry run', $report['designations'], $report['listed'], $report['granted'], $report['removed']));
        // DEC-335: the per-user file
        $this->info(sprintf('Per-user file: %d people listed, %d grants added, %d removed; people not listed lose %d per-user grants and %d denials.',
            $report['users_listed'], $report['user_granted'], $report['user_removed'], $report['direct_grants'], $report['denials']));
        if ($report['users_missing'] !== []) {
            $this->warn('Listed but no login on this database (skipped): '.implode(', ', $report['users_missing']));
        }

        return self::SUCCESS;
    }
}
