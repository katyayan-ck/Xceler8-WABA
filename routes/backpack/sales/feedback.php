<?php

/**
 * Sales (SLS) — CRM Feedback (FDBK): the survey work-lists and the survey page (DEC-148); concerns: concerns.php (DEC-163).
 *
 * Surface: web (admin panel). Gates: `sls.fdbk.vw` (lists), `sls.fdbk.cr` (take a survey) — route + in-action. `{survey}` = enquiry | test-drive | cancelled-booking | vehicle-delivery.
 * Admin group: App\Support\Routing\AdminRoutes.
 */

use App\Http\Controllers\Admin\Sales\Feedback\CrmFeedbackController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    $surveys = 'enquiry|test-drive|cancelled-booking|vehicle-delivery';
    // DEC-163: the concerns moved to Concerns → Internal (routes/backpack/sales/concerns.php); old bookmarks land there
    Route::redirect('crm-sales/feedback/concerns', '/'.config('backpack.base.route_prefix', 'admin').'/crm-sales/concerns/internal/enquiry')->name('sales.feedback.concerns');
    Route::get('crm-sales/feedback/survey/{survey}', [CrmFeedbackController::class, 'index'])->where('survey', $surveys)
        ->name('sales.feedback.index')->middleware('can:sls.fdbk.vw');
    Route::get('crm-sales/feedback/survey/{survey}/{id}', [CrmFeedbackController::class, 'create'])->where('survey', $surveys)->whereNumber('id')
        ->name('sales.feedback.create')->middleware('can:sls.fdbk.cr');
    Route::post('crm-sales/feedback/survey/{survey}/{id}', [CrmFeedbackController::class, 'store'])->where('survey', $surveys)->whereNumber('id')
        ->name('sales.feedback.store')->middleware('can:sls.fdbk.cr');
});
