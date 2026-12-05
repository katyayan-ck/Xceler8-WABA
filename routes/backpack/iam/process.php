<?php

/**
 * IAM — Process.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Iam\Process\ProcessCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::crud('iam/process', 'iam.process', ProcessCrudController::class, ['index' => 'iam.rbac.vw', 'store' => 'iam.rbac.mg', 'create' => 'iam.rbac.mg', 'destroy' => 'iam.rbac.mg', 'update' => 'iam.rbac.mg', 'edit' => 'iam.rbac.mg']);   // index, store, create, search, destroy, update, details, edit
});
