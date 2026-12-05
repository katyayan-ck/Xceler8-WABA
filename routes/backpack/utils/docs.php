<?php

/**
 * Utils (UTL) — Documents (DOCS): My Docs file manager (folders, packs, details — DEC-224), library, cart and packs.
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\DocsLibraryController;
use App\Http\Controllers\Admin\Utils\Platform\DocsManagerController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Docs library, cart and packs
    Route::get('docs', [DocsLibraryController::class, 'index'])->name('utils.docs.index')->middleware('can:utl.docs.vw');
    Route::post('docs', [DocsLibraryController::class, 'store'])->name('utils.docs.store')->middleware('can:utl.docs.upload');
    Route::get('docs/{id}/download', [DocsLibraryController::class, 'download'])->whereNumber('id')->name('utils.docs.download');
    Route::delete('docs/{id}', [DocsLibraryController::class, 'destroy'])->whereNumber('id')->name('utils.docs.destroy');
    Route::post('docs/cart/save', [DocsLibraryController::class, 'cartSave'])->name('utils.docs.cart.save');
    Route::post('docs/cart/{id}', [DocsLibraryController::class, 'cartAdd'])->whereNumber('id')->name('utils.docs.cart.add');
    Route::delete('docs/cart/{id}', [DocsLibraryController::class, 'cartRemove'])->whereNumber('id')->name('utils.docs.cart.remove');
    Route::put('docs/packs/{groupId}', [DocsLibraryController::class, 'groupRename'])->whereNumber('groupId')->name('utils.docs.packs.rename');
    Route::delete('docs/packs/{groupId}', [DocsLibraryController::class, 'groupDestroy'])->whereNumber('groupId')->name('utils.docs.packs.destroy');
    Route::get('docs/packs/{groupId}/zip', [DocsLibraryController::class, 'groupZip'])->whereNumber('groupId')->name('utils.docs.packs.zip');

    // My Docs file manager (DEC-223 / DEC-224): tree, lists, folders, moves, details, packs and zip of a selection
    Route::get('docs/tree', [DocsManagerController::class, 'tree'])->name('utils.docs.tree')->middleware('can:utl.docs.vw');
    Route::get('docs/items', [DocsManagerController::class, 'items'])->name('utils.docs.items')->middleware('can:utl.docs.vw');
    Route::post('docs/folders', [DocsManagerController::class, 'folderStore'])->name('utils.docs.folders.store')->middleware('can:utl.docs.vw');
    Route::put('docs/folders/{id}', [DocsManagerController::class, 'folderUpdate'])->whereNumber('id')->name('utils.docs.folders.update')->middleware('can:utl.docs.vw');
    Route::put('docs/folders/{id}/move', [DocsManagerController::class, 'folderMove'])->whereNumber('id')->name('utils.docs.folders.move')->middleware('can:utl.docs.vw');
    Route::delete('docs/folders/{id}', [DocsManagerController::class, 'folderDestroy'])->whereNumber('id')->name('utils.docs.folders.destroy')->middleware('can:utl.docs.vw');
    Route::post('docs/move', [DocsManagerController::class, 'move'])->name('utils.docs.move')->middleware('can:utl.docs.vw');
    Route::post('docs/pack', [DocsManagerController::class, 'pack'])->name('utils.docs.pack')->middleware('can:utl.docs.vw');
    Route::post('docs/zip', [DocsManagerController::class, 'zip'])->name('utils.docs.zip')->middleware('can:utl.docs.vw');
    Route::put('docs/{id}', [DocsManagerController::class, 'update'])->whereNumber('id')->name('utils.docs.update')->middleware('can:utl.docs.vw');
    Route::get('docs/{id}/info', [DocsManagerController::class, 'show'])->whereNumber('id')->name('utils.docs.show')->middleware('can:utl.docs.vw');
    // sharing (DEC-225)
    Route::get('docs/shares', [DocsManagerController::class, 'shares'])->name('utils.docs.shares.index')->middleware('can:utl.docs.vw');
    Route::post('docs/shares', [DocsManagerController::class, 'shareStore'])->name('utils.docs.shares.store')->middleware('can:utl.docs.vw');
    Route::delete('docs/shares/{id}', [DocsManagerController::class, 'shareDestroy'])->whereNumber('id')->name('utils.docs.shares.destroy')->middleware('can:utl.docs.vw');
    Route::get('docs/shares/mine', [DocsManagerController::class, 'sharedBy'])->name('utils.docs.shares.mine')->middleware('can:utl.docs.vw');
    Route::get('docs/people', [DocsManagerController::class, 'people'])->middleware(['can:utl.docs.vw', 'throttle:60,1'])->name('utils.docs.people');
}, 'utils');
