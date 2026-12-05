<?php

/**
 * Org (ORG) — Department (DEPT).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\Department\DepartmentCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::crud('org/department', 'org.department', DepartmentCrudController::class, ['index' => 'org.dept.vw', 'store' => 'org.dept.cr', 'create' => 'org.dept.cr', 'search' => 'org.dept.vw', 'destroy' => 'org.dept.dl', 'update' => 'org.dept.ed', 'showDetailsRow' => 'org.dept.vw', 'edit' => 'org.dept.ed']);   // DEC-151 #2   // index, store, create, search, destroy, update, details, edit
});
