<?php

/**
 * Org (ORG) — Vertical.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\Vertical\VerticalCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::crud('org/vertical', 'org.vertical', VerticalCrudController::class, ['index' => 'org.vert.vw', 'store' => 'org.vert.cr', 'create' => 'org.vert.cr', 'search' => 'org.vert.vw', 'destroy' => 'org.vert.dl', 'update' => 'org.vert.ed', 'showDetailsRow' => 'org.vert.vw', 'edit' => 'org.vert.ed']);   // DEC-151 #2   // index, store, create, search, destroy, update, details, edit
});
