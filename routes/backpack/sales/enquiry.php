<?php

/**
 * Sales (SLS) — Enquiry (ENQR): CRUD, lists, look-ups, exchange / finance enquiries, OTF, import.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Import\SalesImportController;
use App\Http\Controllers\Admin\Sales\Enquiry\EnquiryCrudController;
use App\Services\Sales\Booking\BookingExchangeService;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Import / Status (the import hubs are not in the WABA edition, DEC-355)
    if (class_exists(SalesImportController::class)) {
        Route::post('sales/enquiry/import', [SalesImportController::class, 'importEnquiries'])->name('sales.enquiry.import')->middleware('can:sls.enqr.im');
        Route::get('sales/enquiry/import/status/{id}', [SalesImportController::class, 'importStatus'])->name('sales.enquiry.import.status')->middleware('can:sls.enqr.vw');
        Route::get('sales/enquiry/import/history', [SalesImportController::class, 'importHistory'])->name('sales.enquiry.import.history')->middleware('can:sls.enqr.vw');
    }

    // =========== ENQUIRY ========================
    // Core CRUD (previously via Route::crud('enquiry', ...), registered explicitly here — see
    // the project admin panel rules; Route::crud() can't produce a slash-separated URL alongside a
    // dot-separated route name from a single $name argument, confirmed during batch 30).
    Route::get('sales/enquiry', [EnquiryCrudController::class, 'index'])->name('sales.enquiry.index')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/create', [EnquiryCrudController::class, 'create'])->name('sales.enquiry.create')->middleware('can:sls.enqr.cr');
    Route::post('sales/enquiry', [EnquiryCrudController::class, 'store'])->name('sales.enquiry.store')->middleware('can:sls.enqr.cr');
    Route::get('sales/enquiry/{id}/edit', [EnquiryCrudController::class, 'edit'])->name('sales.enquiry.edit')->middleware('can:sls.enqr.ed');
    Route::put('sales/enquiry/{id}', [EnquiryCrudController::class, 'update'])->name('sales.enquiry.update')->middleware('can:sls.enqr.ed');
    Route::delete('sales/enquiry/{id}', [EnquiryCrudController::class, 'destroy'])->name('sales.enquiry.destroy')->middleware('can:sls.enqr.dl');

    // BUG-094: search()/showDetailsRow() delegate to Backpack's own ListOperation trait methods
    // (traitSearch()/traitShowDetailsRow()), which only run setupListOperation() — and therefore
    // only pick up setListView('admin.sales.enquiry.list') — when the route carries the 'operation' key.
    // Same class of bug as BUG-064/BUG-091; see the bug log (git history of docs/bugs).
    Route::post('sales/enquiry/search', ['uses' => EnquiryCrudController::class.'@search', 'as' => 'sales.enquiry.search', 'operation' => 'list'])->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/{id}/details', ['uses' => EnquiryCrudController::class.'@showDetailsRow', 'as' => 'sales.enquiry.details', 'operation' => 'list'])->middleware('can:sls.enqr.vw');

    // Data / Export — 'grid-data' and 'export' are the real, working data()/export() methods;
    // 'grid-data-legacy'/'export-legacy' are BUG-046's confirmed-broken gridData()/exportData()
    // methods, kept registered (still broken) only because they existed before, not because they
    // work — do not treat their presence as confirmation they're functional.
    Route::post('sales/enquiry/grid-data', [EnquiryCrudController::class, 'data'])->name('sales.enquiry.grid-data')->middleware('can:sls.enqr.vw');
    Route::match(['get', 'post'], 'sales/enquiry/grid-data-legacy', [EnquiryCrudController::class, 'gridData'])->name('sales.enquiry.grid-data-legacy');
    Route::get('sales/enquiry/export', [EnquiryCrudController::class, 'export'])->name('sales.enquiry.export')->middleware('can:sls.enqr.ex');
    Route::get('sales/enquiry/export-legacy', [EnquiryCrudController::class, 'exportData'])->name('sales.enquiry.export-legacy');

    // AJAX Lookups for Enquiry
    Route::get('sales/enquiry/variants/{modelCode}', [EnquiryCrudController::class, 'getVariants'])->name('sales.enquiry.get-variants')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/colors/{variantCode}', [EnquiryCrudController::class, 'getColors'])->name('sales.enquiry.get-colors')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/models/{segmentCode}', [EnquiryCrudController::class, 'getModels'])->name('sales.enquiry.get-models')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/sales-consultants', [EnquiryCrudController::class, 'getSalesConsultants'])->name('sales.enquiry.get-sales-consultants')->middleware('can:sls.enqr.vw');

    // See the bug log (git history of docs/bugs) BUG-058: was registered at 'admin/master/{keyword}/{parent}' inside
    // a group already prefixed with 'admin', producing a literal 'admin/admin/master/...' URL —
    // fixed as part of this move since it's the same line being renamed anyway.
    Route::get('sales/enquiry/master/{keyword}/{parent}', [EnquiryCrudController::class, 'getKeywordValues'])->name('sales.enquiry.master-keyword-values')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/locations/{branchCode}', [EnquiryCrudController::class, 'getLocations'])->name('sales.enquiry.locations')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/reference-users', [EnquiryCrudController::class, 'getReferenceUsers'])->name('sales.enquiry.reference-users')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/check-duplicate', [EnquiryCrudController::class, 'checkDuplicateEnquiry'])->name('sales.enquiry.check-duplicate')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/location-by-pincode', [EnquiryCrudController::class, 'locationByPincode'])->name('sales.enquiry.location-by-pincode')->middleware('can:sls.enqr.vw');

    // Specialized Enquiry Listings
    Route::get('sales/enquiry/xceler8', [EnquiryCrudController::class, 'xceler8List'])->name('sales.enquiry.xceler8')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/pending-in-dms', [EnquiryCrudController::class, 'pendingInDmsList'])->name('sales.enquiry.pending-in-dms')->middleware('can:sls.enqr.vw');   // DEC-171
    Route::get('sales/enquiry/hyperlocal', [EnquiryCrudController::class, 'hyperlocalList'])->name('sales.enquiry.hyperlocal')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/reference', [EnquiryCrudController::class, 'referenceList'])->name('sales.enquiry.reference')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/virtual-number', [EnquiryCrudController::class, 'virtualNumberList'])->name('sales.enquiry.virtual-number')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/whatsapp-campaign', [EnquiryCrudController::class, 'whatsappCampaignList'])->name('sales.enquiry.whatsapp-campaign')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/assigned-long', [EnquiryCrudController::class, 'assignedLongList'])->name('sales.enquiry.assigned-long')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/unassigned-long', [EnquiryCrudController::class, 'unassignedLongList'])->name('sales.enquiry.unassigned-long')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/assigned-quick', [EnquiryCrudController::class, 'assignedQuickList'])->name('sales.enquiry.assigned-quick')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/unassigned-quick', [EnquiryCrudController::class, 'unassignedQuickList'])->name('sales.enquiry.unassigned-quick')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/duplicate', [EnquiryCrudController::class, 'duplicateEnquiryList'])->name('sales.enquiry.duplicate')->middleware('can:sls.enqr.vw');
    Route::get('crm-sales/verifications/lost-enquiries', [EnquiryCrudController::class, 'lostEnquiriesList'])->name('sales.enquiry.lost')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/{id}/view', [EnquiryCrudController::class, 'showEnquiry'])->name('sales.enquiry.view')->middleware('can:sls.enqr.vw');
    // DEC-131 (dev/krishan): CRM feedback — new enquiries
    Route::get('crm-sales/feedback/new-enquiry', [EnquiryCrudController::class, 'newEnquiryFeedbackList'])->name('crm-sales.feedback.new-enquiry')->middleware('can:sls.enqr.vw');

    // 'pending'/'erroneous' point at BUG-046's confirmed-broken pendingList()/erroneousList() methods.
    // sales.enquiry.pending removed: pendingList() never existed and nothing links to it (DEC-020).
    // sales.enquiry.erroneous removed: erroneousList() never existed; hidden until Track B (DEC-023).
    // Reference Forms
    Route::get('sales/enquiry/reference/create', [EnquiryCrudController::class, 'createReference'])->name('sales.enquiry.reference.create')->middleware('can:sls.enqr.cr');
    Route::post('sales/enquiry/reference/store', [EnquiryCrudController::class, 'storeReference'])->name('sales.enquiry.reference.store')->middleware('can:sls.enqr.cr');

    // =========================================================
    // EXCHANGE & SCRAPPAGE ENQUIRY ROUTES
    // =========================================================
    Route::get('sales/enquiry/exchange/int-in-exchange', [EnquiryCrudController::class, 'exchangeEnquiryList'])->name('sales.enquiry.exchange.int-in-exchange')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/exchange/int-in-scrappage', [EnquiryCrudController::class, 'scrappageEnquiryList'])->name('sales.enquiry.exchange.int-in-scrappage')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/exchange/not-interested', [EnquiryCrudController::class, 'exchangeNotInterestedList'])->name('sales.enquiry.exchange.not-interested')->middleware('can:sls.enqr.vw');
    if (class_exists(BookingExchangeService::class)) {   // DEC-355: the exchange form uses the booking module, absent in the WABA edition
        Route::get('sales/enquiry/exchange/{id}/edit', [EnquiryCrudController::class, 'exchangeEnquiryEdit'])->name('sales.enquiry.exchange.edit')->middleware('can:sls.enqr.ed');
        Route::post('sales/enquiry/{id}/exchange-update', [EnquiryCrudController::class, 'exchangeEnquiryUpdate'])->name('sales.enquiry.exchange.update')->middleware('can:sls.enqr.ed');
        Route::get('sales/enquiry/exchange/{id}/view', [EnquiryCrudController::class, 'exchangeEnquiryView'])->name('sales.enquiry.exchange.view')->middleware('can:sls.enqr.vw');
    }

    // =========================================================
    // FINANCE ENQUIRY ROUTES
    // =========================================================
    Route::get('sales/enquiry/finance/int-in-finance', [EnquiryCrudController::class, 'financeEnquiryList'])->name('sales.enquiry.finance.int-in-finance')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/finance/not-interested', [EnquiryCrudController::class, 'financeNotInterestedList'])->name('sales.enquiry.finance.not-interested')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/finance/{id}/edit', [EnquiryCrudController::class, 'financeEnquiryEdit'])->name('sales.enquiry.finance.edit')->middleware('can:sls.enqr.ed');
    Route::put('sales/enquiry/finance/{id}/update', [EnquiryCrudController::class, 'financeEnquiryUpdate'])->name('sales.enquiry.finance.update')->middleware('can:sls.enqr.ed');
    Route::get('sales/enquiry/finance/{id}/view', [EnquiryCrudController::class, 'financeEnquiryView'])->name('sales.enquiry.finance.view')->middleware('can:sls.enqr.vw');

    // =========== TEST DRIVE =====================
    // =========== ENQUIRY: OTF BOOKINGS ===========
    // (hyperlocal was a duplicate of the registration above, removed)
    Route::get('sales/enquiry/otf-bookings', [EnquiryCrudController::class, 'otfBookingsList'])
        ->name('sales.enquiry.otf-bookings')->middleware('can:sls.enqr.vw');
    Route::get('sales/enquiry/otf-bookings/{id}/show', [EnquiryCrudController::class, 'showOtf'])->name('sales.enquiry.otf.show')->middleware('can:sls.enqr.vw');
});
