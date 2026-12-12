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
        'DOWNLOAD' => 'Download', 'SYNC' => 'Sync', 'RUN' => 'Run', 'APPROVE' => 'Approve',
        'MENU_VW' => 'Menu view', 'HYPERLOCAL_VW' => 'Hyperlocal list view', 'REFERENCE_VW' => 'Reference list view',
        'VIRTUAL_VW' => 'Virtual number list view', 'WAPP_VW' => 'WhatsApp campaign list view', 'QUIK_VW' => 'Quick list view',
        'LONG_VW' => 'Long list view', 'EXCHANGE_VW' => 'Exchange list view', 'FINANCE_VW' => 'Finance list view',
        'INSURANCE_VW' => 'Insurance list view', 'FINANCE_RETAIL_VW' => 'Finance retail view', 'FINANCE_PAYOUT_VW' => 'Finance payout view',
        'REFUND_REQUEST_VW' => 'Refund requested view', 'REFUNDED_VW' => 'Refunded view', 'REFUND_REJECT_VW' => 'Refund rejected view',
        'RECO_VW' => 'Reconciliation view', 'ADM_VW' => 'Admin imports view', 'SLS_VW' => 'Sales imports view',
        'SERVICE_VW' => 'Service imports view', 'SPARE_VW' => 'Spares imports view',
        // DEC-222
        'SVC_VW' => 'Service cashier view', 'JV_VW' => 'Journal voucher view', 'RCPT_VW' => 'Receipt view',
        'PRCL_VW' => 'Price list view', 'PEND_VW' => 'Pending lists view', 'ALRT_VW' => 'Alerts view',
        'CNCN_INT_VW' => 'Internal concerns view', 'CNCN_ITLO_VW' => 'Intello concerns view', 'CNCN_VW' => 'Concerns view',
        'FDBK_VW' => 'Feedback view', 'OUTS_VW' => 'Outstanding view', 'VRFN_VW' => 'Verifications view',
        'ASSIGNED_LONG_VW' => 'Assigned long list view', 'ASSIGNED_QUICK_VW' => 'Assigned quick list view', 'UNASSIGNED_LONG_VW' => 'Unassigned long list view',
        'UNASSIGNED_QUICK_VW' => 'Unassigned quick list view', 'BKNG_VW' => 'Booking stage view', 'ENQ_VW' => 'Enquiry stage view',
        'BKNG_PAYOUT_VW' => 'Booking payout view', 'BKNG_RETAIL_VW' => 'Booking retail view', 'BCNL_REFUNDED_VW' => 'Cancellation refunded view',
        'BCNL_REJECTED_VW' => 'Cancellation rejected view', 'BCNL_REQUESTED_VW' => 'Cancellation requested view', 'CREC_REFUNDED_VW' => 'Reconciliation refunded view',
        'CREC_REJECTED_VW' => 'Reconciliation rejected view', 'CREC_REQUESTED_VW' => 'Reconciliation requested view',
        'FLDR' => 'Company folders',   // DEC-224: My Docs
        // DEC-298: Sales → Concern pages
        'PRE_VW' => 'View Pre Sales concerns', 'PRE_ED' => 'Fill Pre Sales concerns', 'POST_VW' => 'View Post Sales concerns',
        'POST_ED' => 'Fill Post Sales concerns', 'ITC_VW' => 'View ITC concerns', 'ITC_ED' => 'Fill ITC concerns',
    ],

    'processes' => [
        'SLS' => ['ENQR' => 'Enquiry', 'QUOT' => 'Quotation', 'BKNG' => 'Booking', 'CMPN' => 'Campaign', 'LEAD' => 'Lead', 'LDSR' => 'Lead source', 'CASH' => 'Sales cashier', 'WCMP' => 'WhatsApp campaign', 'FDBK' => 'CRM feedback',
            'FEE' => 'Fee collection', 'CRMV' => 'CRM verifications', 'ACTV' => 'Activations', 'ALRT' => 'CRM alerts', 'CNCN' => 'Concerns', 'OUTS' => 'Outstanding management', 'CLAM' => 'Claims',
            'PEND' => 'Pending lists', 'ACCOUNT' => 'Sales accounts', 'CRM' => 'CRM sales', 'SLS_EXCH' => 'Exchange', 'FIN' => 'Sales finance',
            'TRXN' => 'Transactions', 'RFND' => 'Refunds',
            'MIS' => 'Daily OEM MIS',
            'MXCR' => 'Maxicare (service)', 'SSHD' => 'Service Shield', 'SRSA' => 'Service RSA',   // DEC-295
            'RBST' => 'Retail, Billing & Stock', 'CLMD' => 'Claim Data', 'CNCD' => 'Concern Data (sales)', 'SBDT' => 'Service Business Data', 'SCND' => 'Service Concern Data',   // DEC-296
            'OCNC' => 'OEM concerns', 'SCLD' => 'Service Claim Data'],   // DEC-298; SCLD DEC-364
        // DEC-265 / DEC-267
        'ACC' => ['RCPT' => 'Receipt', 'JRVCH' => 'Journal voucher', 'CSHR' => 'Accounts cashier', 'EXEC' => 'Accounts executive', 'MGR' => 'Accounts manager'],
        'FIN' => ['FIN_GEN' => 'Finance'],
        'INS' => ['INS_GEN' => 'Insurance'],
        'RTO' => ['RTO_GEN' => 'RTO'],
        'SPR' => ['REQ' => 'Spare request'],
        'VEH' => ['BRND' => 'Brand', 'CLR' => 'Colour', 'MDL' => 'Vehicle model', 'SEG' => 'Segment', 'VAR' => 'Variant',
            'VEH_GEN' => 'Vehicle', 'CONT' => 'Vehicle content', 'CMPR' => 'Vehicle compare'],
        'ORG' => ['BRCH' => 'Branch', 'DEPT' => 'Department', 'DESG' => 'Designation', 'DIVN' => 'Division', 'EMPL' => 'Employee',
            'LOCN' => 'Location', 'PRSN' => 'Person', 'USER' => 'User', 'ENTITY' => 'Reference data', 'VERT' => 'Vertical', 'ORG_GEN' => 'Organization'],
        'IAM' => ['RBAC' => 'Access control', 'AUTH' => 'Sign-in', 'DEVICE' => 'Device', 'IMPR' => 'Login as'],
        'PRC' => ['HOLD' => 'Price hold', 'INSR' => 'Insurance rule', 'RESET' => 'Pricing reset', 'RTOR' => 'RTO rule',
            'TCS' => 'TCS configuration', 'WKFL' => 'Pricing workflow', 'DLRC' => 'Dealer charge', 'DBRK' => 'Discount breakup',
            'RSA' => 'RSA', 'SHLD' => 'Shield', 'CORP' => 'Corporate discount', 'EXCH' => 'Exchange discount',
            'LYLT' => 'Loyalty discount', 'ACCS' => 'Accessory', 'INCO' => 'Insurance company', 'INPF' => 'Insurance preference',
            'INAD' => 'Insurance add-on', 'RCLC' => 'Pricing recalculation', 'PRC_GEN' => 'Pricing', 'VINC' => 'VIN year code'],
        'UTL' => ['SETTINGS' => 'Settings', 'NOTY' => 'Notification', 'CHAT' => 'Chat', 'DOCS' => 'Document', 'TASK' => 'Task',
            'TCKT' => 'Ticket', 'APPR' => 'Approval', 'TPL' => 'Message template', 'COMM' => 'Communication', 'SUPP' => 'Support request',
            'HELP' => 'Help', 'IMPORT' => 'Imports'],
        'SYS' => ['SYS_GEN' => 'System', 'DASH' => 'Dashboard', 'PERF' => 'Performance report', 'APID' => 'API documentation', 'AUDT' => 'Audit log'],
        'ADM' => ['FNDN' => 'Foundation menu', 'PRC' => 'Pricing menu', 'ADM_RBAC' => 'RBAC menu', 'USR' => 'Users menu', 'UTL' => 'Utilities menu', 'VEH' => 'Vehicles menu'],
        'IMP' => ['ADMIN' => 'Admin imports', 'SALES' => 'Sales imports', 'SERVICE' => 'Service imports', 'SPARES' => 'Spares imports'],
        'SRV' => ['SCNC' => 'Service concerns', 'RORD' => 'Repair order reports'],   // DEC-300, DEC-350
        'WABA' => ['WACC' => 'WhatsApp accounts', 'WTPL' => 'WhatsApp templates', 'WCAM' => 'WhatsApp campaigns', 'WINB' => 'WhatsApp inbox', 'WDSH' => 'WhatsApp dashboard'],   // DEC-291
        'FLT' => ['FVEH' => 'Fleet vehicles', 'ASGN' => 'Fleet assignments', 'LIVE' => 'Fleet live tracking', 'TRIP' => 'Test-drive trips', 'STAF' => 'Staff vehicles'],   // DEC-139 / DEC-345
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
