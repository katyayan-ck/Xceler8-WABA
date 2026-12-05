<?php

/**
 * Utils (UTL) — Help — F1 pane, Help Centre, tours (DEC-094).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\HelpController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // F1 help (DEC-094, W16b) — every signed-in user; articles follow their own `permissions`
    Route::get('help', [HelpController::class, 'index'])->name('utils.help.index');
    Route::get('help/pane', [HelpController::class, 'pane'])->name('utils.help.pane');
    Route::get('help/search', [HelpController::class, 'search'])->name('utils.help.search');
    Route::post('help/track', [HelpController::class, 'track'])->name('utils.help.track');   // W16f: tour finished
    Route::get('help/article/{key}', [HelpController::class, 'show'])->where('key', '[a-z0-9_\-/]+')->name('utils.help.show');
}, 'utils');
