<?php

/**
 * IAM — Modules.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Iam\Modules\ModulesCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    // ==================== STANDARD CRUD ROUTES ====================
    // ==================== IAM: MODULES / PERMISSION / PROCESS / ROLE ====================
    // Explicit registrations with the 'operation' key preserved throughout — all 4 controllers rely
    // on setupListOperation() etc. hooks (plus redundant inline checks in most action methods, but
    // NOT in search()/showDetailsRow(), which have no override at all). See BUG-064 /
    // the project admin panel rules (Routes).
    AdminRoutes::crud('iam/module', 'iam.module', ModulesCrudController::class, ['index' => 'iam.rbac.vw', 'store' => 'iam.rbac.mg', 'create' => 'iam.rbac.mg', 'destroy' => 'iam.rbac.mg', 'update' => 'iam.rbac.mg', 'edit' => 'iam.rbac.mg']);   // index, store, create, search, destroy, update, details, edit
});
