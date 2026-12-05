<?php

/**
 * Org (ORG) — Employee (EMPL).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 * DEC-213: create / edit / delete again (BUG-154's id-based forms replaced by a form over EmployeeService); the
 * `org.user.*` holders get in through OR doors (config/access_or.php) for now.
 */

use App\Http\Controllers\Admin\Org\Employee\EmployeeCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // before the {id} routes: the person picker of the new-employee form
    Route::get('org/employee/persons', [EmployeeCrudController::class, 'persons'])->name('org.employee.persons')->middleware('can:org.empl.cr');
    AdminRoutes::crud('org/employee', 'org.employee', EmployeeCrudController::class, [
        'index' => 'org.empl.vw', 'search' => 'org.empl.vw', 'showDetailsRow' => 'org.empl.vw',
        'create' => 'org.empl.cr', 'store' => 'org.empl.cr', 'edit' => 'org.empl.ed', 'update' => 'org.empl.ed',
        'destroy' => 'org.empl.dl',
    ]);
});
