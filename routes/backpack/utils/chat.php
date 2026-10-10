<?php

/**
 * Utils (UTL) — Chat / remarks (CHAT).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\ChatController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Chat
    Route::post('chat/remark', [ChatController::class, 'remark'])->name('utils.chat.remark');
    Route::post('chat/subscribe', [ChatController::class, 'subscribe'])->name('utils.chat.subscribe');
    Route::put('chat/remark/{threadId}', [ChatController::class, 'edit'])->whereNumber('threadId')->name('utils.chat.edit');
    Route::delete('chat/remark/{threadId}', [ChatController::class, 'destroy'])->whereNumber('threadId')->name('utils.chat.destroy');
}, 'utils');
