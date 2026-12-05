<?php

/**
 * WhatsApp (WABA) — Campaigns (WCAM, DEC-291; ported from the WABA team's module).
 *
 * Surface: web (admin panel, /admin/waba/…) only; the webhook is in routes/api.php. Rows are addressed by code.
 * Gate: waba.wcam.mg (route middleware + the first statement of every action).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Waba\WabaCampaignController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::middleware('can:waba.wcam.mg')->controller(WabaCampaignController::class)->group(function () {
        Route::get('campaigns', 'index')->name('waba.campaigns.index');
        Route::get('campaigns/create', 'create')->name('waba.campaigns.create');
        Route::post('campaigns', 'store')->name('waba.campaigns.store');
        Route::post('campaigns/preview', 'previewContacts')->name('waba.campaigns.preview');
        Route::get('campaigns/sample-contacts', 'sample')->name('waba.campaigns.sample');
        Route::get('campaigns/{code}', 'show')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.show');
        Route::put('campaigns/{code}/setup', 'setup')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.setup');
        Route::post('campaigns/{code}/test', 'test')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.test');
        Route::post('campaigns/{code}/launch', 'launch')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.launch');
        Route::post('campaigns/{code}/cancel', 'cancel')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.cancel');
        Route::post('campaigns/{code}/requeue', 'requeue')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.requeue');
        Route::get('campaigns/{code}/report', 'report')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.report');
        Route::delete('campaigns/{code}', 'destroy')->where('code', '[A-Z]{2}[0-9]+')->name('waba.campaigns.destroy');
    });
}, 'waba');
