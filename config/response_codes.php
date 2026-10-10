<?php

/*
|--------------------------------------------------------------------------
| Response / error code registry (DEC-097, to-do W19b)
|--------------------------------------------------------------------------
| project_response_code = MMPPAAR — module (2 digits) + process (2) + activity (2) + result (1), e.g. 1203051 =
| Sales (12) / Booking (03) / KYC (05) / success (1). Read through App\Support\ResponseCodes\ResponseCodeRegistry.
|
| RULES: a number never changes or is reused once shipped — append new modules / processes / activities at the end.
| Module and process codes are the IAM codes (xlr8_iam_module / xlr8_iam_process); activity codes are the permission
| activities (`{MOD}_{PROC}_{ACTIVITY}`). tests/Unit/Architecture/ResponseCodeRegistryTest keeps this file complete
| (every IAM module / process and permission activity) and unique.
*/

return [

    /** module code => number (10–99) */
    'modules' => [
        'SLS' => 12, 'ACC' => 13, 'FIN' => 14, 'INS' => 15, 'RTO' => 16, 'SPR' => 17, 'VEH' => 18,
        'ORG' => 19, 'IAM' => 20, 'PRC' => 21, 'UTL' => 22, 'SYS' => 23, 'LEGACY' => 98,
    ],

    /** module code => [process code => number (01–99)] */
    'processes' => [
        'SLS' => ['ENQR' => 1, 'QUOT' => 2, 'BKNG' => 3, 'CMPN' => 4, 'LEAD' => 5, 'LDSR' => 6, 'CASH' => 7, 'WCMP' => 8],   // WCMP: WhatsApp campaigns (DEC-123)
        'ACC' => ['RCPT' => 1, 'JRVCH' => 2],
        'FIN' => ['FIN_GEN' => 1],
        'INS' => ['INS_GEN' => 1],
        'RTO' => ['RTO_GEN' => 1],
        'SPR' => ['REQ' => 1],
        'VEH' => ['BRND' => 1, 'CLR' => 2, 'MDL' => 3, 'SEG' => 4, 'VAR' => 5, 'VEH_GEN' => 6, 'CONT' => 7, 'CMPR' => 8],
        'ORG' => ['BRCH' => 1, 'DEPT' => 2, 'DESG' => 3, 'DIVN' => 4, 'EMPL' => 5, 'LOCN' => 6, 'PRSN' => 7, 'USER' => 8, 'ENTITY' => 9],
        'IAM' => ['RBAC' => 1, 'AUTH' => 2, 'DEVICE' => 3],   // lite (DEC-120): no IMPR (Login As)   // AUTH / DEVICE: app sign-in and devices (no permission rows)
        'PRC' => ['HOLD' => 1, 'INSR' => 2, 'RESET' => 3, 'RTOR' => 4, 'TCS' => 5, 'WKFL' => 6, 'DLRC' => 7, 'DBRK' => 8, 'RSA' => 9,
            'SHLD' => 10, 'CORP' => 11, 'EXCH' => 12, 'LYLT' => 13, 'ACCS' => 14, 'INCO' => 15, 'INPF' => 16, 'INAD' => 17, 'RCLC' => 18],
        'UTL' => ['SETTINGS' => 1, 'NOTY' => 2, 'CHAT' => 3, 'DOCS' => 4, 'TASK' => 5, 'TCKT' => 6, 'APPR' => 7, 'TPL' => 8, 'COMM' => 9,
            'SUPP' => 10, 'HELP' => 11, 'IMPORT' => 12],
        'SYS' => ['SYS_GEN' => 1, 'DASH' => 2, 'PERF' => 3, 'APID' => 4, 'AUDT' => 5],
        'LEGACY' => ['OTHER' => 1],
    ],

    /** activity code => number (01–99), shared by every process */
    'activities' => [
        'VIEW' => 1, 'CREATE' => 2, 'EDIT' => 3, 'DELETE' => 4, 'KYC' => 5, 'MANAGE' => 6, 'EXPORT' => 7, 'IMPORT' => 8,
        'REPORT' => 9, 'ADMIN' => 10, 'DMS' => 11, 'OTF' => 12, 'PAYMENT' => 13, 'FINANCE' => 14, 'INSURANCE' => 15,
        'RTO' => 16, 'REGISTRATION' => 17, 'EXCHANGE' => 18, 'DELIVERY' => 19, 'DO' => 20, 'INVOICE' => 21, 'REFUND' => 22,
        'FOLLOWUP' => 23, 'ORDER_VERIFY' => 24, 'ORDER_APPROVE' => 25, 'REQUEST' => 26, 'UPLOAD' => 27, 'SEND' => 28,
        'CALL' => 29, 'MODERATE' => 30, 'BROADCAST' => 31, 'RECORDING_DOWNLOAD' => 32, 'SMS_RAW' => 33, 'WA_INBOX' => 34,
        'EXEC' => 35, 'DESK' => 36, 'ACTIVATE' => 37, 'LOGIN' => 38, 'LOGOUT' => 39, 'OTP' => 40, 'LIST' => 41,
        'SEARCH' => 42, 'DOWNLOAD' => 43, 'SYNC' => 44,
    ],

    /** result digit => [name, HTTP status, API status] — `status` is Success / Failed / Timeout (DEC-097) */
    'results' => [
        1 => ['name' => 'success', 'http' => 200, 'status' => 'Success'],
        2 => ['name' => 'created', 'http' => 201, 'status' => 'Success'],
        3 => ['name' => 'validation', 'http' => 422, 'status' => 'Failed'],
        4 => ['name' => 'not_found', 'http' => 404, 'status' => 'Failed'],
        5 => ['name' => 'forbidden', 'http' => 403, 'status' => 'Failed'],
        6 => ['name' => 'business_rule', 'http' => 400, 'status' => 'Failed'],
        7 => ['name' => 'timeout', 'http' => 504, 'status' => 'Timeout'],
        8 => ['name' => 'external_failed', 'http' => 502, 'status' => 'Failed'],
        9 => ['name' => 'server_error', 'http' => 500, 'status' => 'Failed'],
        0 => ['name' => 'unauthenticated', 'http' => 401, 'status' => 'Failed'],
    ],
];
