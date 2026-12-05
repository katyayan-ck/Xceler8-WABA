<?php

/**
 * Utils (UTL) — Key values.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\KeyValue\KeyValueCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // =========== UTILS: KEY VALUE ==========
    Route::get('utils/key-value', [KeyValueCrudController::class, 'index'])->name('utils.key-value.index')->middleware('can:utl.settings.vw');
    Route::post('utils/key-value', [KeyValueCrudController::class, 'store'])->name('utils.key-value.store')->middleware('can:utl.settings.mg');
    Route::get('utils/key-value/create', [KeyValueCrudController::class, 'create'])->name('utils.key-value.create')->middleware('can:utl.settings.mg');
    Route::get('utils/key-value/{id}/edit', [KeyValueCrudController::class, 'edit'])->name('utils.key-value.edit')->middleware('can:utl.settings.mg');
    Route::put('utils/key-value/{id}', [KeyValueCrudController::class, 'update'])->name('utils.key-value.update')->middleware('can:utl.settings.mg');
    Route::post('utils/key-value/search', ['uses' => KeyValueCrudController::class.'@search', 'as' => 'utils.key-value.search', 'operation' => 'list']);
    Route::get('utils/key-value/{id}/details', ['uses' => KeyValueCrudController::class.'@showDetailsRow', 'as' => 'utils.key-value.details', 'operation' => 'list']);
});
