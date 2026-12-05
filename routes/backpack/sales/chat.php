<?php

/**
 * Sales — floating chat window of the record pages (DEC-319): the WhatsApp + Internal tabs of an enquiry, OTF,
 * quotation or booking, loaded when the user opens the bubble.
 *
 * Surface: web (admin panel, /admin/sales/chat/…) only.
 * Gate: in the action — the record's own access (`ChatService::canView()`) and its enquiry team (DEC-317); no fixed code.
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097).
 */

use App\Http\Controllers\Admin\Sales\RecordChatController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    Route::get('sales/chat/{type}/{id}', [RecordChatController::class, 'panel'])
        ->where(['type' => 'ENQUIRY|OTF|QUOTE|BOOKING', 'id' => '[0-9]+'])->name('sales.chat.panel');
});
