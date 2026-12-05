<?php

/**
 * Utils (UTL) — Support requests (SUPP, DEC-094 / DEC-096).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\SupportController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Support requests (DEC-094, W16e) — send: every signed-in user (it becomes a ticket); the diagnostics show on the
    // ticket page and download for the support team only (checked in the controller)
    Route::post('support', [SupportController::class, 'store'])->name('utils.support.store');
    Route::get('support/mine', [SupportController::class, 'mine'])->name('utils.support.mine');        // My Account → My support tickets
    Route::post('support/ticket', [SupportController::class, 'open'])->name('utils.support.open');     // a plain support ticket (no diagnostics)
    Route::get('support/{id}/download', [SupportController::class, 'download'])->whereNumber('id')->name('utils.support.download');
}, 'utils');
