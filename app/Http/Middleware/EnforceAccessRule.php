<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\IAM\AccessMap;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The access map at the door (DEC-179), in the admin and (phase 2) api middleware groups. A route without an active rule passes through
 * untouched (the code's own check applies). With a rule: a user holding none of its permissions gets 403; otherwise the
 * route's default codes count as held for this request (`AccessMap::grant()`), so its `can:` gate and its action's own
 * check follow the rule. The grant is cleared when the request ends. Without a rule, a route's OR door (DEC-210,
 * `config/access_or.php`) lets a holder of one of its extra codes in the same way; everyone else meets the code's check.
 */
final class EnforceAccessRule
{
    /** Inject `AccessMap`. */
    public function __construct(private readonly AccessMap $map) {}

    /** Apply the route's access rule, if it has one. */
    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName();
        // DEC-179 phase 2: on api/* routes the middleware priority runs `auth:sanctum` first, so this is the token's user
        // (no token = no user = the route's own gates apply); the grant is set before the route's `permission:` check
        $user = backpack_user() ?? $request->user();
        $rule = ($name !== null && $user !== null) ? $this->map->ruleFor($name) : null;
        if ($rule === null) {
            // DEC-210: an OR door (config/access_or.php) — a door code also opens the route; for this request the user
            // holds the route's existing codes, except any the user is explicitly denied
            if ($name !== null && $user !== null && $this->map->opensDoor($name, $user, fn (string $field) => $request->input($field))) {
                $opens = array_values(array_filter($this->map->doorFor($name)['opens'] ?? [],
                    fn (string $code) => ! (method_exists($user, 'deniesPermission') && $user->deniesPermission($code))));

                return $this->through($request, $next, $opens);
            }

            return $next($request);
        }

        $allowed = false;
        foreach ($rule as $code) {
            if ($this->map->holds($user, (string) $code, (string) $name)) {   // DEC-226: an everyday code opens only its own routes
                $allowed = true;
                break;
            }
        }
        if (! $allowed) {
            abort(403, 'You do not have permission to open this page.');
        }

        return $this->through($request, $next, $this->map->defaultsFor($name));
    }

    /**
     * Run the request with the given codes counted as held, cleared when it ends.
     *
     * @param  list<string>  $codes
     */
    private function through(Request $request, Closure $next, array $codes): Response
    {
        $this->map->grant($codes);
        try {
            return $next($request);
        } finally {
            $this->map->grant([]);
        }
    }
}
