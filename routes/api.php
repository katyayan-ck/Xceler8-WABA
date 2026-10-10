<?php

use App\Http\Controllers\Api\CommsWebhookController;
use App\Http\Controllers\Api\V1\AppSettingsController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DocController;
use App\Http\Controllers\Api\V1\EntityHistoryController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SystemSettingApiController;
use App\Http\Controllers\Api\V1\Vehicle\CompareController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 — API only (DEC-097 / DEC-098)
|--------------------------------------------------------------------------
| Every answer is the project response format (`App\Support\ResponseCodes\ApiResponse`; errors through
| `App\Exceptions\ApiExceptionRenderer`). Each route declares its Module.Process.Activity with
| `->defaults('response', 'MOD.PROC.ACT')` — the MMPPAAR code of every answer on that route comes from it
| (`config/response_codes.php`). Gates live here on the routes: `auth:sanctum` + `validate_device`, and
| `permission:CODE` where an endpoint needs one (superadmin passes every permission through the Gate `before` hook);
| controllers keep their own record-level checks.
*/

Route::prefix('v1')->group(function () {

    // IAM / AUTH — public
    Route::prefix('auth')->group(function () {
        Route::post('request-otp', [AuthController::class, 'requestOtp'])->name('api.auth.request-otp')->defaults('response', 'IAM.AUTH.OTP');
        Route::post('verify-otp', [AuthController::class, 'verifyOtp'])->name('api.auth.verify-otp')->defaults('response', 'IAM.AUTH.LOGIN');
    });

    // Signed in on a registered device
    Route::middleware(['auth:sanctum', 'validate_device'])->group(function () {

        // IAM / AUTH
        Route::prefix('auth')->group(function () {
            Route::get('me', [AuthController::class, 'me'])->name('api.auth.me')->defaults('response', 'IAM.AUTH.VIEW');
            Route::post('logout', [AuthController::class, 'logout'])->name('api.auth.logout')->defaults('response', 'IAM.AUTH.LOGOUT');
        });

        // VEH / CMPR — compare trims of one model (features) / models of one segment (specifications); veh.cmpr.vw (DEC-092)
        Route::get('vehicles/compare/variants', [CompareController::class, 'variants'])->name('api.vehicles.compare.variants')->defaults('response', 'VEH.CMPR.VIEW');
        Route::get('vehicles/compare/models', [CompareController::class, 'models'])->name('api.vehicles.compare.models')->defaults('response', 'VEH.CMPR.VIEW');

        // UTL / DOCS
        Route::post('docs/upload', [DocController::class, 'upload'])->name('api.docs.upload')->defaults('response', 'UTL.DOCS.UPLOAD');
        Route::get('docs/my', [DocController::class, 'getMyDocs'])->name('api.docs.my')->defaults('response', 'UTL.DOCS.LIST');
        Route::post('docs/groups', [DocController::class, 'createGroup'])->name('api.docs.groups.create')->defaults('response', 'UTL.DOCS.CREATE');
        Route::post('docs/groups/{groupId}/add', [DocController::class, 'addToGroup'])->name('api.docs.groups.add')->defaults('response', 'UTL.DOCS.EDIT');
        Route::delete('docs/groups/{groupId}/remove/{docId}', [DocController::class, 'removeFromGroup'])->name('api.docs.groups.remove')->defaults('response', 'UTL.DOCS.EDIT');
        Route::get('docs/groups/{groupId}/zip', [DocController::class, 'downloadGroupZip'])->name('api.docs.groups.zip')->defaults('response', 'UTL.DOCS.DOWNLOAD');
        Route::get('docs/search', [DocController::class, 'search'])->name('api.docs.search')->defaults('response', 'UTL.DOCS.SEARCH');
        Route::get('docs/analytics', [DocController::class, 'getAnalytics'])->name('api.docs.analytics')->defaults('response', 'UTL.DOCS.REPORT');
        Route::post('docs/{docId}/approve', [DocController::class, 'approve'])->name('api.docs.approve')->defaults('response', 'UTL.DOCS.MANAGE');

        // UTL / CHAT — record history
        Route::get('history/{entityType}/{entityId}', [EntityHistoryController::class, 'getHistory'])->name('api.history.show')->defaults('response', 'UTL.CHAT.VIEW');
        Route::post('history/{entityType}/{entityId}/thread', [EntityHistoryController::class, 'addThread'])->name('api.history.thread')->defaults('response', 'UTL.CHAT.CREATE');

        // IAM / DEVICE — push devices
        Route::post('devices/register', [NotificationController::class, 'registerDevice'])->name('api.devices.register')->defaults('response', 'IAM.DEVICE.CREATE');
        Route::get('devices', [NotificationController::class, 'getUserDevices'])->name('api.devices.index')->defaults('response', 'IAM.DEVICE.LIST');
        Route::delete('devices/{id}', [NotificationController::class, 'unregisterDevice'])->name('api.devices.delete')->defaults('response', 'IAM.DEVICE.DELETE');
        Route::post('devices/revoke-all', [NotificationController::class, 'revokeAllDevices'])->name('api.devices.revoke-all')->defaults('response', 'IAM.DEVICE.DELETE');

        // UTL / NOTY — notifications, alerts, messages
        Route::get('notifications', [NotificationController::class, 'getNotifications'])->name('api.notifications.index')->defaults('response', 'UTL.NOTY.LIST');
        Route::get('notifications/unread', [NotificationController::class, 'getUnreadNotifications'])->name('api.notifications.unread')->defaults('response', 'UTL.NOTY.LIST');
        Route::post('notifications/{id}/read', [NotificationController::class, 'markNotificationAsRead'])->name('api.notifications.read')->defaults('response', 'UTL.NOTY.EDIT');
        Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllNotificationsAsRead'])->name('api.notifications.read-all')->defaults('response', 'UTL.NOTY.EDIT');
        Route::delete('notifications/{id}', [NotificationController::class, 'deleteNotification'])->name('api.notifications.delete')->defaults('response', 'UTL.NOTY.DELETE');
        Route::get('alerts', [NotificationController::class, 'getAlerts'])->name('api.alerts.index')->defaults('response', 'UTL.NOTY.LIST');
        Route::post('alerts/{id}/read', [NotificationController::class, 'markAlertAsRead'])->name('api.alerts.read')->defaults('response', 'UTL.NOTY.EDIT');
        Route::get('messages/user/{user_id}', [NotificationController::class, 'getConversationMessages'])->name('api.messages.index')->defaults('response', 'UTL.NOTY.LIST');
        Route::post('messages/user/{user_id}', [NotificationController::class, 'sendMessage'])->name('api.messages.send')->defaults('response', 'UTL.NOTY.SEND');
        Route::post('messages/{id}/read', [NotificationController::class, 'markMessageAsRead'])->name('api.messages.read')->defaults('response', 'UTL.NOTY.EDIT');

        // UTL / SETTINGS — the settings the app needs, same values as Utilities → Settings (DEC-091)
        Route::get('app-settings', [AppSettingsController::class, 'show'])->name('api.app-settings')->defaults('response', 'UTL.SETTINGS.VIEW');

        // UTL / SETTINGS — settings managers only (DEC-095 #5, BUG-207); the app reads `app-settings` above
        Route::middleware('permission:utl.settings.mg')->prefix('system-settings')->group(function () {
            Route::get('/', [SystemSettingApiController::class, 'index'])->name('api.settings.index')->defaults('response', 'UTL.SETTINGS.LIST');
            Route::get('topic/{topic}', [SystemSettingApiController::class, 'getByTopic'])->name('api.settings.topic')->defaults('response', 'UTL.SETTINGS.LIST');
            Route::get('category/site', [SystemSettingApiController::class, 'siteSettings'])->name('api.settings.site')->defaults('response', 'UTL.SETTINGS.LIST');
            Route::get('category/dealership', [SystemSettingApiController::class, 'dealershipSettings'])->name('api.settings.dealership')->defaults('response', 'UTL.SETTINGS.LIST');
            Route::get('export/json', [SystemSettingApiController::class, 'exportSettings'])->name('api.settings.export.json')->defaults('response', 'UTL.SETTINGS.EXPORT');
            Route::post('import/json', [SystemSettingApiController::class, 'importSettings'])->name('api.settings.import.json')->defaults('response', 'UTL.SETTINGS.IMPORT');
            // by key — last, catch-all pattern (export/json excluded above)
            Route::get('{key}', [SystemSettingApiController::class, 'show'])->where('key', '(?!export/json$).*')->name('api.settings.show')->defaults('response', 'UTL.SETTINGS.VIEW');
            Route::put('{key}', [SystemSettingApiController::class, 'update'])->where('key', '.*')->name('api.settings.update')->defaults('response', 'UTL.SETTINGS.EDIT');
        });
    });
});

// UTL / COMM — inbound comms webhooks (DEC-064): HMAC-signed, idempotent on event_id; no session or token auth.
Route::post('webhooks/comms/{channel}', [CommsWebhookController::class, 'handle'])
    ->whereIn('channel', ['email', 'sms', 'whatsapp', 'telephony'])
    ->middleware('throttle:600,1')
    ->name('api.webhooks.comms')
    ->defaults('response', 'UTL.COMM.SYNC');
