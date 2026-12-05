<?php

/**
 * System (SYS) — House-keeping (DEC-192): the whitelisted Artisan commands (caches, queue, assets, storage link,
 * information). Superadmin only — checked inline in each action (no permission row, as Login As, DEC-117).
 *
 * Surface: web (admin panel, /admin/system/…) only.
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\System\HouseKeepingController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('house-keeping', [HouseKeepingController::class, 'index'])->name('system.house-keeping.index');
    Route::post('house-keeping/run/{command}', [HouseKeepingController::class, 'run'])
        ->where('command', '[a-z-]+')->middleware('throttle:30,1')->name('system.house-keeping.run');
    // DEC-191: database backups — list on the page; back up / restore run on the queue
    Route::post('house-keeping/backups', [HouseKeepingController::class, 'backup'])->middleware('throttle:5,1')->name('system.house-keeping.backup');
    Route::get('house-keeping/backups/download', [HouseKeepingController::class, 'download'])->name('system.house-keeping.download');
    // DEC-216 / D-13: the reset card (two confirmations, never on production)
    Route::post('house-keeping/reset', [HouseKeepingController::class, 'reset'])->middleware('throttle:3,10')->name('system.house-keeping.reset');
    Route::post('house-keeping/backups/restore', [HouseKeepingController::class, 'restore'])->middleware('throttle:3,1')->name('system.house-keeping.restore');
}, 'system');
