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
    // DEC-357: the bubble's live unread count (1.127) and the first template from the window (1.126)
    Route::get('sales/chat/{type}/{id}/unread', [RecordChatController::class, 'unread'])
        ->where(['type' => 'ENQUIRY|OTF|QUOTE|BOOKING', 'id' => '[0-9]+'])->name('sales.chat.unread');
    // DEC-360: this user's read marker per tab (the per-user unread count)
    Route::post('sales/chat/{type}/{id}/seen', [RecordChatController::class, 'seen'])
        ->where(['type' => 'ENQUIRY|OTF|QUOTE|BOOKING', 'id' => '[0-9]+'])->name('sales.chat.seen');
    Route::post('sales/chat/{type}/{id}/start', [RecordChatController::class, 'start'])
        ->where(['type' => 'ENQUIRY|OTF|QUOTE|BOOKING', 'id' => '[0-9]+'])->name('sales.chat.start')->middleware('can:waba.winb.mg');
});
