<?php

/**
 * Org (ORG) — Division (DIVN).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\Division\DivisionCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::crud('org/division', 'org.division', DivisionCrudController::class, ['index' => 'org.divn.vw', 'store' => 'org.divn.cr', 'create' => 'org.divn.cr', 'search' => 'org.divn.vw', 'destroy' => 'org.divn.dl', 'update' => 'org.divn.ed', 'showDetailsRow' => 'org.divn.vw', 'edit' => 'org.divn.ed']);   // DEC-151 #2   // index, store, create, search, destroy, update, details, edit
});
