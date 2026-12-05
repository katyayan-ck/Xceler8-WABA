<?php

/**
 * Org (ORG) — User bulk import / export / bulk edit (DEC-089; the users & RBAC workbook DEC-040 stays as export/rbac).
 *
 * Surface: web (admin panel) only. Moved from routes/web.php (W19c). Admin group: App\Support\Routing\AdminRoutes
 * (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\User\UserBulkEditController;
use App\Http\Controllers\Admin\Org\User\UserImportExportController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Bulk import and the users workbook (DEC-089); the users & RBAC workbook (DEC-040) stays as
    // export/rbac. The old export and import/export history were removed (BUG-043, BUG-158).
    Route::get('import', [UserImportExportController::class, 'showImportForm'])->name('org.user.import')->middleware('can:org.user.im');
    Route::post('import', [UserImportExportController::class, 'import'])->name('org.user.import.process')->middleware('can:org.user.im');
    Route::get('import/template', [UserImportExportController::class, 'downloadTemplate'])->name('org.user.import.template')->middleware('can:org.user.im');
    Route::get('export', [UserImportExportController::class, 'export'])->name('org.user.export')->middleware('can:org.user.ex');
    // export/rbac (the DEC-040 users & RBAC workbook) retired with its importers — DEC-216 / D-09

    // Bulk create / edit grid (DEC-089 Phase C) — same write path as the workbook.
    Route::get('bulk', [UserBulkEditController::class, 'index'])->name('org.user.bulk')->middleware('can:org.user.im');
    Route::get('bulk/data', [UserBulkEditController::class, 'data'])->name('org.user.bulk.data')->middleware('can:org.user.im');
    Route::post('bulk', [UserBulkEditController::class, 'save'])->name('org.user.bulk.save')->middleware('can:org.user.im');
}, 'org/user');
