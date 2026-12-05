<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `feature:<config key>` (DEC-345): the route answers 404 while the boolean config key is off, so a
 * merged module can ship switched off on a server (e.g. `feature:fleet.enabled` — GPS fleet off on production until the
 * GPS provider is ready). The menu hides the same entries through the node's `feature` key (`config/admin_menu.php`).
 */
class EnsureFeatureEnabled
{
    /** Handle the request: 404 when `config($key)` is not true. */
    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless((bool) config($key), 404);

        return $next($request);
    }
}
