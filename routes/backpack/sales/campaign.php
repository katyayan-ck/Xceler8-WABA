<?php

/**
 * Sales (SLS) — Campaign (CMPN).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Sales\Campaign\CampaignCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // =========== CAMPAIGN ========================
    Route::get('sales/campaign', [CampaignCrudController::class, 'index'])->name('sales.campaign.index')->middleware('can:sls.cmpn.vw');
    Route::get('sales/campaign/create', [CampaignCrudController::class, 'create'])->name('sales.campaign.create')->middleware('can:sls.cmpn.cr');
    Route::post('sales/campaign', [CampaignCrudController::class, 'store'])->name('sales.campaign.store')->middleware('can:sls.cmpn.cr');
    Route::get('sales/campaign/{id}/edit', [CampaignCrudController::class, 'edit'])->name('sales.campaign.edit')->middleware('can:sls.cmpn.ed');
    Route::put('sales/campaign/{id}', [CampaignCrudController::class, 'update'])->name('sales.campaign.update')->middleware('can:sls.cmpn.ed');
    Route::delete('sales/campaign/{id}', [CampaignCrudController::class, 'destroy'])->name('sales.campaign.destroy')->middleware('can:sls.cmpn.dl');
    Route::get('sales/campaign/models/{segmentCode}', [CampaignCrudController::class, 'getModels'])->name('sales.campaign.get-models')->middleware('can:sls.cmpn.vw');   // DEC-106: look-ups were ungated
    Route::get('sales/campaign/locations/{branchCode}', [CampaignCrudController::class, 'getLocations'])->name('sales.campaign.get-locations')->middleware('can:sls.cmpn.vw');   // DEC-106: look-ups were ungated
});
