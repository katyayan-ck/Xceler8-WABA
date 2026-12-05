<?php

/**
 * System (SYS) — Audit log (to-do S14, DEC-108): who changed which master, user or setting, old → new. Read-only.
 *
 * Surface: web (admin panel, /admin/system/…) only. Gate `sys.audt.vw` on the route and inline (W19c).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\System\AuditLogController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('audit-log', [AuditLogController::class, 'index'])->middleware('can:sys.audt.vw')->name('system.audit-log.index');
}, 'system');
