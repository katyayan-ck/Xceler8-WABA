<?php

/**
 * Utils (UTL) — Templates (TPL, DEC-064).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\TemplateAdminController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Templates (DEC-064)
    Route::get('templates', [TemplateAdminController::class, 'index'])->name('utils.templates.index');
    Route::get('templates/create', [TemplateAdminController::class, 'edit'])->name('utils.templates.create');
    Route::get('templates/export', [TemplateAdminController::class, 'export'])->name('utils.templates.export');
    Route::post('templates/import', [TemplateAdminController::class, 'import'])->name('utils.templates.import');
    Route::post('templates', [TemplateAdminController::class, 'saveDraft'])->name('utils.templates.save');
    Route::get('templates/{id}', [TemplateAdminController::class, 'edit'])->whereNumber('id')->name('utils.templates.edit');
    Route::post('templates/versions/{versionId}/submit', [TemplateAdminController::class, 'submit'])->whereNumber('versionId')->name('utils.templates.submit');
    Route::post('templates/versions/{versionId}/approve', [TemplateAdminController::class, 'approve'])->whereNumber('versionId')->name('utils.templates.approve');
    Route::post('templates/versions/{versionId}/activate', [TemplateAdminController::class, 'activate'])->whereNumber('versionId')->name('utils.templates.activate');
    Route::post('templates/versions/{versionId}/preview', [TemplateAdminController::class, 'preview'])->whereNumber('versionId')->name('utils.templates.preview');
}, 'utils');
