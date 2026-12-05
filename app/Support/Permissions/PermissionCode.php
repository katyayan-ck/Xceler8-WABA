<?php

namespace App\Support\Permissions;

/**
 * Permission names (DEC-104): lower-case dotted short codes `{module}.{process}.{activity}`, e.g. `sls.bkng.cr`.
 *
 * - module / process = the IAM codes lower-cased; a module's general process `{MOD}_GEN` is written `gen` (`fin.gen.im`);
 * - activity = the short form of a standard activity (`vw` view, `cr` create, `ed` edit, `dl` delete, `mg` manage,
 *   `ex` export, `im` import, `rp` report, `ad` admin, `ap` approve) or a business step as a plain lower-case word
 *   (`kyc`, `order_verify`, `sms_raw`).
 *
 *   PermissionCode::make('SLS', 'BKNG', 'CREATE');   // 'sls.bkng.cr'
 *   PermissionCode::parse('sls.bkng.cr');            // ['module' => 'SLS', 'process' => 'BKNG', 'activity' => 'CREATE']
 *   PermissionCode::with('prc.dlrc', 'VIEW');        // 'prc.dlrc.vw' (a base + an activity, e.g. pricing masters)
 *   PermissionCode::make('ADM', 'ADM_RBAC', 'VIEW');  // 'adm.rbac.vw' (a module-prefixed process, DEC-222)
 */
final class PermissionCode
{
    /** Upper-case activity => short code. */
    public const ACTIVITIES = ['VIEW' => 'vw', 'CREATE' => 'cr', 'EDIT' => 'ed', 'DELETE' => 'dl', 'MANAGE' => 'mg',
        'EXPORT' => 'ex', 'IMPORT' => 'im', 'REPORT' => 'rp', 'ADMIN' => 'ad', 'APPROVE' => 'ap'];

    /** A valid permission name. */
    public const PATTERN = '/^[a-z]{2,5}\.[a-z0-9_]{2,10}\.[a-z0-9_]{2,20}$/';

    /**
     * Processes whose code carries their module's prefix because the plain code is taken elsewhere (process codes are
     * unique project-wide) — written without the prefix in a permission name, like `{MOD}_GEN` → `gen` (DEC-210):
     * `ADM_RBAC` → `adm.rbac.*` (IAM has `RBAC`), `SLS_EXCH` → `sls.exch.*` (PRC has `EXCH`) — DEC-222.
     */
    public const PREFIXED = ['ADM_RBAC', 'SLS_EXCH'];

    /** `sls.bkng.cr` from IAM codes and an activity (upper-case name or already short). */
    public static function make(string $module, string $process, string $activity): string
    {
        $module = strtoupper($module);
        $process = strtoupper($process);
        $process = $process === $module.'_GEN' || in_array($process, self::PREFIXED, true) ? substr($process, strlen($module) + 1) : $process;

        return strtolower($module).'.'.strtolower($process).'.'.self::activity($activity);
    }

    /** A base `module.process` plus an activity: `with('prc.dlrc', 'MANAGE')` → `prc.dlrc.mg`. */
    public static function with(string $base, string $activity): string
    {
        return $base.'.'.self::activity($activity);
    }

    /** The short code of an activity (`VIEW` → `vw`, `ORDER_VERIFY` → `order_verify`, `vw` → `vw`). */
    public static function activity(string $activity): string
    {
        return self::ACTIVITIES[strtoupper($activity)] ?? strtolower($activity);
    }

    /**
     * The default plain-English description of a permission (DEC-104), used to pre-fill `description` (shown on hover
     * in the permission, designation and user screens); an admin may then edit it.
     *
     *   PermissionCode::describe('sls.bkng.cr', 'Sales', 'Booking');   // 'Create new Booking records (Sales).'
     */
    public static function describe(string $name, string $moduleName, string $processName): string
    {
        $activity = self::parse($name)['activity'] ?? null;
        $text = match ($activity) {
            'VIEW' => "Open and view {$processName} screens and records",
            'CREATE' => "Create new {$processName} records",
            'EDIT' => "Edit existing {$processName} records",
            'DELETE' => "Delete {$processName} records",
            'MANAGE' => "Manage {$processName}: add, change and remove entries",
            'EXPORT' => "Download / export {$processName} data",
            'IMPORT' => "Upload / import {$processName} data from a file",
            'REPORT' => "See {$processName} reports",
            'ADMIN' => "Administer {$processName} (admin-only actions for every user's records)",
            'APPROVE' => "Approve {$processName} requests",
            null => "Legacy permission {$name}",
            default => self::STEPS[$name] ?? ucfirst(str_replace('_', ' ', strtolower($activity)))." step in {$processName}",
        };

        return "{$text} ({$moduleName}).";
    }

    /** Descriptions of the business-step permissions (activities outside the standard ten). */
    private const STEPS = [
        'sls.bkng.delivery' => 'Record the vehicle delivery of a booking',
        'sls.bkng.dms' => 'Fill in the DMS (dealer system) details of a booking',
        'sls.bkng.do' => 'Record the delivery order (DO) of a booking',
        'sls.bkng.exchange' => 'Record the exchange (old vehicle) details of a booking',
        'sls.bkng.finance' => 'Record the finance / loan details of a booking',
        'sls.bkng.followup' => 'Add booking follow-ups',
        'sls.bkng.insurance' => 'Record the insurance details of a booking',
        'sls.bkng.invoice' => 'Record the invoice details of a booking',
        'sls.bkng.kyc' => 'Collect and verify the customer KYC of a booking',
        'sls.bkng.order_approve' => 'Approve a verified booking order',
        'sls.bkng.order_verify' => 'Verify a booking order (accept or reject it)',
        'sls.bkng.otf' => 'Manage the OTF (order to factory) of a booking',
        'sls.bkng.payment' => 'Record booking payments',
        'sls.bkng.refund' => 'Raise and process booking refunds',
        'sls.bkng.registration' => 'Record the vehicle registration of a booking',
        'sls.bkng.rto' => 'Record the RTO details of a booking',
        'utl.appr.request' => 'Raise approval requests',
        'utl.chat.moderate' => 'Moderate chat and history entries (hide / remove)',
        'utl.comm.call' => 'Place and log calls to customers',
        'utl.comm.recording_download' => 'Download call recordings',
        'utl.comm.send' => 'Send messages to customers from templates',
        'utl.comm.sms_raw' => 'Send free-text SMS (not from a template)',
        'utl.docs.upload' => 'Upload documents',
        'utl.docs.fldr' => 'Create and change company folders in My Docs',
        'utl.noty.broadcast' => 'Broadcast notifications to many users',
        'utl.supp.exec' => 'Work on support requests as a support executive',
        'utl.tckt.desk' => 'Work the ticket desk: pick up, assign and resolve tickets',
        'utl.tpl.activate' => 'Activate message templates (make a draft live)',
    ];

    /**
     * IAM codes and the upper-case activity of a name, or null when it is not a permission code.
     *
     * @return array{module: string, process: string, activity: string}|null
     */
    public static function parse(string $name): ?array
    {
        if (! preg_match(self::PATTERN, $name)) {
            return null;
        }
        [$module, $process, $activity] = explode('.', $name, 3);
        $module = strtoupper($module);
        $process = strtoupper($process);

        return [
            'module' => $module,
            'process' => $process === 'GEN' || in_array($module.'_'.$process, self::PREFIXED, true) ? $module.'_'.$process : $process,
            'activity' => array_search($activity, self::ACTIVITIES, true) ?: strtoupper($activity),
        ];
    }
}
