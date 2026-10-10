<?php

/**
 * Vehicle (VEH) — Variant.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Vehicle\Variant\VariantCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('vehicle/variant/subsegments', [VariantCrudController::class, 'getSubSegments'])->name('vehicle.variant.get-sub-segments')->middleware('can:veh.var.vw');   // DEC-106: look-ups were ungated
    Route::get('vehicle/variant/models', [VariantCrudController::class, 'getModels'])->name('vehicle.variant.get-models')->middleware('can:veh.var.vw');   // DEC-106: look-ups were ungated
    AdminRoutes::listOnly('vehicle/variant', 'vehicle.variant', VariantCrudController::class, ['index' => 'veh.var.vw', 'store' => 'veh.var.cr', 'create' => 'veh.var.cr', 'destroy' => 'veh.var.dl', 'update' => 'veh.var.ed', 'edit' => 'veh.var.ed']);   // index, store, create, search, destroy, update, details, edit
});
