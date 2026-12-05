<?php

/**
 * Vehicle (VEH) — Segment (+ retired Brand URLs).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Vehicle\Segment\SegmentCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // ==================== VEHICLE: BRAND / COLOR / SEGMENT / SUB-SEGMENT / VARIANT ====================
    // Registered with the explicit 'operation' key throughout (not just where strictly needed) —
    // all 5 controllers rely on setupListOperation()/setupCreateOperation()/setupUpdateOperation()
    // hooks (in addition to redundant inline checks in the overridden action methods), and
    // search()/showDetailsRow() have NO inline override at all, relying solely on the hook. See
    // the project admin panel rules (Routes) and the bug log (git history of docs/bugs) BUG-064.
    // Brand retired for UAT: no xlr8_vehicle_brand table (BUG-009, DEC-038). Old URLs land on Segment.
    Route::redirect('vehicle/brand', '/'.config('backpack.base.route_prefix').'/vehicle/segment');
    Route::redirect('vehicle/brand/{any}', '/'.config('backpack.base.route_prefix').'/vehicle/segment')->where('any', '.*');
    AdminRoutes::crud('vehicle/segment', 'vehicle.segment', SegmentCrudController::class, ['index' => 'veh.seg.vw', 'store' => 'veh.seg.cr', 'create' => 'veh.seg.cr', 'destroy' => 'veh.seg.dl', 'update' => 'veh.seg.ed', 'edit' => 'veh.seg.ed']);   // index, store, create, search, destroy, update, details, edit
});
