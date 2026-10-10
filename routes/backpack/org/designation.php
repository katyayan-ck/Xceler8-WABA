<?php

/**
 * Org (ORG) — Designation (DESG), lite edition (owner 10-10, to-do 1.23): read-only list only; create / edit /
 * permission routes removed — designations and their permissions are managed in the main application.
 *
 * Surface: web (admin panel) only. Admin group and CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\Designation\DesignationCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::listOnly('org/designation', 'org.designation', DesignationCrudController::class);   // index, search, details (+ create / edit redirect to the list)
});
