<?php

/*
| Response-code wording (DEC-097, W19b) — read by App\Support\ResponseCodes\ResponseCodeRegistry::message().
| `messages.{MOD}.{PROC}.{ACT}.{result}` wins when written; otherwise `results.{result}` with :activity / :process.
| Process names follow the IAM process names; keep new codes in step with config/response_codes.php.
*/

return [

    'results' => [
        'success' => ':activity completed.',
        'created' => ':process created.',
        'validation' => 'Some details are missing or not valid.',
        'not_found' => 'The :process record was not found.',
        'forbidden' => 'You do not have permission for this :process action.',
        'business_rule' => 'This :process action is not allowed in the current state.',
        'timeout' => 'The request took too long. Please try again.',
        'external_failed' => 'An outside service did not respond correctly. Please try again later.',
        'server_error' => 'Something went wrong on the server. Please try again or contact support.',
        'unauthenticated' => 'Please sign in again.',
    ],

    'activities' => [
        'VIEW' => 'View', 'CREATE' => 'Create', 'EDIT' => 'Edit', 'DELETE' => 'Delete', 'KYC' => 'KYC', 'MANAGE' => 'Manage',
        'EXPORT' => 'Export', 'IMPORT' => 'Import', 'REPORT' => 'Report', 'ADMIN' => 'Administration', 'DMS' => 'DMS update',
        'OTF' => 'OTF', 'PAYMENT' => 'Payment', 'FINANCE' => 'Finance', 'INSURANCE' => 'Insurance', 'RTO' => 'RTO',
        'REGISTRATION' => 'Registration', 'EXCHANGE' => 'Exchange', 'DELIVERY' => 'Delivery', 'DO' => 'Delivery order',
        'INVOICE' => 'Invoice', 'REFUND' => 'Refund', 'FOLLOWUP' => 'Follow-up', 'ORDER_VERIFY' => 'Order verification',
        'ORDER_APPROVE' => 'Order approval', 'REQUEST' => 'Request', 'UPLOAD' => 'Upload', 'SEND' => 'Send', 'CALL' => 'Call',
        'MODERATE' => 'Moderation', 'BROADCAST' => 'Broadcast', 'RECORDING_DOWNLOAD' => 'Recording download',
        'SMS_RAW' => 'SMS', 'WA_INBOX' => 'WhatsApp inbox', 'EXEC' => 'Execution', 'DESK' => 'Desk', 'ACTIVATE' => 'Activation',
        'LOGIN' => 'Sign-in', 'LOGOUT' => 'Sign-out', 'OTP' => 'OTP', 'LIST' => 'List', 'SEARCH' => 'Search',
        'DOWNLOAD' => 'Download', 'SYNC' => 'Sync',
    ],

    'processes' => [
        'SLS' => ['ENQR' => 'Enquiry', 'QUOT' => 'Quotation', 'BKNG' => 'Booking', 'CMPN' => 'Campaign', 'LEAD' => 'Lead', 'LDSR' => 'Lead source', 'CASH' => 'Sales cashier', 'WCMP' => 'WhatsApp campaign'],
        'ACC' => ['RCPT' => 'Receipt', 'JRVCH' => 'Journal voucher'],
        'FIN' => ['FIN_GEN' => 'Finance'],
        'INS' => ['INS_GEN' => 'Insurance'],
        'RTO' => ['RTO_GEN' => 'RTO'],
        'SPR' => ['REQ' => 'Spare request'],
        'VEH' => ['BRND' => 'Brand', 'CLR' => 'Colour', 'MDL' => 'Vehicle model', 'SEG' => 'Segment', 'VAR' => 'Variant',
            'VEH_GEN' => 'Vehicle', 'CONT' => 'Vehicle content', 'CMPR' => 'Vehicle compare'],
        'ORG' => ['BRCH' => 'Branch', 'DEPT' => 'Department', 'DESG' => 'Designation', 'DIVN' => 'Division', 'EMPL' => 'Employee',
            'LOCN' => 'Location', 'PRSN' => 'Person', 'USER' => 'User', 'ENTITY' => 'Reference data'],
        'IAM' => ['RBAC' => 'Access control', 'AUTH' => 'Sign-in', 'DEVICE' => 'Device'],
        'PRC' => ['HOLD' => 'Price hold', 'INSR' => 'Insurance rule', 'RESET' => 'Pricing reset', 'RTOR' => 'RTO rule',
            'TCS' => 'TCS configuration', 'WKFL' => 'Pricing workflow', 'DLRC' => 'Dealer charge', 'DBRK' => 'Discount breakup',
            'RSA' => 'RSA', 'SHLD' => 'Shield', 'CORP' => 'Corporate discount', 'EXCH' => 'Exchange discount',
            'LYLT' => 'Loyalty discount', 'ACCS' => 'Accessory', 'INCO' => 'Insurance company', 'INPF' => 'Insurance preference',
            'INAD' => 'Insurance add-on', 'RCLC' => 'Pricing recalculation'],
        'UTL' => ['SETTINGS' => 'Settings', 'NOTY' => 'Notification', 'CHAT' => 'Chat', 'DOCS' => 'Document', 'TASK' => 'Task',
            'TCKT' => 'Ticket', 'APPR' => 'Approval', 'TPL' => 'Message template', 'COMM' => 'Communication', 'SUPP' => 'Support request',
            'HELP' => 'Help', 'IMPORT' => 'Imports'],
        'SYS' => ['SYS_GEN' => 'System', 'DASH' => 'Dashboard', 'PERF' => 'Performance report', 'APID' => 'API documentation', 'AUDT' => 'Audit log'],
        'LEGACY' => ['OTHER' => 'Legacy'],
    ],

    /** Specific wording per endpoint (W19a, DEC-098) — when the generic result line is not enough. */
    'messages' => [
        'SLS' => ['BKNG' => ['KYC' => ['success' => 'KYC saved.']]],
        'IAM' => ['AUTH' => [
            'OTP' => ['success' => 'OTP sent to your registered mobile number.'],
            'LOGIN' => ['success' => 'Signed in.', 'validation' => 'The OTP is not correct or has expired.'],
            'LOGOUT' => ['success' => 'Signed out.'],
            'VIEW' => ['success' => 'Profile retrieved.'],
        ]],
    ],
];
