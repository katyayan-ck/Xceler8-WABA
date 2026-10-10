<?php

/**
 * Sales (SLS) — Enquiry (ENQR), lite edition. Web only.
 * Owner 10-10 (DEC-128): no enquiry add / edit / view screens — enquiries change only through WhatsappEnquiryService.
 * Screens: the "WhatsApp Campaign Enquiries" listing (a plain paginated grid) and, in enquiry-filter.php, the Enquiry
 * Filter. Gates (in-action): sls.enqr.vw, sls.wcmp.mg or sls.wcmp.broadcast.
 */

use App\Http\Controllers\Admin\Sales\Enquiry\WhatsappEnquiryController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // the old enquiry list URL and name lead to the Enquiry Filter (owner 09-10)
    Route::redirect('sales/enquiry', '/'.config('backpack.base.route_prefix').'/sales/enquiry-filter')->name('sales.enquiry.index');
    Route::get('sales/enquiry/whatsapp-campaign', [WhatsappEnquiryController::class, 'index'])->name('sales.enquiry.whatsapp-campaign');
    Route::post('sales/enquiry/whatsapp-campaign/data', [WhatsappEnquiryController::class, 'data'])->name('sales.enquiry.whatsapp-campaign.data');
});
