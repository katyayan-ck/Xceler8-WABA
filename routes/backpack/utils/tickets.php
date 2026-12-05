<?php

/**
 * Utils (UTL) — Tickets (TCKT, DEC-062).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\TicketController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Tickets (DEC-062)
    Route::get('tickets', [TicketController::class, 'index'])->name('utils.tickets.index')->middleware('can:utl.tckt.vw');
    Route::get('tickets/create', [TicketController::class, 'create'])->name('utils.tickets.create')->middleware('can:utl.tckt.cr');
    Route::get('tickets/report', [TicketController::class, 'report'])->name('utils.tickets.report')->middleware('can:utl.tckt.rp');
    Route::post('tickets', [TicketController::class, 'store'])->name('utils.tickets.store')->middleware('can:utl.tckt.cr');
    Route::get('tickets/{id}', [TicketController::class, 'show'])->whereNumber('id')->name('utils.tickets.show');
    Route::put('tickets/{id}', [TicketController::class, 'update'])->whereNumber('id')->name('utils.tickets.update');
    Route::post('tickets/{id}/transition', [TicketController::class, 'transition'])->whereNumber('id')->name('utils.tickets.transition');
    Route::post('tickets/{id}/remark', [TicketController::class, 'remark'])->whereNumber('id')->name('utils.tickets.remark');
}, 'utils');
