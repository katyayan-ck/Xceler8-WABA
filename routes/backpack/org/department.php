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
    AdminRoutes::listOnly('org/department', 'org.department', DepartmentCrudController::class);   // index, store, create, search, destroy, update, details, edit
});
