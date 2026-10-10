<?php

/**
 * Vehicle (VEH) — Sub-segment.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Vehicle\SubSegment\SubSegmentCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    AdminRoutes::listOnly('vehicle/sub-segment', 'vehicle.sub-segment', SubSegmentCrudController::class, ['index' => 'veh.seg.vw', 'store' => 'veh.seg.cr', 'create' => 'veh.seg.cr', 'destroy' => 'veh.seg.dl', 'update' => 'veh.seg.ed', 'edit' => 'veh.seg.ed']);   // index, store, create, search, destroy, update, details, edit
    Route::get('vehicle/sub-segment/sub-segments/{segmentCode}', [SubSegmentCrudController::class, 'getSubSegmentsBySegment'])->name('vehicle.sub-segment.get-sub-segments')->middleware('can:veh.seg.vw');   // DEC-106: look-ups were ungated
});
