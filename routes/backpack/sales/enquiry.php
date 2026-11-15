<?php

/**
 * Sales (SLS) — Enquiry (ENQR), WABA edition. Web only.
 * Owner 10-10 (DEC-128): no enquiry add / edit screens — enquiries change only through WhatsappEnquiryService.
 * Screens (owner 16-11): WhatsApp Campaign Enquiries, Unassigned Quick Enquiries and Unassigned Long Enquiries — the
 * main app's design and flow on demo data (DemoEnquiryListController), a read-only view page per row, and, in
 * enquiry-filter.php, the Enquiry Filter. Gates (in-action): sls.enqr.vw, sls.wcmp.mg or sls.wcmp.broadcast.
 */

use App\Http\Controllers\Admin\Sales\Enquiry\DemoEnquiryListController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // the old enquiry list URL and name lead to the Enquiry Filter (owner 09-10)
    Route::redirect('sales/enquiry', '/'.config('backpack.base.route_prefix').'/sales/enquiry-filter')->name('sales.enquiry.index');
    Route::get('sales/enquiry/whatsapp-campaign', [DemoEnquiryListController::class, 'whatsappCampaign'])->name('sales.enquiry.whatsapp-campaign');
    Route::get('sales/enquiry/unassigned-quick', [DemoEnquiryListController::class, 'unassignedQuick'])->name('sales.enquiry.unassigned-quick');
    Route::get('sales/enquiry/unassigned-long', [DemoEnquiryListController::class, 'unassignedLong'])->name('sales.enquiry.unassigned-long');
    Route::post('sales/enquiry/grid-data', [DemoEnquiryListController::class, 'data'])->name('sales.enquiry.grid-data');
    Route::get('sales/enquiry/demo/{key}/view', [DemoEnquiryListController::class, 'view'])->name('sales.enquiry.demo.view')
        ->where('key', '(demo|live)-[0-9]+');
});
