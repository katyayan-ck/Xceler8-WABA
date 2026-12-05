<?php

use App\Http\Controllers\Admin\Sales\Feedback\ConcernController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Sales (SLS) — Concerns (CNCN), Internal: concerns raised by CRM feedback calls (DEC-163).
 *
 * Surface: web (admin panel). Gates: `sls.cncn.vw` (lists, concern page), `sls.cncn.ed` (close) — route + in-action.
 * Remarks, files and calls go through the platform routes (Chat / Docs / Telephony; the concern's `chatCanRemark()`
 * needs `sls.cncn.ed`). `{stage}` = enquiry | test-drive | cancelled-booking | vehicle-delivery.
 * Admin group: App\Support\Routing\AdminRoutes.
 */
AdminRoutes::group(function () {
    Route::get('crm-sales/concerns/internal/{stage}', [ConcernController::class, 'index'])->where('stage', 'enquiry|test-drive|cancelled-booking|vehicle-delivery')
        ->name('sales.concerns.index')->middleware('can:sls.cncn.vw');
    Route::get('crm-sales/concerns/{id}', [ConcernController::class, 'show'])->whereNumber('id')
        ->name('sales.concerns.show')->middleware('can:sls.cncn.vw');
    Route::post('crm-sales/concerns/{id}/close', [ConcernController::class, 'close'])->whereNumber('id')
        ->name('sales.concerns.close')->middleware('can:sls.cncn.ed');
});
