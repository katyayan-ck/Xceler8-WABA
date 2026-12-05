<?php

/**
 * WhatsApp (WABA) — Dashboard (WDSH, DEC-291 phase 6; WhatsApp MOM point 5: the campaign view).
 *
 * Surface: web (admin panel, /admin/waba/…) only. Read only.
 * Gate: waba.wdsh.vw (route middleware + the first statement of the action).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Waba\WabaDashboardController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('dashboard', [WabaDashboardController::class, 'index'])->middleware('can:waba.wdsh.vw')->name('waba.dashboard.index');
}, 'waba');
