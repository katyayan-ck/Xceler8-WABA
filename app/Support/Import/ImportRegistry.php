<?php

namespace App\Support\Import;

/**
 * Every import the Utilities → Imports pages list, grouped by page (area). One entry = one row of the uniform list:
 *
 *  - type        `import_logs.import_type` of its runs (the single log table)
 *  - name        File Name column
 *  - source      excel (uploaded, action = upload) | google_sheet (pulled, action = play)
 *  - permission  who may run it; the Responsible column lists the users holding it
 *  - run_route / run_method   what the play button calls (google sheets only; every sheet is queued — POST)
 *  - spreadsheet_id / spreadsheet_config  the Google sheet (google sheets only): its id, or the config key holding it
 *    (the config wins when set). The pull reads it and the File Name links to it — spreadsheetId() / sheetUrl().
 *  - gid         optional: the tab the File Name opens (DEC-295, several imports share one spreadsheet)
 *  - frequency / date / time  consumption schedule as shown on the list (display only for now — owner 03-11-2026)
 *
 * To add an import to a page, add an entry here and log its runs under its `type`.
 */
final class ImportRegistry
{
    /** Run status => [label, badge class], for the lists and the History modal. */
    public const STATUS_BADGES = [
        'queued' => ['Queued', 'bg-blue-lt'],
        'processing' => ['Running', 'bg-blue-lt'],
        'success' => ['Done', 'bg-green-lt'],
        'partial' => ['Done · rows skipped', 'bg-yellow-lt'],
        'failed' => ['Failed', 'bg-red-lt'],
    ];

    public const AREAS = [
        'sales' => [
            // DEC-296 (owner 19-11 / 20-11): the workbook rows in the owner's order — Retail, Billing & Stock · Claim Data ·
            // CRM Data · Concern Data · Daily OEM MIS. The OEM workbooks: upload → ImportOemWorkbookJob; Export = the
            // blank workbook (DEC-265: the columns of the first upload). Each has its own rights.
            'oem_dms_workbook' => [
                'name' => 'Retail, Billing & Stock',
                'source' => 'excel',
                'permission' => 'sls.rbst.im',
                'upload_route' => 'sales.oem.dms.import',
                'export_route' => 'sales.oem.dms.template',
                'export_permission' => 'sls.rbst.ex',
                'export_tip' => 'Export the blank Retail, Billing & Stock workbook (the columns of the first upload)',
                'max_kb' => 65536,
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            'oem_claims_workbook' => [
                'name' => 'Claim Data',
                'source' => 'excel',
                'permission' => 'sls.clmd.im',
                'upload_route' => 'sales.oem.claims.import',
                'export_route' => 'sales.oem.claims.template',
                'export_permission' => 'sls.clmd.ex',
                'export_tip' => 'Export the blank Claim Data workbook (Exchange, Corporate, Loyalty, ORC, Online GST, CSD claims)',
                'max_kb' => 65536,
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            'enquiry_workbook' => [
                'name' => 'CRM Data',
                'source' => 'excel',
                'permission' => 'sls.enqr.im',
                'upload_route' => 'sales.enquiry.import',
                'max_kb' => 65536,   // 64 MB — the DMS workbook runs 35 MB+; overrides the app-wide docs.max_upload_kb (xl-ui.js data-max-kb)
                'export_route' => 'utils.import.enquiry-template',
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            'oem_concern_workbook' => [
                'name' => 'Concern Data',
                'source' => 'excel',
                'permission' => 'sls.cncd.im',
                'upload_route' => 'sales.oem.concern.import',
                'export_route' => 'sales.oem.concern.template',
                'export_permission' => 'sls.cncd.ex',
                'export_tip' => 'Export the blank Concern Data workbook (Pre Sales, Post Sales, ITC)',
                'max_kb' => 65536,
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            'oem_mis_workbook' => [
                'name' => 'Daily OEM MIS',
                'source' => 'excel',
                'permission' => 'sls.mis.im',
                'upload_route' => 'sales.oem.mis.import',
                'export_route' => 'sales.oem.mis.template',
                'export_permission' => 'sls.mis.ex',
                'export_tip' => 'Export the blank Daily OEM MIS workbook (the columns of the first upload)',
                'max_kb' => 65536,
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            'rto_sheet' => [
                'name' => 'RTO & HSRP',   // DEC-301 (owner 21-11)
                'source' => 'google_sheet',
                'permission' => 'rto.gen.im',
                'run_route' => 'utils.import.rto',
                'run_method' => 'POST',
                'spreadsheet_config' => 'google.sheets.rto',   // the id is in .env (config/google.php)
                'frequency' => 'Once a day',
                'date' => 'Daily',
                'time' => '01:00 AM',
            ],
            'insurance_sheet' => [
                'name' => 'Insurance Policies',   // DEC-301
                'source' => 'google_sheet',
                'permission' => 'ins.gen.im',
                'run_route' => 'utils.import.insurance',
                'run_method' => 'POST',
                'spreadsheet_config' => 'google.sheets.insurance',   // DEC-234: the id is in config/google.php (.env)
                'frequency' => 'Once a day',
                'date' => 'Daily',
                'time' => '01:45 AM',
            ],
            'finance_sheet' => [
                'name' => 'Financier Reconciliation',   // DEC-301
                'source' => 'google_sheet',
                'permission' => 'fin.gen.im',
                'run_route' => 'utils.import.finance',
                'run_method' => 'POST',
                'spreadsheet_config' => 'google.sheets.finance',   // DEC-234: the id is in config/google.php (.env)
                'frequency' => 'Once a day',
                'date' => 'Daily',
                'time' => '02:30 AM',
            ],
        ],
        // DEC-296: the service workbooks from Sarathi (Claim Data to come later)
        'service' => [
            'oem_svc_workbook' => [
                'name' => 'Business Data',
                'source' => 'excel',
                'permission' => 'sls.sbdt.im',
                'upload_route' => 'sales.oem.svc.import',
                'export_route' => 'sales.oem.svc.template',
                'export_permission' => 'sls.sbdt.ex',
                'export_tip' => 'Export the blank Business Data workbook (RO Open, Lab, RO Billed, PIR, PRR, PRO)',
                'max_kb' => 65536,
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            'oem_svc_concern_workbook' => [
                'name' => 'Concern Data',
                'source' => 'excel',
                'permission' => 'sls.scnd.im',
                'upload_route' => 'sales.oem.svc-concern.import',
                'export_route' => 'sales.oem.svc-concern.template',
                'export_permission' => 'sls.scnd.ex',
                'export_tip' => 'Export the blank service Concern Data workbook (WAO, WAC, Concerns)',
                'max_kb' => 65536,
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            // DEC-364 (owner 08-12): a separate import for the Sarathi claim reports and the Index claim rules
            'oem_svc_claims_workbook' => [
                'name' => 'Claim Data',
                'source' => 'excel',
                'permission' => 'sls.scld.im',
                'upload_route' => 'sales.oem.svc-claims.import',
                'export_route' => 'sales.oem.svc-claims.template',
                'export_permission' => 'sls.scld.ex',
                'export_tip' => 'Export the blank service Claim Data workbook (Claimed Unclaimed, Warranty Claim Detailed, FSC Claim Status, Claim Status, Index)',
                'max_kb' => 65536,
                'frequency' => 'On demand',
                'date' => 'On upload',
                'time' => 'On upload',
            ],
            // DEC-295: the service add-on sheets (one tab each; the name links to the tab); DEC-301: on the Service page
            'maxicare_sheet' => [
                'name' => 'Maxicare',   // DEC-301
                'source' => 'google_sheet',
                'permission' => 'sls.mxcr.im',
                'run_route' => 'utils.import.maxicare',
                'run_method' => 'POST',
                'spreadsheet_config' => 'google.sheets.maxicare',
                'gid' => '40490724',
                'frequency' => 'Once a day',
                'date' => 'Daily',
                'time' => '03:15 AM',
            ],
            'shield_sheet' => [
                'name' => 'Shield',   // DEC-301
                'source' => 'google_sheet',
                'permission' => 'sls.sshd.im',
                'run_route' => 'utils.import.shield',
                'run_method' => 'POST',
                'spreadsheet_config' => 'google.sheets.shield_rsa',
                'gid' => '2026851049',
                'frequency' => 'Once a day',
                'date' => 'Daily',
                'time' => '04:00 AM',
            ],
            'rsa_sheet' => [
                'name' => 'RSA',   // DEC-301
                'source' => 'google_sheet',
                'permission' => 'sls.srsa.im',
                'run_route' => 'utils.import.rsa',
                'run_method' => 'POST',
                'spreadsheet_config' => 'google.sheets.shield_rsa',
                'gid' => '345895017',
                'frequency' => 'Once a day',
                'date' => 'Daily',
                'time' => '04:45 AM',
            ],
        ],
    ];

    /**
     * The biggest file PHP accepts in one upload (the lower of upload_max_filesize and post_max_size), in bytes;
     * 0 = no limit. The workbook import checks it in the browser before sending.
     */
    public static function uploadLimitBytes(): int
    {
        $bytes = function (string $v): int {
            $v = trim($v);
            $n = (int) $v;

            return match (strtolower(substr($v, -1))) {
                'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n,
            };
        };
        $limits = array_filter([$bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size'))]);

        return $limits ? min($limits) : 0;
    }

    /** The Google sheet id of an import: its config key's value when set, else `spreadsheet_id`; null = none. */
    public static function spreadsheetId(array $import): ?string
    {
        $fromConfig = isset($import['spreadsheet_config']) ? trim((string) config($import['spreadsheet_config'])) : '';
        $id = $fromConfig !== '' ? $fromConfig : trim((string) ($import['spreadsheet_id'] ?? ''));

        return $id === '' ? null : $id;
    }

    /** The browser link of an import's Google sheet, opened on its tab when the entry names a `gid` (null when it has none). */
    public static function sheetUrl(array $import): ?string
    {
        $id = self::spreadsheetId($import);
        if ($id === null) {
            return null;
        }
        $gid = trim((string) ($import['gid'] ?? ''));

        return 'https://docs.google.com/spreadsheets/d/'.rawurlencode($id).'/edit'.($gid === '' ? '' : '#gid='.rawurlencode($gid));
    }

    /** The imports of one page, keyed by type. */
    public static function area(string $area): array
    {
        return self::AREAS[$area] ?? [];
    }

    /** One import by its type, whatever page lists it (null = unknown type). */
    public static function find(string $type): ?array
    {
        foreach (self::AREAS as $imports) {
            if (isset($imports[$type])) {
                return $imports[$type] + ['type' => $type];
            }
        }

        return null;
    }
}
