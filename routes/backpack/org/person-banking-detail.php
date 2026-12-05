<?php

/**
 * Org (ORG) — Person banking detail.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\PersonBankingDetail\PersonBankingDetailCrudController;
use App\Support\Routing\AdminRoutes;

AdminRoutes::group(function () {
    // Standalone create / edit retired (id-based forms vs code-based schema, BUG-154): the list stays; old URLs go back to
    // the list; data via Users → Bulk import / Person screen (DEC-037).
    AdminRoutes::listOnly('org/person-banking-detail', 'org.person-banking-detail', PersonBankingDetailCrudController::class, ['index' => 'org.prsn.vw', 'search' => 'org.prsn.vw', 'showDetailsRow' => 'org.prsn.vw']);
});
