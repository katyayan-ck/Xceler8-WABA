<?php

/**
 * Vehicle (VEH) — Model.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Vehicle\Model\VehicleModelCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // ==================== VEHICLE MODEL (Manual Routes, no Operation traits) ====================
    Route::get('vehicle/model', [VehicleModelCrudController::class, 'index'])->name('vehicle.model.index')->middleware('can:veh.mdl.vw');

    // 'destroy' is a dead route — no destroy() method exists, no DeleteOperation trait used. See
    // BUG-012 (pre-existing, documented, not fixed here — kept registered
    // under the new URL to preserve exact prior behavior).
    // vehicle.model.destroy removed: no destroy() and no delete button (DEC-020).
    Route::get('vehicle/model/sub-segments/{segmentCode}', [VehicleModelCrudController::class, 'getSubSegmentsBySegment'])->name('vehicle.model.get-sub-segments')->middleware('can:veh.mdl.vw');   // DEC-106: look-ups were ungated
});
