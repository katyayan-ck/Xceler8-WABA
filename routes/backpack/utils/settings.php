<?php

/**
 * Utils (UTL) — Settings screen (SETTINGS).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\SettingsAdminController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Settings
    Route::get('settings', [SettingsAdminController::class, 'index'])->name('utils.settings.index');
    Route::put('settings', [SettingsAdminController::class, 'update'])->name('utils.settings.update');
    Route::put('settings/{tab}/{section}', [SettingsAdminController::class, 'saveSection'])->name('utils.settings.section');   // DEC-091
    Route::post('settings/reset', [SettingsAdminController::class, 'reset'])->name('utils.settings.reset');
    Route::post('settings/image', [SettingsAdminController::class, 'image'])->name('utils.settings.image');   // DEC-083 image settings (branding.logo)
}, 'utils');
