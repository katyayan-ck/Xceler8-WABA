<?php

use App\Http\Controllers\Admin\Account\MyAccountController;
use App\Http\Controllers\Admin\Account\SessionController;
use App\Http\Controllers\Admin\Account\SessionLockController;
use Illuminate\Support\Facades\Route;

/*
| My Account (DEC-072). Replaces Backpack's own account routes (config backpack.base.setup_my_account_routes = false)
| under the same route names, so existing links keep working. Every action acts on the signed-in user only.
*/
Route::group([
    'prefix' => config('backpack.base.route_prefix', 'admin'),
    'middleware' => array_merge(
        (array) config('backpack.base.web_middleware', 'web'),
        (array) config('backpack.base.middleware_key', 'admin')
    ),
], function () {
    Route::get('edit-account-info', [MyAccountController::class, 'show'])->name('backpack.account.info');
    Route::post('edit-account-info', [MyAccountController::class, 'updateProfile'])->name('backpack.account.info.store');
    Route::post('edit-account-info/photo', [MyAccountController::class, 'updatePhoto'])->name('backpack.account.photo');
    Route::post('edit-account-info/personal', [MyAccountController::class, 'updatePersonal'])->name('backpack.account.personal');   // DEC-091
    Route::post('change-password', [MyAccountController::class, 'changePassword'])->name('backpack.account.password');
    // DEC-192: the top-bar "clear browser cache" button (own browser only; login and appearance are kept)
    Route::post('account/clear-cache', [MyAccountController::class, 'clearCache'])->name('admin.account.clear-cache');

    // Sessions & devices on the Security tab (S9, DEC-107): the user's own browsers and app devices only
    Route::delete('account/sessions', [SessionController::class, 'destroyOthers'])->name('admin.account.sessions.destroy-others');
    Route::delete('account/sessions/{session}', [SessionController::class, 'destroy'])->whereNumber('session')->name('admin.account.sessions.destroy');
    Route::delete('account/devices/{device}', [SessionController::class, 'destroyDevice'])->whereNumber('device')->name('admin.account.devices.destroy');

    // Screen lock + idle heartbeat (go-live to-do S1 / S2); EnforceIdleSession lets these through while locked
    Route::get('session/lock-screen', [SessionLockController::class, 'lockScreen'])->name('admin.session.lock-screen');
    Route::post('session/lock', [SessionLockController::class, 'lock'])->name('admin.session.lock');
    Route::post('session/unlock', [SessionLockController::class, 'unlock'])->middleware('throttle:10,1')->name('admin.session.unlock');
    Route::post('session/activity', [SessionLockController::class, 'activity'])->name('admin.session.activity');
});
