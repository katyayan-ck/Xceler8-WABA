<?php

use App\Console\Commands\ImportUsersCommand;
use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\DataScopeOff;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ValidateDevice;
use App\Support\ErrorRef;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Env;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

// BUG-342: under Apache on Windows (Laragon, thread-safe PHP) concurrent requests share one process environment, so
// putenv() leaks .env values between threads and a request can lose APP_KEY / APP_ENV mid-flight ("No application
// encryption key", logged as production). Read .env into each request's own $_SERVER / $_ENV only. Variables set by the
// shell (e.g. DB_DATABASE=xlrm_testing php artisan …) still win: they are in $_SERVER.
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'validate_device' => ValidateDevice::class,
            'data-scope' => DataScopeOff::class,   // ->middleware('data-scope:off,<reason>') — DEC-071
            'feature' => EnsureFeatureEnabled::class,   // ->middleware('feature:fleet.enabled') — 404 while off (DEC-345)
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
        // Go-live to-do S10: baseline security headers + CSP (report-only by default, setting security.csp_mode).
        $middleware->append(SecurityHeaders::class);
        // DEC-067: the admin layout choice is written by the Appearance panel in the browser (public/js/xl-theme.js).
        $middleware->encryptCookies(except: ['xl_layout']);
    })
    ->withCommands([
        ImportUsersCommand::class,
    ])
    ->withExceptions(function (Exceptions $exceptions): void {
        // Go-live to-do U8: every logged exception carries the request's reference id, which the branded 500 page shows.
        $exceptions->context(fn () => ['error_ref' => ErrorRef::get()]);
        // DEC-097 / DEC-098: every exception on api/* answers in the project response format.
        $exceptions->render(new ApiExceptionRenderer);
    })->create();
