<?php

/**
 * Core — Dashboard, widgets and the coming-soon page.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\DashboardController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('home', [DashboardController::class, 'index'])->name('backpack.dashboard.home');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('backpack.dashboard');
    Route::get('dashboard/widget/{key}', [DashboardController::class, 'widget'])->where('key', '[a-z_]+')->name('dashboard.widget');   // DEC-072
    Route::view('coming-soon', 'admin.coming-soon')->name('admin.coming-soon');   // DEC-095 #8 (D13): menu items not built yet
});
