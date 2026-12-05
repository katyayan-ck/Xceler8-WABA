<?php

/**
 * Org (ORG) — User.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\User\UserCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // ==================== ORG: User ====================
    Route::get('org/user', ['uses' => UserCrudController::class.'@index', 'as' => 'org.user.index', 'operation' => 'list'])->middleware('can:org.user.vw');
    Route::post('org/user', ['uses' => UserCrudController::class.'@store', 'as' => 'org.user.store', 'operation' => 'create'])->middleware('can:org.user.cr');
    Route::get('org/user/create', ['uses' => UserCrudController::class.'@create', 'as' => 'org.user.create', 'operation' => 'create'])->middleware('can:org.user.cr');
    Route::get('org/user/search-persons', ['uses' => UserCrudController::class.'@searchPersons', 'as' => 'org.user.search-persons', 'operation' => 'create'])->middleware('can:org.user.cr');
    Route::post('org/user/search', ['uses' => UserCrudController::class.'@search', 'as' => 'org.user.search', 'operation' => 'list'])->middleware('can:org.user.vw');
    Route::delete('org/user/{id}', ['uses' => UserCrudController::class.'@destroy', 'as' => 'org.user.destroy', 'operation' => 'delete'])->middleware('can:org.user.dl');
    Route::put('org/user/{id}', ['uses' => UserCrudController::class.'@update', 'as' => 'org.user.update', 'operation' => 'update'])->middleware('can:org.user.ed');
    Route::get('org/user/{id}/show', ['uses' => UserCrudController::class.'@show', 'as' => 'org.user.show', 'operation' => 'list'])->middleware('can:org.user.vw');
    Route::get('org/user/{id}/details', ['uses' => UserCrudController::class.'@showDetailsRow', 'as' => 'org.user.details', 'operation' => 'list'])->middleware('can:org.user.vw');
    Route::get('org/user/{id}/edit', ['uses' => UserCrudController::class.'@edit', 'as' => 'org.user.edit', 'operation' => 'update'])->middleware('can:org.user.ed');
    Route::post('org/user/{id}/suspend', ['uses' => UserCrudController::class.'@suspend', 'as' => 'org.user.suspend', 'operation' => 'update'])->middleware('can:org.user.ed');
    Route::post('org/user/{id}/revoke', ['uses' => UserCrudController::class.'@revoke', 'as' => 'org.user.revoke', 'operation' => 'delete'])->middleware('can:org.user.dl');
    Route::post('org/user/{id}/activate', ['uses' => UserCrudController::class.'@activate', 'as' => 'org.user.activate', 'operation' => 'update'])->middleware('can:org.user.ed');
    Route::post('org/user/{id}/unlock', ['uses' => UserCrudController::class.'@unlock', 'as' => 'org.user.unlock', 'operation' => 'update'])->middleware('can:org.user.ed');   // S4, DEC-100
});
