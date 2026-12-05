<?php

namespace Database\Seeders;

use App\Services\IAM\DesignationPermissionMapService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Gives every designation (Spatie role) exactly the rights of the owner's mapping, `config/designation_permissions.php`
 * (DEC-218, from `permission-roles.xlsx`); a designation not listed holds none, and no per-user grant or denial is left.
 * The superadmin is never touched — it bypasses every check through Gate::before() in AppServiceProvider.
 *
 * The earlier inferred job-title matrix (tiers full / basic / view per module) was retired by DEC-218.
 */
class RolePermissionSeeder extends Seeder
{
    /** Apply the mapping; stop when it names an unknown designation or permission. */
    public function run(): void
    {
        $report = app(DesignationPermissionMapService::class)->apply();
        if ($report['unknown'] !== []) {
            throw new RuntimeException('config/designation_permissions.php names unknown codes: '.implode(', ', $report['unknown']));
        }

        $this->command?->info("RolePermissionSeeder: {$report['listed']} designations from the mapping, "
            .($report['designations'] - $report['listed']).' with no rights (DEC-218).');
    }
}
