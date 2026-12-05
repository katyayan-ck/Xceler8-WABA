<?php

/**
 * IAM — "Login As" (DEC-117): a superadmin works as another user for troubleshooting / testing, then returns.
 *
 * Surface: web (admin panel, /admin/iam/…) only. Start = superadmin role only (checked in the action and the service;
 * no permission row, owner 06-10). Stop = whoever is currently switched. Throttled.
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Iam\ImpersonationController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::post('impersonate/stop', [ImpersonationController::class, 'stop'])->name('iam.impersonation.stop');
    // the user-menu picker (DEC-117 follow-up): search users, start with the picked one
    Route::get('impersonate/users', [ImpersonationController::class, 'users'])->middleware('throttle:60,1')->name('iam.impersonation.users');
    Route::post('impersonate', [ImpersonationController::class, 'startPicked'])->middleware('throttle:20,1')->name('iam.impersonation.start-picked');
    Route::post('impersonate/{user}', [ImpersonationController::class, 'start'])->whereNumber('user')
        ->middleware('throttle:20,1')->name('iam.impersonation.start');
}, 'iam');
