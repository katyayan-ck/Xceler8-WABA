<?php

/**
 * Utils (UTL) — Comms operations: outbox, e-mail, WhatsApp, calls (COMM, DEC-064).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\CommsController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Comms operations (DEC-064)
    Route::get('comms/outbox', [CommsController::class, 'outbox'])->name('utils.comms.outbox');
    Route::get('comms/outbox/{id}', [CommsController::class, 'outboxShow'])->whereNumber('id')->name('utils.comms.outbox.show');
    Route::post('comms/outbox/{id}/resend', [CommsController::class, 'resend'])->whereNumber('id')->name('utils.comms.outbox.resend');
    Route::post('comms/email', [CommsController::class, 'sendEmail'])->name('utils.comms.email.send');
    Route::get('whatsapp', [CommsController::class, 'whatsapp'])->name('utils.whatsapp.index');
    Route::get('whatsapp/{threadId}', [CommsController::class, 'whatsapp'])->whereNumber('threadId')->name('utils.whatsapp.show');
    Route::post('whatsapp/{threadId}/send', [CommsController::class, 'whatsappSend'])->whereNumber('threadId')->name('utils.whatsapp.send');
    Route::post('whatsapp/{threadId}/manage', [CommsController::class, 'whatsappManage'])->whereNumber('threadId')->name('utils.whatsapp.manage');
    Route::get('calls', [CommsController::class, 'calls'])->name('utils.calls.index');
    Route::post('calls/dial', [CommsController::class, 'dial'])->name('utils.calls.dial');
    Route::post('calls/{callId}/dispose', [CommsController::class, 'dispose'])->whereNumber('callId')->name('utils.calls.dispose');
    Route::get('calls/{callId}/recording', [CommsController::class, 'recording'])->whereNumber('callId')->name('utils.calls.recording');
}, 'utils');
