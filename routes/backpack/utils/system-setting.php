<?php

/**
 * Utils (UTL) — System settings (SETTINGS).
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\SystemSetting\SystemSettingCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // =========== UTILS: SYSTEM SETTINGS ==========
    // DEC-207 F-07: the legacy screen only leads to Utilities → Settings (DEC-091) and keeps its read-only search /
    // details / show; its store / update / delete routes are gone — they wrote the settings table directly,
    // skipping SettingsService (typing, encryption, audit, cache, SettingsChanged).
    // (previously via Route::crud('system-settings', ...); explicit for slash-URL/dot-name split)
    // NOTE: these carry an explicit 'operation' key — SystemSettingCrudController relies solely on
    // Backpack's setupListOperation()/setupCreateOperation()/setupUpdateOperation() hooks for its
    // permission checks (no redundant inline override in index()/create()/edit()), and those hooks
    // are dispatched based on \Route::getCurrentRoute()->action['operation']. Registering via plain
    // [Controller::class, 'method'] (as done for every other migrated controller in this rollout)
    // omits that key, which Route::crud()/setupXRoutes() always include — silently breaking the
    // hooks and leaving index()/create() completely unguarded. See the bug log (git history of docs/bugs) BUG-064.
    Route::get('utils/system-setting', ['uses' => SystemSettingCrudController::class.'@index', 'as' => 'utils.system-setting.index', 'operation' => 'list']);
    Route::get('utils/system-setting/create', ['uses' => SystemSettingCrudController::class.'@create', 'as' => 'utils.system-setting.create', 'operation' => 'create']);
    Route::get('utils/system-setting/{id}/edit', ['uses' => SystemSettingCrudController::class.'@edit', 'as' => 'utils.system-setting.edit', 'operation' => 'update']);
    Route::post('utils/system-setting/search', ['uses' => SystemSettingCrudController::class.'@search', 'as' => 'utils.system-setting.search', 'operation' => 'list']);
    Route::get('utils/system-setting/{id}/details', ['uses' => SystemSettingCrudController::class.'@showDetailsRow', 'as' => 'utils.system-setting.details', 'operation' => 'list']);
    Route::get('utils/system-setting/{id}/show', ['uses' => SystemSettingCrudController::class.'@show', 'as' => 'utils.system-setting.show', 'operation' => 'show']);
});
