<?php

/**
 * Vehicle (VEH) — Content (CONT): specifications, features, images, brochure, galleries — DEC-092.
 *
 * Surface: web (admin panel) only; the module's API routes, if any, are in routes/api.php. Admin group and
 * CRUD helpers: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Vehicle\Content\VehicleContentController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // ==================== VEHICLE CONTENT (DEC-092): specifications, features, images, brochure, galleries ====================
    Route::get('vehicle/content', [VehicleContentController::class, 'index'])->name('vehicle.content.index');
    Route::get('vehicle/content/export/{kind}', [VehicleContentController::class, 'export'])->whereIn('kind', ['specs', 'features'])->name('vehicle.content.export');
    Route::post('vehicle/content/import', [VehicleContentController::class, 'import'])->name('vehicle.content.import');
    Route::get('vehicle/content/model/{code}', [VehicleContentController::class, 'model'])->name('vehicle.content.model');
    Route::put('vehicle/content/model/{code}/specs', [VehicleContentController::class, 'saveSpecs'])->name('vehicle.content.model.specs');
    Route::post('vehicle/content/model/{code}/spec-item', [VehicleContentController::class, 'addSpecItem'])->name('vehicle.content.model.spec-item');
    Route::post('vehicle/content/model/{code}/images', [VehicleContentController::class, 'uploadImages'])->name('vehicle.content.model.images');
    Route::post('vehicle/content/model/{code}/brochure', [VehicleContentController::class, 'uploadBrochure'])->name('vehicle.content.model.brochure');
    Route::delete('vehicle/content/model/{code}/media/{media}', [VehicleContentController::class, 'removeModelMedia'])->whereNumber('media')->name('vehicle.content.model.media.remove');
    Route::get('vehicle/content/trim/{variantCode}', [VehicleContentController::class, 'trim'])->name('vehicle.content.trim');
    Route::put('vehicle/content/trim/{variantCode}/features', [VehicleContentController::class, 'saveFeatures'])->name('vehicle.content.trim.features');
    Route::post('vehicle/content/trim/{variantCode}/feature-item', [VehicleContentController::class, 'addFeatureItem'])->name('vehicle.content.trim.feature-item');
    Route::post('vehicle/content/trim/{variantCode}/gallery', [VehicleContentController::class, 'uploadGallery'])->name('vehicle.content.trim.gallery');
    Route::delete('vehicle/content/trim/{variantCode}/gallery/{media}', [VehicleContentController::class, 'removeGallery'])->whereNumber('media')->name('vehicle.content.trim.gallery.remove');
});
