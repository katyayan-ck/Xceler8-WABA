<?php

/**
 * Org (ORG) — Designation (DESG) + its permissions.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\Designation\DesignationCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    AdminRoutes::crud('org/designation', 'org.designation', DesignationCrudController::class, ['index' => 'org.desg.vw', 'store' => 'org.desg.cr', 'create' => 'org.desg.cr', 'search' => 'org.desg.vw', 'destroy' => 'org.desg.dl', 'update' => 'org.desg.ed', 'showDetailsRow' => 'org.desg.vw', 'edit' => 'org.desg.ed']);   // DEC-151 #2   // index, store, create, search, destroy, update, details, edit
    Route::put('org/designation/{id}/permissions', ['uses' => DesignationCrudController::class.'@updatePermissions', 'as' => 'org.designation.permissions', 'operation' => 'update'])->middleware('can:org.desg.ed');   // DEC-151 #2
});
