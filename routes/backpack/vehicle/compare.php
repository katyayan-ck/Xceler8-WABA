<?php

/**
 * Vehicle (VEH) — Compare (CMPR) — DEC-092.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Vehicle\Content\VehicleCompareController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('vehicle/compare', [VehicleCompareController::class, 'index'])->name('vehicle.compare')->middleware('can:veh.cmpr.vw');
});
