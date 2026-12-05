<?php

/**
 * Sales (SLS) — Lead (LEAD).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Sales\Lead\LeadCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // ==================== LEAD ====================
    Route::get('sales/lead', [LeadCrudController::class, 'index'])->name('sales.lead.index')->middleware('can:sls.lead.vw');
    Route::get('sales/lead/create', [LeadCrudController::class, 'create'])->name('sales.lead.create')->middleware('can:sls.lead.cr');
    Route::post('sales/lead', [LeadCrudController::class, 'store'])->name('sales.lead.store')->middleware('can:sls.lead.cr');
    Route::get('sales/lead/{id}/edit', [LeadCrudController::class, 'edit'])->name('sales.lead.edit')->middleware('can:sls.lead.ed');
    Route::put('sales/lead/{id}', [LeadCrudController::class, 'update'])->name('sales.lead.update')->middleware('can:sls.lead.ed');
    Route::delete('sales/lead/{id}', [LeadCrudController::class, 'destroy'])->name('sales.lead.destroy')->middleware('can:sls.lead.dl');

    // 'operation' => 'list' so Backpack runs setupListOperation() (columns) before search / details — BUG-168
    Route::post('sales/lead/search', ['uses' => LeadCrudController::class.'@search', 'as' => 'sales.lead.search', 'operation' => 'list'])->middleware('can:sls.lead.vw');
    Route::get('sales/lead/{id}/details', ['uses' => LeadCrudController::class.'@showDetailsRow', 'as' => 'sales.lead.details', 'operation' => 'list'])->middleware('can:sls.lead.vw');
    Route::get('sales/lead/models/{segmentCode}', [LeadCrudController::class, 'getModels'])->name('sales.lead.get-models')->middleware('can:sls.lead.vw');   // DEC-106: look-ups were ungated
    Route::get('sales/lead/variants/{modelCode}', [LeadCrudController::class, 'getVariants'])->name('sales.lead.get-variants')->middleware('can:sls.lead.vw');   // DEC-106: look-ups were ungated
    Route::get('sales/lead/colors/{variantCode}', [LeadCrudController::class, 'getColors'])->name('sales.lead.get-colors')->middleware('can:sls.lead.vw');   // DEC-106: look-ups were ungated
});
