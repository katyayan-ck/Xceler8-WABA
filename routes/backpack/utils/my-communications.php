<?php

/**
 * Utils (UTL) — My communications: the user's own inbox / outbox per channel (owner 04-10, DEC-102).
 *
 * Surface: web (admin panel, /admin/utils/…) only. Every signed-in user (own data only — no permission gate).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\MyCommunicationsController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('my-communications/{box?}/{channel?}', [MyCommunicationsController::class, 'index'])
        ->whereIn('box', ['inbox', 'outbox'])->where('channel', '[a-z]+')->name('utils.mycomms.index');
}, 'utils');
