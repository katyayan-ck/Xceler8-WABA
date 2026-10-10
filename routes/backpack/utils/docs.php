<?php

/**
 * Utils (UTL) — Documents library, cart and packs (DOCS).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\DocsLibraryController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Record attachments (lite edition, DEC-120: no Documents library screen, cart or packs)
    Route::post('docs', [DocsLibraryController::class, 'store'])->name('utils.docs.store')->middleware('can:utl.docs.upload');
    Route::get('docs/{id}/download', [DocsLibraryController::class, 'download'])->whereNumber('id')->name('utils.docs.download');
    Route::delete('docs/{id}', [DocsLibraryController::class, 'destroy'])->whereNumber('id')->name('utils.docs.destroy');
}, 'utils');
