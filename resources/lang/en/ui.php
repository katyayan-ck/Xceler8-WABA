<?php

/*
 * Shared UI wording (DEC-118): row-action labels (screen readers) and tooltips (what the action does). One entry per
 * action in App\Support\Ui\RowAction — the same action reads the same everywhere. A screen may pass a more specific
 * tooltip, but never a different icon.
 */
return [

    'actions' => [
        'view' => ['label' => 'View', 'tip' => 'View — open the full record (read-only)'],
        'edit' => ['label' => 'Edit', 'tip' => 'Edit — change this record'],
        'delete' => ['label' => 'Delete', 'tip' => 'Delete — remove this record (you are asked to confirm)'],
        'suspend' => ['label' => 'Suspend', 'tip' => 'Suspend — block sign-in for now; nothing is deleted and it can be activated again'],
        'activate' => ['label' => 'Activate', 'tip' => 'Activate — allow sign-in again'],
        'revoke' => ['label' => 'Revoke', 'tip' => 'Revoke — remove the role and all access (the record is kept)'],
        'unlock' => ['label' => 'Unlock', 'tip' => 'Unlock — clear the lock after too many wrong passwords'],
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
        'sign_out' => ['label' => 'Sign out', 'tip' => 'Sign out — end the session on that browser or device'],
        'quote' => ['label' => 'Quotation', 'tip' => 'Quotation — make (or open) the quotation for this enquiry'],
        'book' => ['label' => 'Book', 'tip' => 'Book — convert to a booking'],
    ],

    // Screen-specific tooltips that keep the registry's icon (DEC-118)
    'tips' => [
        'open_trim' => 'Open the trim — its features and gallery',
        'open_model' => 'Open the model — specifications, images, brochure and trims',
        'open_person' => 'Open the person — contacts, addresses and bank details are edited there',
    ],

];
