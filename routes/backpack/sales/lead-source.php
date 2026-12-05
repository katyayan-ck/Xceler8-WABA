<?php

/**
 * Sales (SLS) — Lead source (LDSR).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Sales\LeadSource\LeadSourceCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // =========== LEAD SOURCE ===================
    Route::get('sales/lead-source', [LeadSourceCrudController::class, 'index'])->name('sales.lead-source.index')->middleware('can:sls.ldsr.vw');
    Route::get('sales/lead-source/create', [LeadSourceCrudController::class, 'create'])->name('sales.lead-source.create')->middleware('can:sls.ldsr.cr');
    Route::post('sales/lead-source', [LeadSourceCrudController::class, 'store'])->name('sales.lead-source.store')->middleware('can:sls.ldsr.cr');
    Route::get('sales/lead-source/{id}/edit', [LeadSourceCrudController::class, 'edit'])->name('sales.lead-source.edit')->middleware('can:sls.ldsr.ed');
    Route::put('sales/lead-source/{id}', [LeadSourceCrudController::class, 'update'])->name('sales.lead-source.update')->middleware('can:sls.ldsr.ed');
    Route::delete('sales/lead-source/{id}', [LeadSourceCrudController::class, 'destroy'])->name('sales.lead-source.destroy')->middleware('can:sls.ldsr.dl');
    Route::post('sales/lead-source/search', ['uses' => LeadSourceCrudController::class.'@search', 'as' => 'sales.lead-source.search', 'operation' => 'list'])->middleware('can:sls.ldsr.vw');
    Route::get('sales/lead-source/{id}/details', ['uses' => LeadSourceCrudController::class.'@showDetailsRow', 'as' => 'sales.lead-source.details', 'operation' => 'list'])->middleware('can:sls.ldsr.vw');
    Route::get('sales/lead-source/check-code', [LeadSourceCrudController::class, 'checkCode'])->name('sales.lead-source.check-code')->middleware('can:sls.ldsr.vw');   // DEC-106: look-ups were ungated
});
