<?php

/**
 * Sales (SLS) — Test Drive (part of the Enquiry process, ENQR), restored from the Sales team build (DEC-131).
 *
 * Surface: web (admin panel) only. Gates: the enquiry permissions (`sls.enqr.vw` view, `sls.enqr.cr` schedule,
 * `sls.enqr.ed` update), checked in-action too. Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Sales\TestDrive\TestDriveCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('sales/test-drive', [TestDriveCrudController::class, 'index'])->name('sales.test-drive.index')->middleware('can:sls.enqr.vw');
    Route::get('sales/test-drive/create', [TestDriveCrudController::class, 'create'])->name('sales.test-drive.create')->middleware('can:sls.enqr.cr');
    Route::post('sales/test-drive', [TestDriveCrudController::class, 'store'])->name('sales.test-drive.store')->middleware('can:sls.enqr.cr');
    Route::get('sales/test-drive/{id}/edit', [TestDriveCrudController::class, 'edit'])->name('sales.test-drive.edit')->middleware('can:sls.enqr.ed');
    Route::put('sales/test-drive/{id}', [TestDriveCrudController::class, 'update'])->name('sales.test-drive.update')->middleware('can:sls.enqr.ed');
    Route::post('sales/test-drive/search', ['uses' => TestDriveCrudController::class.'@search', 'as' => 'sales.test-drive.search', 'operation' => 'list'])->middleware('can:sls.enqr.vw');
    Route::get('sales/test-drive/{id}/details', ['uses' => TestDriveCrudController::class.'@showDetailsRow', 'as' => 'sales.test-drive.details', 'operation' => 'list'])->middleware('can:sls.enqr.vw');
    // the Sales team's build used /admin/testdrive
    Route::redirect('testdrive', '/'.config('backpack.base.route_prefix').'/sales/test-drive');
});
