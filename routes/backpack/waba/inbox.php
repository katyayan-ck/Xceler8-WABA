<?php

/**
 * WhatsApp (WABA) — Inbox (WINB, DEC-291; ported from the WABA team's module).
 *
 * Surface: web (admin panel, /admin/waba/…) only; the webhook is in routes/api.php. Rows are addressed by code.
 * Gate: waba.winb.mg (route middleware + the first statement of every action).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Waba\WabaInboxController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::middleware('can:waba.winb.mg')->controller(WabaInboxController::class)->group(function () {
        Route::get('inbox', 'index')->name('waba.inbox.index');
        Route::get('inbox/list', 'list')->name('waba.inbox.list');
        Route::post('inbox/start', 'start')->name('waba.inbox.start');
        Route::get('inbox/media/{messageId}', 'media')->whereNumber('messageId')->name('waba.inbox.media');
        Route::get('inbox/{code}', 'index')->where('code', '[A-Z]{2}[0-9]+')->name('waba.inbox.show');
        Route::get('inbox/{code}/messages', 'messages')->where('code', '[A-Z]{2}[0-9]+')->name('waba.inbox.messages');
        Route::post('inbox/{code}/reply', 'reply')->where('code', '[A-Z]{2}[0-9]+')->name('waba.inbox.reply');
        Route::post('inbox/{code}/template', 'template')->where('code', '[A-Z]{2}[0-9]+')->name('waba.inbox.template');
        Route::post('inbox/{code}/attach', 'attach')->where('code', '[A-Z]{2}[0-9]+')->name('waba.inbox.attach');
        // DEC-359 (1.129): quick enquiry for a chat without one (WhatsApp Replies)
        Route::post('inbox/{code}/enquiry', 'enquiry')->where('code', '[A-Z]{2}[0-9]+')->name('waba.inbox.enquiry');
    });
}, 'waba');
