<?php

/**
 * WhatsApp (WABA) — Templates (WTPL, DEC-291; ported from the WABA team's module).
 *
 * Surface: web (admin panel, /admin/waba/…) only; the webhook is in routes/api.php. Rows are addressed by code.
 * Gate: waba.wtpl.mg (route middleware + the first statement of every action).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Waba\WabaTemplateController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::middleware('can:waba.wtpl.mg')->controller(WabaTemplateController::class)->group(function () {
        Route::get('templates', 'index')->name('waba.templates.index');
        Route::get('templates/create', 'create')->name('waba.templates.create');
        Route::post('templates', 'store')->name('waba.templates.store');
        Route::post('templates/sync', 'sync')->name('waba.templates.sync');
        Route::get('templates/{code}', 'show')->where('code', '[A-Z]{2}[0-9]+')->name('waba.templates.show');
        Route::get('templates/{code}/edit', 'edit')->where('code', '[A-Z]{2}[0-9]+')->name('waba.templates.edit');
        Route::put('templates/{code}', 'update')->where('code', '[A-Z]{2}[0-9]+')->name('waba.templates.update');
        Route::post('templates/{code}/submit', 'submit')->where('code', '[A-Z]{2}[0-9]+')->name('waba.templates.submit');
        Route::delete('templates/{code}', 'destroy')->where('code', '[A-Z]{2}[0-9]+')->name('waba.templates.destroy');
    });
}, 'waba');
