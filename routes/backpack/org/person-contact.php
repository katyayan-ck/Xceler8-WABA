<?php

/**
 * Org (ORG) — Person contact.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\PersonContact\PersonContactCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::crud('org/person-contact', 'org.person-contact', PersonContactCrudController::class, ['index' => 'org.prsn.vw', 'store' => 'org.prsn.cr', 'create' => 'org.prsn.cr', 'search' => 'org.prsn.vw', 'destroy' => 'org.prsn.dl', 'update' => 'org.prsn.ed', 'showDetailsRow' => 'org.prsn.vw', 'edit' => 'org.prsn.ed']);   // index, store, create, search, destroy, update, details, edit
});
