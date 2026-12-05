<?php

/**
 * IAM — Access map (DEC-179): change which permissions open an admin route at runtime, without code.
 *
 * Surface: web (admin panel, /admin/iam/access-map) only. Superadmin only (checked in every action; no permission row,
 * like Login As, DEC-117). Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Iam\AccessMapController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('access-map', [AccessMapController::class, 'index'])->name('iam.access-map.index');
    Route::post('access-map', [AccessMapController::class, 'save'])->name('iam.access-map.save');
    Route::post('access-map/reset', [AccessMapController::class, 'reset'])->name('iam.access-map.reset');
}, 'iam');
