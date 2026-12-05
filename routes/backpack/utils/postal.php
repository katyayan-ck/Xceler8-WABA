<?php

/**
 * Utils (UTL) — PIN look-up (DEC-198).
 *
 * Surface: web (admin panel, /admin/utils/postal/{pincode}) only — the address fields of the enquiry / quotation / booking
 * screens call it; it answers through App\Services\Platform\Postal\PostalService (India Post, cached). The controller
 * checks "can view enquiries, quotations or bookings" inline (a mixed check, so no route gate). Throttled.
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\PostalController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('postal/{pincode}', [PostalController::class, 'lookup'])->where('pincode', '[0-9]{6}')
        ->name('utils.postal.lookup')->middleware('throttle:60,1');
}, 'utils');
