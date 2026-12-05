<?php

namespace App\Services\IAM;

use App\Models\IAM\Module;
use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Support\Permissions\PermissionCode;
use Illuminate\Support\Str;

/**
 * Single source of truth for building the Module -> Process -> Permission tree
 * used by every role/permission management screen (demo/roles, demo/users, and
 * the real per-entity "Permissions" panels such as Designation's). Parses the
 * real xlr8_iam_permissions rows via the MODULE_PROCESS_ACTIVITY naming
 * convention established in the project admin panel rules.
 */
class PermissionTreeService
{
    /** Module code => friendly label. */
    private const MODULE_LABELS = [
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
        'LEGACY' => 'Legacy / Ungrouped',
    ];

    /** Process code => friendly label (best-effort; falls back to title-cased code). */
    private const PROCESS_LABELS = [
        'BKNG' => 'Booking',
        'ENQR' => 'Enquiry',
        'QUOT' => 'Quotation',
        'CMPN' => 'Campaign',
        'LEAD' => 'Lead',
        'LDSR' => 'Lead Source',
        'RCPT' => 'Receipt',
        'JRVCH' => 'Journal Voucher',
        'BRCH' => 'Branch',
        'DEPT' => 'Department',
        'DESG' => 'Designation',
        'DIVN' => 'Division',
        'EMPL' => 'Employee',
        'LOCN' => 'Location',
        'PRSN' => 'Person',
        'USER' => 'User',
        'ENTITY' => 'Reference Data',
        'HOLD' => 'Price Hold',
        'INSR' => 'Insurance Rules',
        'RESET' => 'Pricing Reset',
        'RTOR' => 'RTO Rules',
        'TCS' => 'TCS Config',
        'WKFL' => 'Pricing Workflow',
        'RBAC' => 'Access Control',
        'REQ' => 'Spare Request',
        'BRND' => 'Brand',
        'CLR' => 'Color',
        'MDL' => 'Vehicle Model',
        'SEG' => 'Segment',
        'VAR' => 'Variant',
        'SETTINGS' => 'Settings',
        'IMPORT' => 'Import',
        'GENERAL' => 'General',
    ];

    /** Activity code => friendly label. */
    private const ACTIVITY_LABELS = [
        'VIEW' => 'View',
        'CREATE' => 'Create',
        'EDIT' => 'Edit',
        'DELETE' => 'Delete',
        'EXPORT' => 'Export',
        'IMPORT' => 'Import',
        'MANAGE' => 'Manage',
        'ORDER_VERIFY' => 'Order Verification',
        'ORDER_APPROVE' => 'Order Approval',
    ];

    /** Build the full Module -> Process -> Permission tree from real permission rows. */
    public function buildTree(): array
    {
        $rows = Permission::query()->orderBy('name')->get(['name', 'description']);
        // DEC-104: module / process / permission descriptions travel with the tree (hover text on every RBAC screen)
        $moduleInfo = Module::query()->pluck('description', 'code');
        $processInfo = Process::query()->get(['module_code', 'code', 'description'])
            ->mapWithKeys(fn (Process $p) => [$p->module_code.'|'.$p->code => (string) $p->description]);

        $modules = [];

        foreach ($rows as $row) {
            $name = $row->name;
            [$moduleCode, $processCode, $activity, $activityLabel] = $this->parsePermissionName($name);

            $modules[$moduleCode] ??= [
                'code' => $moduleCode,
                'label' => self::MODULE_LABELS[$moduleCode] ?? Str::title(str_replace('_', ' ', $moduleCode)),
                'description' => (string) ($moduleInfo[$moduleCode] ?? ''),
                'processes' => [],
            ];

            $modules[$moduleCode]['processes'][$processCode] ??= [
                'code' => $processCode,
                'label' => self::PROCESS_LABELS[$processCode] ?? Str::title(str_replace('_', ' ', $processCode)),
                'description' => $processInfo[$moduleCode.'|'.$processCode] ?? '',
                'permissions' => [],
            ];

            $modules[$moduleCode]['processes'][$processCode]['permissions'][] = [
                'code' => $name,
                'label' => $activityLabel,
                'description' => (string) $row->description,
            ];
        }

        // LEGACY last, everything else alphabetical by label.
        uksort($modules, fn ($a, $b) => $a === 'LEGACY' ? 1 : ($b === 'LEGACY' ? -1 : strcmp($modules[$a]['label'], $modules[$b]['label'])));

        foreach ($modules as &$module) {
            ksort($module['processes']);
            $module['processes'] = array_values($module['processes']);
        }

        return array_values($modules);
    }

    /** Flatten a tree (as returned by buildTree()) into a plain list of permission codes. */
    public function flattenCodes(array $tree): array
    {
        $codes = [];
        foreach ($tree as $module) {
            foreach ($module['processes'] as $process) {
                foreach ($process['permissions'] as $permission) {
                    $codes[] = $permission['code'];
                }
            }
        }

        return $codes;
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} [moduleCode, processCode, activityCode, activityLabel] */
    private function parsePermissionName(string $name): array
    {
        // DEC-104: {module}.{process}.{activity} — e.g. sls.bkng.cr, sls.bkng.order_verify, fin.gen.im
        $parsed = PermissionCode::parse($name);
        if ($parsed !== null) {
            $activity = $parsed['activity'];

            return [$parsed['module'], $parsed['process'], $activity, self::ACTIVITY_LABELS[$activity] ?? Str::title(str_replace('_', ' ', strtolower($activity)))];
        }

        // Odd one-offs (the wildcard '*', anything else unmatched).
        return ['LEGACY', 'OTHER', $name, $name === '*' ? 'All (wildcard)' : Str::title(str_replace('_', ' ', $name))];
    }
}
