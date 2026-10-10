<?php

namespace App\Support\Routing;

use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Building blocks for the admin (Backpack) route files — one file per module / process under `routes/backpack/{module}/`
 * (DEC-097 item 3, to-do W19c). Every file opens the same admin group through `group()` and registers the standard
 * Backpack CRUD set through `crud()` / `listOnly()`, so the files stay small and the group attributes live in one place.
 */
final class AdminRoutes
{
    /**
     * The admin group: `/{route_prefix}{/$prefix}`, the web + admin (auth) middleware and the Admin controller namespace.
     *
     * @param  Closure(): void  $routes
     */
    public static function group(Closure $routes, string $prefix = ''): void
    {
        Route::group([
            'prefix' => config('backpack.base.route_prefix', 'admin').($prefix !== '' ? '/'.$prefix : ''),
            'middleware' => array_merge(
                (array) config('backpack.base.web_middleware', 'web'),
                (array) config('backpack.base.middleware_key', 'admin')
            ),
            'namespace' => 'App\Http\Controllers\Admin',
        ], $routes);
    }

    /**
     * The standard Backpack CRUD routes (index, store, create, search, destroy, update, details, edit), each with its
     * `operation` key so the controller's `setup*Operation()` hooks run (BUG-064).
     *
     * @param  string  $uri  e.g. `vehicle/color`
     * @param  string  $name  route-name stem, e.g. `vehicle.color`
     * @param  class-string  $controller
     * @param  array<string, string>  $gates  action method => permission code, added as `can:` middleware (W19c step 2)
     */
    public static function crud(string $uri, string $name, string $controller, array $gates = []): void
    {
        self::gate(Route::get($uri, ['uses' => $controller.'@index', 'as' => $name.'.index', 'operation' => 'list']), $gates, 'index');
        self::gate(Route::post($uri, ['uses' => $controller.'@store', 'as' => $name.'.store', 'operation' => 'create']), $gates, 'store');
        self::gate(Route::get($uri.'/create', ['uses' => $controller.'@create', 'as' => $name.'.create', 'operation' => 'create']), $gates, 'create');
        self::gate(Route::post($uri.'/search', ['uses' => $controller.'@search', 'as' => $name.'.search', 'operation' => 'list']), $gates, 'search');
        self::gate(Route::delete($uri.'/{id}', ['uses' => $controller.'@destroy', 'as' => $name.'.destroy', 'operation' => 'delete']), $gates, 'destroy');
        self::gate(Route::put($uri.'/{id}', ['uses' => $controller.'@update', 'as' => $name.'.update', 'operation' => 'update']), $gates, 'update');
        self::gate(Route::get($uri.'/{id}/details', ['uses' => $controller.'@showDetailsRow', 'as' => $name.'.details', 'operation' => 'list']), $gates, 'showDetailsRow');
        self::gate(Route::get($uri.'/{id}/edit', ['uses' => $controller.'@edit', 'as' => $name.'.edit', 'operation' => 'update']), $gates, 'edit');
    }

    /**
     * A list-only screen (index, search, details); its old create / edit URLs redirect to the list (BUG-154, DEC-037).
     *
     * @param  class-string  $controller
     * @param  array<string, string>  $gates  action method => permission code (see crud())
     */
    public static function listOnly(string $uri, string $name, string $controller, array $gates = []): void
    {
        self::gate(Route::get($uri, ['uses' => $controller.'@index', 'as' => $name.'.index', 'operation' => 'list']), $gates, 'index');
        self::gate(Route::post($uri.'/search', ['uses' => $controller.'@search', 'as' => $name.'.search', 'operation' => 'list']), $gates, 'search');
        self::gate(Route::get($uri.'/{id}/details', ['uses' => $controller.'@showDetailsRow', 'as' => $name.'.details', 'operation' => 'list']), $gates, 'showDetailsRow');
        Route::redirect($uri.'/create', '/'.config('backpack.base.route_prefix').'/'.$uri)->name($name.'.create');
        Route::redirect($uri.'/{id}/edit', '/'.config('backpack.base.route_prefix').'/'.$uri)->name($name.'.edit');
    }

    /**
     * The route gate (DEC-097 item 3): `can:CODE` when the action has a permission in `$gates`. The action keeps its own
     * in-action check too (defence in depth); superadmin passes through the Gate `before` hook.
     *
     * @param  array<string, string>  $gates
     */
    private static function gate(\Illuminate\Routing\Route $route, array $gates, string $method): void
    {
        if (isset($gates[$method])) {
            $route->middleware('can:'.$gates[$method]);
        }
    }

    /**
     * Every route file under `routes/backpack`, sorted by relative path (top-level files first, then module folders).
     *
     * @return list<string>
     */
    public static function files(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }
        usort($files, fn (string $a, string $b): int => [substr_count($a, '/'), $a] <=> [substr_count($b, '/'), $b]);

        return $files;
    }
}
