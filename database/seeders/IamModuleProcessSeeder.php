<?php

namespace Database\Seeders;

use App\Models\IAM\Module;
use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Services\IAM\Rbac\ModuleService;
use App\Services\IAM\Rbac\PermissionService;
use App\Services\IAM\Rbac\ProcessService;
use App\Support\Permissions\PermissionCode;
use Illuminate\Database\Seeder;

/**
 * Populates xlr8_iam_module / xlr8_iam_process with the real module/process
 * structure of the permission names ({module}.{process}.{activity}, DEC-104), and backfills
 * module_code/process_code on every row in xlr8_iam_permissions. Module, process and permission
 * descriptions (hover text, DEC-104) are filled only where blank — edited text is never overwritten.
 *
 * Removes the 2 placeholder "Demo Module"/"Demo Process" rows first — confirmed
 * via grep that nothing in app/ or resources/ references them by code.
 *
 * Permission classification:
 *  - New-convention names (MODULE_PROCESS_ACTIVITY or MODULE_ACTIVITY, e.g.
 *    sls.bkng.vw, fin.gen.im) are parsed directly.
 *  - Old lowercase "resource.action" names that were superseded by a new-
 *    convention equivalent during the earlier rollout (e.g. branch.view ->
 *    org.brch.vw) are mapped to that SAME module/process, since they're the
 *    same real-world resource, just the pre-rename permission row — these rows
 *    are orphaned (nothing checks them anymore) but still get categorized
 *    rather than left as loose ends.
 *  - Genuinely unmapped/dead ones (the wildcard '*', 'foundation.*', 'post.*',
 *    'user_type.*' — all confirmed dead/unreachable controllers per
 *    the bug log (git history of docs/bugs) BUG-015/024) land in a synthetic LEGACY module.
 */
class IamModuleProcessSeeder extends Seeder
{
    /** @var array<string, string> module code => name */
    private const MODULES = [
        'SLS' => 'Sales',
        'ACC' => 'Accounts',
        'FIN' => 'Finance',
        'INS' => 'Insurance',
        'RTO' => 'RTO',
        'SPR' => 'Spares',
        'VEH' => 'Vehicle',
        'ORG' => 'Organization',
        'IAM' => 'Access Control (IAM)',
        'PRC' => 'Pricing',
        'UTL' => 'Utilities',
        'SYS' => 'System',
        'LEGACY' => 'Legacy / Ungrouped',
    ];

    /** @var array<string, array<string, string>> module code => [process code => name] */
    private const PROCESSES = [
        'SLS' => [
            'BKNG' => 'Booking',
            'ENQR' => 'Enquiry',
            'QUOT' => 'Quotation',
            'CMPN' => 'Campaign',
            'LEAD' => 'Lead',
            'LDSR' => 'Lead Source',
        ],
        'ACC' => [
            'RCPT' => 'Receipt',
            'JRVCH' => 'Journal Voucher',
        ],
        'FIN' => ['FIN_GEN' => 'General'],
        'INS' => ['INS_GEN' => 'General'],
        'RTO' => ['RTO_GEN' => 'General'],
        'SPR' => ['REQ' => 'Spare Request'],
        'VEH' => [
            'BRND' => 'Brand',
            'CLR' => 'Color',
            'MDL' => 'Vehicle Model',
            'SEG' => 'Segment',
            'VAR' => 'Variant',
            'VEH_GEN' => 'General',
        ],
        'ORG' => [
            'BRCH' => 'Branch',
            'DEPT' => 'Department',
            'DESG' => 'Designation',
            'DIVN' => 'Division',
            'EMPL' => 'Employee',
            'LOCN' => 'Location',
            'PRSN' => 'Person',
            'USER' => 'User',
        ],
        'IAM' => ['RBAC' => 'Access Control'],
        'PRC' => [
            'HOLD' => 'Price Hold',
            'INSR' => 'Insurance Rules',
            'RESET' => 'Pricing Reset',
            'RTOR' => 'RTO Rules',
            'TCS' => 'TCS Config',
            'WKFL' => 'Pricing Workflow',
        ],
        'UTL' => ['SETTINGS' => 'Settings'],
        'SYS' => ['SYS_GEN' => 'General'],
        'LEGACY' => ['OTHER' => 'Other'],
    ];

    /** Old "resource.action" name -> [module, process] it was superseded by. */
    private const LEGACY_RESOURCE_MAP = [
        'branch' => ['ORG', 'BRCH'],
        'department' => ['ORG', 'DEPT'],
        'designation' => ['ORG', 'DESG'],
        'division' => ['ORG', 'DIVN'],
        'employee' => ['ORG', 'EMPL'],
        'location' => ['ORG', 'LOCN'],
        'person' => ['ORG', 'PRSN'],
        'users' => ['ORG', 'USER'],
        'brand' => ['VEH', 'BRND'],
        'color' => ['VEH', 'CLR'],
        'model' => ['VEH', 'MDL'],
        'segment' => ['VEH', 'SEG'],
        'variant' => ['VEH', 'VAR'],
        'vehicles' => ['VEH', 'VEH_GEN'],
        'campaign' => ['SLS', 'CMPN'],
        'lead' => ['SLS', 'LEAD'],
        'lead_source' => ['SLS', 'LDSR'],
        'journal_voucher' => ['ACC', 'JRVCH'],
        'receipt' => ['ACC', 'RCPT'],
        'spare_request' => ['SPR', 'REQ'],
        'finance' => ['FIN', 'FIN_GEN'],
        'insurance' => ['INS', 'INS_GEN'],
        'rto' => ['RTO', 'RTO_GEN'],
        'rbac' => ['IAM', 'RBAC'],
        'settings' => ['UTL', 'SETTINGS'],
        'admin' => ['SYS', 'SYS_GEN'],
        'audit' => ['SYS', 'SYS_GEN'],
    ];

    public function run(): void
    {
        // the demo modules DEMO_MODULE / DEMOMODULE2 are removed for good by migration remove_demo_iam_modules_da6
        Process::where('code', 'DEMO_PROCESS')->get()->each(fn (Process $p) => app(ProcessService::class)->delete($p));   // DEC-177

        // descriptions are only filled when blank: an admin's text (screen or catalogue import, DEC-104) is kept
        // DEC-177: modules / processes / permissions through their entity services (the seeder is one more entry point)
        $modules = app(ModuleService::class);
        foreach (self::MODULES as $code => $name) {
            $module = Module::query()->where('code', $code)->first();
            $data = ['name' => $name, 'is_active' => true,
                'description' => trim((string) $module?->description) !== '' ? $module?->description : $name.' module'];
            $module ? $modules->update($module, $data) : $modules->create(['code' => $code] + $data);
        }

        $processService = app(ProcessService::class);
        foreach (self::PROCESSES as $moduleCode => $processes) {
            foreach ($processes as $code => $name) {
                $process = Process::query()->where('module_code', $moduleCode)->where('code', $code)->first();
                $data = ['name' => $name, 'is_active' => true,
                    'description' => trim((string) $process?->description) !== '' ? $process?->description : $name.' process ('.$moduleCode.')'];
                $process ? $processService->update($process, $data) : $processService->create(['module_code' => $moduleCode, 'code' => $code] + $data);
            }
        }

        $moduleNames = Module::query()->pluck('name', 'code');
        $processNames = Process::query()->get(['module_code', 'code', 'name'])->mapWithKeys(fn (Process $p) => [$p->module_code.'|'.$p->code => $p->name]);

        $updated = 0;
        $legacy = 0;

        $permissions = app(PermissionService::class);
        Permission::all()->each(function (Permission $permission) use (&$updated, &$legacy, $moduleNames, $processNames, $permissions) {
            [$moduleCode, $processCode] = $this->classify($permission->name);

            if ($moduleCode === 'LEGACY') {
                $legacy++;
            }

            $permissions->update($permission, [
                'module_code' => $moduleCode,
                'process_code' => $processCode,
                'description' => trim((string) $permission->description) !== '' ? $permission->description
                    : PermissionCode::describe($permission->name, (string) ($moduleNames[$moduleCode] ?? $moduleCode), (string) ($processNames[$moduleCode.'|'.$processCode] ?? $processCode)),
            ]);

            $updated++;
        });

        $this->command?->info("IamModuleProcessSeeder: {$updated} permissions classified ({$legacy} landed in LEGACY).");
    }

    /** @return array{0: string, 1: string} [moduleCode, processCode] */
    private function classify(string $name): array
    {
        // DEC-104 names: sls.bkng.cr, fin.gen.im
        $parsed = PermissionCode::parse($name);
        if ($parsed !== null && isset(self::MODULES[$parsed['module']])) {
            return [$parsed['module'], $parsed['process']];
        }

        if (preg_match('/^([A-Z]+)_([A-Z0-9]+)_([A-Z_]+)$/', $name, $m) && isset(self::MODULES[$m[1]])) {
            return [$m[1], $m[2]];
        }

        if (preg_match('/^([A-Z]+)_([A-Z_]+)$/', $name, $m) && isset(self::MODULES[$m[1]])) {
            return [$m[1], $m[1].'_GEN'];
        }

        if (str_contains($name, '.')) {
            [$resource] = explode('.', $name, 2);
            if (isset(self::LEGACY_RESOURCE_MAP[$resource])) {
                return self::LEGACY_RESOURCE_MAP[$resource];
            }
        }

        return ['LEGACY', 'OTHER'];
    }
}
