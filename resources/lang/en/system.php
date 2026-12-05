<?php

/*
 * System module wording (SYS): house-keeping and database backups (DEC-191 / DEC-192).
 */
return [

    // DEC-216 / D-13: the House-keeping reset card
    'reset' => [
        'production' => 'The system reset is never available on the production site.',
        'disabled' => 'The system reset is switched off on this server (XL_RESET_SCREEN). The command line (php artisan system:reset) still works.',
        'phrase' => 'Type ":phrase" exactly to confirm the reset.',
        'password' => 'The password is not right — the reset was not started.',
        'queued' => 'The reset is queued: a backup is taken first, then the database is emptied and seeded. The site goes into maintenance meanwhile.',
    ],

    'backup' => [
        'queued' => 'Backup queued — it runs in the background; refresh this page in a few minutes to see it in the list.',
        'restore_queued' => 'Restore of :id queued — a safety backup is taken first. The site may sign you out when it finishes.',
        'confirm_word' => 'Type RESTORE to confirm.',
        'not_found' => 'That backup no longer exists.',
    ],

];
