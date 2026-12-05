<?php

/**
 * Utils (UTL) — Tasks (TASK, DEC-062).
 *
 * Surface: web (admin panel, /admin/utils/…) only; the API routes are in routes/api.php. Controllers check permissions
 * inline; the inbox and chat follow the signed-in user / the record's own access rule (FRS v1.1, DEC-061…065).
 * Admin group: App\Support\Routing\AdminRoutes (W19c, DEC-097 item 3).
 */

use App\Http\Controllers\Admin\Utils\Platform\TaskController;
use App\Support\Routing\AdminRoutes;
use Illuminate\Support\Facades\Route;

AdminRoutes::group(function () {
    // Tasks (DEC-062)
    Route::get('tasks', [TaskController::class, 'index'])->name('utils.tasks.index')->middleware('can:utl.task.vw');
    Route::get('tasks/create', [TaskController::class, 'create'])->name('utils.tasks.create')->middleware('can:utl.task.cr');
    Route::post('tasks', [TaskController::class, 'store'])->name('utils.tasks.store')->middleware('can:utl.task.cr');
    Route::get('tasks/{id}', [TaskController::class, 'show'])->whereNumber('id')->name('utils.tasks.show');
    Route::get('tasks/{id}/edit', [TaskController::class, 'edit'])->whereNumber('id')->name('utils.tasks.edit');
    Route::put('tasks/{id}', [TaskController::class, 'update'])->whereNumber('id')->name('utils.tasks.update');
    Route::post('tasks/{id}/follow-up', [TaskController::class, 'followUp'])->whereNumber('id')->name('utils.tasks.follow-up');
    Route::delete('tasks/{id}', [TaskController::class, 'destroy'])->whereNumber('id')->name('utils.tasks.destroy');
}, 'utils');
