<?php

/*
 * Shared UI wording (DEC-118): row-action labels (screen readers) and tooltips (what the action does). One entry per
 * action in App\Support\Ui\RowAction — the same action reads the same everywhere. A screen may pass a more specific
 * tooltip, but never a different icon.
 */
return [

    // DEC-287: breadcrumbs on every screen (App\Services\IAM\Menu\BreadcrumbService)
    'breadcrumbs' => ['label' => 'Breadcrumb', 'home' => 'Dashboard', 'new' => 'New', 'edit' => 'Edit', 'view' => 'View'],

    'actions' => [
        'view' => ['label' => 'View', 'tip' => 'View — open the full record (read-only)'],
        'edit' => ['label' => 'Edit', 'tip' => 'Edit — change this record'],
        'delete' => ['label' => 'Delete', 'tip' => 'Delete — remove this record (you are asked to confirm)'],
        'suspend' => ['label' => 'Suspend', 'tip' => 'Suspend — block sign-in for now; nothing is deleted and it can be activated again'],
        'activate' => ['label' => 'Activate', 'tip' => 'Activate — allow sign-in again'],
        'revoke' => ['label' => 'Revoke', 'tip' => 'Revoke — remove the role and all access (the record is kept)'],
        'unlock' => ['label' => 'Unlock', 'tip' => 'Unlock — clear the lock after too many wrong passwords'],
        'login_as' => ['label' => 'Login as', 'tip' => 'Login as — work as this user to check their access (audited, the user is notified)'],
        'download' => ['label' => 'Download', 'tip' => 'Download — save the file'],
        'print' => ['label' => 'Print', 'tip' => 'Print — open the printable version'],
        'history' => ['label' => 'History', 'tip' => 'History — see earlier versions and changes'],
        'approve' => ['label' => 'Approve', 'tip' => 'Approve — accept this request'],
        'reject' => ['label' => 'Reject', 'tip' => 'Reject — turn this request down'],
        'copy' => ['label' => 'Copy', 'tip' => 'Copy — start a new record from this one'],
        'send' => ['label' => 'Send', 'tip' => 'Send — send it now'],
        'open' => ['label' => 'Open', 'tip' => 'Open — go to the linked record'],
        'restore' => ['label' => 'Restore', 'tip' => 'Restore — bring back this deleted record'],
        'assign' => ['label' => 'Assign', 'tip' => 'Assign — give this to a person'],
        'comment' => ['label' => 'Comment', 'tip' => 'Comment — add a remark'],
        'attach' => ['label' => 'Attach', 'tip' => 'Attach — add a document'],
        'close' => ['label' => 'Close', 'tip' => 'Close — mark it done'],
        'reopen' => ['label' => 'Reopen', 'tip' => 'Reopen — open it again'],
        'retry' => ['label' => 'Retry', 'tip' => 'Retry — try again now'],
        'preview' => ['label' => 'Preview', 'tip' => 'Preview — see it without opening the record'],
        'save' => ['label' => 'Save', 'tip' => 'Save — keep the changes in this row'],
        'make_primary' => ['label' => 'Make primary', 'tip' => 'Make primary — use this one as the main one'],
        'receipt' => ['label' => 'Issue receipt', 'tip' => 'Issue receipt — collect the outstanding booking amount'],
        'feedback' => ['label' => 'Take feedback', 'tip' => 'Take feedback — call the customer and record the survey'],
        'call' => ['label' => 'Call', 'tip' => 'Call — open the phone dialer with the customer\'s number'],
        'process' => ['label' => 'Process', 'tip' => 'Process — open this step and fill in its details'],
        'quote' => ['label' => 'Quotation', 'tip' => 'Quotation — make (or open) the quotation for this enquiry'],
        'book' => ['label' => 'Book', 'tip' => 'Book — convert to a booking'],
        'hold' => ['label' => 'Hold', 'tip' => 'Hold — put this booking on hold'],
        'resume' => ['label' => 'Resume', 'tip' => 'Resume — release this booking from hold'],
        'upload' => ['label' => 'Import', 'tip' => 'Import — send the chosen workbook'],
        'run_import' => ['label' => 'Run', 'tip' => 'Run now — pull the sheet and import it in the background'],
        'import_file' => ['label' => 'Import', 'tip' => 'Import — upload the chosen workbook; it runs in the background and the progress shows below'],   // DEC-301
        'export_workbook' => ['label' => 'Export', 'tip' => 'Export — download the blank workbook (the columns of the last upload and the cut-off dates)'],   // DEC-301
        'discard' => ['label' => 'Discard', 'tip' => 'Discard — undo this change and put the old values back'],
        'blank_format' => ['label' => 'Download Format', 'tip' => 'Download Format — every sheet of this workbook with its headers and no data'],
        'current_data' => ['label' => 'Download Data', 'tip' => 'Download Data — prepare every sheet with the data stored now (download it when ready)'],
        'apply_step' => ['label' => 'Process Data', 'tip' => 'Process Data — save the analysed sheets and open the next step'],
        'revert_step' => ['label' => 'Revert', 'tip' => 'Revert — undo this step what it saved (and every later step)'],
        'skip_step' => ['label' => 'Ignore & Continue', 'tip' => 'Ignore & Continue — skip this step and the data stored now'],
        'votf' => ['label' => 'Transaction sheet', 'tip' => 'Transaction sheet (VOTF) — open the booking transaction form'],
        'sign_out' => ['label' => 'Sign out', 'tip' => 'Sign out — end the session on that browser or device'],
    ],

    // Screen-specific tooltips that keep the registry's icon (DEC-118)
    // DEC-192: the top-bar button that clears this browser's cache for the site (login and appearance kept)
    'clear_cache' => [
        'label' => 'Clear browser cache',
        'done' => 'Browser cache cleared — reloading…',
        'failed' => 'The cache could not be cleared — try again.',
    ],

    'tips' => [
        'lead_process' => 'Process — create a hot enquiry from this lead',   // UI audit 12-10
        'order_accept' => 'Accept — the order is verified',   // to-do 1.17
        'order_reject' => 'Reject — the order is not verified',   // to-do 1.17
        'booking_add_amount' => 'Add amount — record a payment against this booking',   // to-do 1.17
        'open_trim' => 'Open the trim — its features and gallery',
        'open_model' => 'Open the model — specifications, images, brochure and trims',
        'open_person' => 'Open the person — contacts, addresses and bank details are edited there',
        'fleet_device_remove' => 'Take this GPS device off the vehicle (kept as history)',   // DEC-139
        'fleet_assignment_end' => 'End this assignment today (kept as history)',   // DEC-139
        'fleet_odometer_photo' => 'Open the odometer photo',   // DEC-139
        'fleet_live_map' => 'Show the last GPS position on OpenStreetMap (new tab)',   // DEC-140
    ],

];
