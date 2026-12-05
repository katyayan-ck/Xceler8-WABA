<?php

/**
 * IAM — Permission.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Iam\Permission\PermissionCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('iam/permission/processes/{moduleCode}', [PermissionCrudController::class, 'getProcesses'])->name('iam.permission.get-processes')->middleware('can:iam.rbac.mg');   // DEC-106: look-ups were ungated
    // permission catalogue with descriptions (DEC-104): .xlsx out, edited descriptions back in
    Route::get('iam/permission/catalogue/export', [PermissionCrudController::class, 'exportCatalogue'])->name('iam.permission.catalogue.export')->middleware('can:iam.rbac.vw');
    Route::post('iam/permission/catalogue/import', [PermissionCrudController::class, 'importCatalogue'])->name('iam.permission.catalogue.import')->middleware('can:iam.rbac.mg');
    AdminRoutes::crud('iam/permission', 'iam.permission', PermissionCrudController::class, ['index' => 'iam.rbac.vw', 'store' => 'iam.rbac.mg', 'create' => 'iam.rbac.mg', 'destroy' => 'iam.rbac.mg', 'update' => 'iam.rbac.mg', 'edit' => 'iam.rbac.mg']);   // index, store, create, search, destroy, update, details, edit
});
