<?php

/**
 * Utils (UTL) — Keyword master.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\KeywordMaster\KeywordMasterCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // =========== UTILS: KEYWORD MASTER ==========
    Route::get('utils/keyword-master', [KeywordMasterCrudController::class, 'index'])->name('utils.keyword-master.index')->middleware('can:utl.settings.vw');
    Route::post('utils/keyword-master', [KeywordMasterCrudController::class, 'store'])->name('utils.keyword-master.store')->middleware('can:utl.settings.mg');
    Route::get('utils/keyword-master/create', [KeywordMasterCrudController::class, 'create'])->name('utils.keyword-master.create')->middleware('can:utl.settings.mg');
    Route::get('utils/keyword-master/{id}/edit', [KeywordMasterCrudController::class, 'edit'])->name('utils.keyword-master.edit')->middleware('can:utl.settings.mg');
    Route::put('utils/keyword-master/{id}', [KeywordMasterCrudController::class, 'update'])->name('utils.keyword-master.update')->middleware('can:utl.settings.mg');
    Route::post('utils/keyword-master/search', ['uses' => KeywordMasterCrudController::class.'@search', 'as' => 'utils.keyword-master.search', 'operation' => 'list']);
    Route::get('utils/keyword-master/{id}/details', ['uses' => KeywordMasterCrudController::class.'@showDetailsRow', 'as' => 'utils.keyword-master.details', 'operation' => 'list']);
});
