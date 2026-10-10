<?php

use App\Http\Controllers\Admin\PerformanceController;
use App\Http\Controllers\CspReportController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// DEC-111: browsers post CSP violation reports here without a session token — public, throttled, logs only
Route::post('csp-report', CspReportController::class)->withoutMiddleware([ValidateCsrfToken::class])->middleware('throttle:60,1')->name('csp.report');

// 1.9: the site root opens the admin (it used to show Laravel's default welcome page)
Route::redirect('/', '/'.config('backpack.base.route_prefix', 'admin'));
Route::middleware(array_merge(
    (array) config('backpack.base.web_middleware', 'web'),
    (array) config('backpack.base.middleware_key', 'admin')
))->group(function () {
    Route::get('/performance-report', [PerformanceController::class, 'report']);
});
// The admin org/user import / export / bulk routes are in routes/backpack/org/user-import.php (W19c).
