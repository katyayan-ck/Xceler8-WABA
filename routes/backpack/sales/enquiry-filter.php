<?php

/**
 * Sales (SLS) — WhatsApp campaign (WCMP): the Enquiry Filter page and the saved filters (DEC-123, lite). Web only; the
 * WhatsApp campaign module reads saved filters in code through EnquiryAudienceService (no API).
 * Gates (owner 09-10): page / data / facets = sls.enqr.vw, sls.wcmp.mg or sls.wcmp.broadcast (in-action); save / update /
 * delete = sls.wcmp.mg.
 */

use App\Http\Controllers\Admin\Sales\Enquiry\EnquiryFilterController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('sales/enquiry-filter', [EnquiryFilterController::class, 'index'])->name('sales.enquiry-filter.index');
    Route::post('sales/enquiry-filter/data', [EnquiryFilterController::class, 'data'])->name('sales.enquiry-filter.data');
    Route::post('sales/enquiry-filter/facets', [EnquiryFilterController::class, 'facets'])->name('sales.enquiry-filter.facets');
    Route::post('sales/enquiry-filter', [EnquiryFilterController::class, 'store'])->name('sales.enquiry-filter.store')->middleware('can:sls.wcmp.mg');
    Route::put('sales/enquiry-filter/{id}', [EnquiryFilterController::class, 'update'])->whereNumber('id')->name('sales.enquiry-filter.update')->middleware('can:sls.wcmp.mg');
    Route::delete('sales/enquiry-filter/{id}', [EnquiryFilterController::class, 'destroy'])->whereNumber('id')->name('sales.enquiry-filter.destroy')->middleware('can:sls.wcmp.mg');
});
