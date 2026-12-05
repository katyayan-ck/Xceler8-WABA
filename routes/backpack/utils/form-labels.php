<?php

/**
 * Utils (UTL) — Form labels (DEC-212): overrides of the field labels of the language files.
 *
 * Surface: web (admin panel) only. Open with utl.settings.vw, change with utl.settings.mg. Admin group:
 * App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Utils\Platform\FormLabelController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('utils/form-labels', [FormLabelController::class, 'index'])->name('utils.form-labels.index')->middleware('can:utl.settings.vw');
    Route::post('utils/form-labels/{group}', [FormLabelController::class, 'save'])->where('group', '[a-z_]+')->name('utils.form-labels.save')->middleware('can:utl.settings.mg');
});
