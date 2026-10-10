<?php

/**
 * Org (ORG) — User, lite edition (owner 10-10, to-do 1.23): read-only list only (`org.user.vw`); create / edit / view /
 * import / bulk / status routes removed — users are managed in the main application.
 *
 * Surface: web (admin panel) only. Admin group and CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\User\UserCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    AdminRoutes::listOnly('org/user', 'org.user', UserCrudController::class, ['index' => 'org.user.vw', 'search' => 'org.user.vw', 'showDetailsRow' => 'org.user.vw']);   // index, search, details (+ create / edit redirect to the list)
});
