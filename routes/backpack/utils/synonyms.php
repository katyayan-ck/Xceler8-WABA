<?php

/**
 * Utils (UTL) — Synonyms (DEC-212): the alternate spellings resolved before master look-ups (FRS 04).
 *
 * Surface: web (admin panel) only. Open with utl.settings.vw, change with utl.settings.mg. Admin group:
 * App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Utils\Platform\SynonymAdminController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('utils/synonyms', [SynonymAdminController::class, 'index'])->name('utils.synonyms.index')->middleware('can:utl.settings.vw');
    Route::post('utils/synonyms', [SynonymAdminController::class, 'save'])->name('utils.synonyms.save')->middleware('can:utl.settings.mg');
    Route::post('utils/synonyms/remove', [SynonymAdminController::class, 'remove'])->name('utils.synonyms.remove')->middleware('can:utl.settings.mg');
});
