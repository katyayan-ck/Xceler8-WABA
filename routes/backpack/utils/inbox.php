<?php

/**
 * Utils (UTL) — Notification inbox (NOTY).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\NotificationInboxController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Notify inbox
    Route::get('inbox', [NotificationInboxController::class, 'index'])->name('utils.inbox.index');
    Route::post('inbox/mark-all', [NotificationInboxController::class, 'markAll'])->name('utils.inbox.mark-all');
    Route::post('inbox/{kind}/{id}/mark', [NotificationInboxController::class, 'mark'])->whereIn('kind', ['N', 'A', 'M'])->whereNumber('id')->name('utils.inbox.mark');
    Route::get('inbox/{kind}/{id}/open', [NotificationInboxController::class, 'open'])->whereIn('kind', ['N', 'A', 'M'])->whereNumber('id')->name('utils.inbox.open');
}, 'utils');
