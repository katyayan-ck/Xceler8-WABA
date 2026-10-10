<?php

/**
 * Org (ORG) — Location (LOCN).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\Location\LocationCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::listOnly('org/location', 'org.location', LocationCrudController::class);   // index, store, create, search, destroy, update, details, edit
});
