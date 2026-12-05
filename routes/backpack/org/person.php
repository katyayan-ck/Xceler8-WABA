<?php

/**
 * Org (ORG) — Person (PRSN) + its contacts / addresses / banking.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Org\Person\PersonCrudController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    AdminRoutes::crud('org/person', 'org.person', PersonCrudController::class, ['destroy' => 'org.prsn.dl']);   // DEC-151 #3   // index, store, create, search, destroy, update, details, edit

    // Integrated contacts / addresses / banking sub-resources of a person
    foreach ([['contacts', 'contact', 'Contact'], ['addresses', 'address', 'Address'], ['banking', 'banking', 'Banking']] as [$slug, $singular, $method]) {
        $uri = "org/person/{id}/{$slug}";
        Route::post($uri, ['uses' => PersonCrudController::class."@store{$method}", 'as' => "org.person.{$singular}.store", 'operation' => 'update']);
        Route::put("{$uri}/{{$singular}Id}", ['uses' => PersonCrudController::class."@update{$method}", 'as' => "org.person.{$singular}.update", 'operation' => 'update']);
        Route::delete("{$uri}/{{$singular}Id}", ['uses' => PersonCrudController::class."@destroy{$method}", 'as' => "org.person.{$singular}.destroy", 'operation' => 'update']);
        Route::post("{$uri}/{{$singular}Id}/primary", ['uses' => PersonCrudController::class."@primary{$method}", 'as' => "org.person.{$singular}.primary", 'operation' => 'update']);
    }
});
