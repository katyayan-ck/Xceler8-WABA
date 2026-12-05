<?php

/**
 * WhatsApp (WABA) — Accounts (WACC, DEC-291; ported from the WABA team's module).
 *
 * Surface: web (admin panel, /admin/waba/…) only; the webhook is in routes/api.php. Rows are addressed by code.
 * Gate: waba.wacc.mg (route middleware + the first statement of every action).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Waba\WabaAccountController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::middleware('can:waba.wacc.mg')->controller(WabaAccountController::class)->group(function () {
        Route::get('accounts', 'index')->name('waba.accounts.index');
        Route::get('accounts/create', 'create')->name('waba.accounts.create');
        Route::post('accounts', 'store')->name('waba.accounts.store');
        Route::get('accounts/{code}/edit', 'edit')->where('code', '[A-Z]{2}[0-9]+')->name('waba.accounts.edit');
        Route::put('accounts/{code}', 'update')->where('code', '[A-Z]{2}[0-9]+')->name('waba.accounts.update');
        Route::post('accounts/{code}/verify', 'verify')->where('code', '[A-Z]{2}[0-9]+')->name('waba.accounts.verify');
        Route::delete('accounts/{code}', 'destroy')->where('code', '[A-Z]{2}[0-9]+')->name('waba.accounts.destroy');
    });
}, 'waba');
