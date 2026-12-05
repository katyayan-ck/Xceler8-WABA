<?php

/**
 * Utils (UTL) — Workbook headers (DEC-212): the import / export column registry of the registry sheets (FRS 05).
 *
 * Surface: web (admin panel) only. Open with utl.settings.vw, change with utl.settings.mg. Admin group:
 * App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Utils\Platform\WorkbookHeaderController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('utils/workbook-headers', [WorkbookHeaderController::class, 'index'])->name('utils.workbook-headers.index')->middleware('can:utl.settings.vw');
    Route::put('utils/workbook-headers/{id}', [WorkbookHeaderController::class, 'update'])->whereNumber('id')->name('utils.workbook-headers.update')->middleware('can:utl.settings.mg');
});
