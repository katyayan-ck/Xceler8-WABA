<?php

/**
 * Vehicle (VEH) — Variant.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Vehicle\Variant\VariantCrudController;
use App\Http\Controllers\Admin\Vehicle\Variant\VariantStatusListController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('vehicle/variant/subsegments', [VariantCrudController::class, 'getSubSegments'])->name('vehicle.variant.get-sub-segments')->middleware('can:veh.var.vw');   // DEC-106: look-ups were ungated
    Route::get('vehicle/variant/models', [VariantCrudController::class, 'getModels'])->name('vehicle.variant.get-models')->middleware('can:veh.var.vw');   // DEC-106: look-ups were ungated
    if (class_exists(VariantStatusListController::class)) {   // DEC-355: the lists are not in the WABA edition
        // DEC-233: Incomplete / Inactive vehicle lists (registered before the CRUD set)
        Route::get('vehicle/variant/status/{list}', [VariantStatusListController::class, 'index'])->name('vehicle.variant.status')->whereIn('list', ['incomplete', 'inactive'])->middleware('can:veh.var.vw');
        Route::get('vehicle/variant/status/{list}/rows', [VariantStatusListController::class, 'rows'])->name('vehicle.variant.status-rows')->whereIn('list', ['incomplete', 'inactive'])->middleware('can:veh.var.vw');
        Route::get('vehicle/variant/status/{list}/export', [VariantStatusListController::class, 'export'])->name('vehicle.variant.status-export')->whereIn('list', ['incomplete', 'inactive'])->middleware('can:veh.var.vw');
        Route::post('vehicle/variant/status/{list}/import', [VariantStatusListController::class, 'import'])->name('vehicle.variant.status-import')->whereIn('list', ['incomplete', 'inactive'])->middleware('can:veh.var.ed');
        // DEC-240: the editable grid saves its edited rows (each vehicle its own values)
        Route::post('vehicle/variant/status/{list}/save', [VariantStatusListController::class, 'save'])->name('vehicle.variant.status-save')->whereIn('list', ['incomplete', 'inactive'])->middleware('can:veh.var.ed');
        Route::post('vehicle/variant/status/{list}/bulk', [VariantStatusListController::class, 'bulk'])->name('vehicle.variant.status-bulk')->whereIn('list', ['incomplete', 'inactive'])->middleware('can:veh.var.ed');
        Route::get('vehicle/variant/status-import/{id}', [VariantStatusListController::class, 'importStatus'])->name('vehicle.variant.status-import-status')->whereNumber('id')->middleware('can:veh.var.vw');
    }
    AdminRoutes::crud('vehicle/variant', 'vehicle.variant', VariantCrudController::class, ['index' => 'veh.var.vw', 'store' => 'veh.var.cr', 'create' => 'veh.var.cr', 'destroy' => 'veh.var.dl', 'update' => 'veh.var.ed', 'edit' => 'veh.var.ed']);   // index, store, create, search, destroy, update, details, edit
});
