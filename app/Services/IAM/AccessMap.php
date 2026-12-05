<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\IAM\AccessRule;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route as Router;
use ReflectionMethod;
use Throwable;

/**
 * The access map (DEC-179): which permissions open an admin route when a rule overrides the code's own check.
 *
 * - `rules()` — the active rules, route name => permission codes (any one opens it); cached until a rule changes.
 * - `defaultsFor($route)` — what the code checks by default: the route's `can:` gate (DEC-097) plus the codes its action
 *   method checks directly (`->can('…')` / `->canAny([...])` in the method body, read once from the source).
 * - `grant()` / `granted()` — for the request a rule let in, the route's default codes count as held (the Gate `before`
 *   hook in AppServiceProvider asks `granted()`), so the action's own check follows the rule. Set and cleared by the
 *   `EnforceAccessRule` middleware around each request.
 * - `doorFor()` / `opensDoor()` — the OR doors of `config/access_or.php` (DEC-210): extra codes that also open a route,
 *   OR'ed with its own check; a door may be limited to request values (the enquiry grid's `list_type`).
 *
 *   app(AccessMap::class)->ruleFor('org.branch.index');    // ['org.brch.vw', 'sls.bkng.vw'] or null (no rule)
 *   app(AccessMap::class)->defaultsFor('org.branch.index'); // ['org.brch.vw']
 *   app(AccessMap::class)->doorFor('org.branch.index');    // ['opens' => ['org.brch.vw'], 'any' => ['adm.fndn.vw' => null]]
 */
final class AccessMap
{
    private const CACHE_KEY = 'iam.access_map.v1';

    /** @var array<string, true> ability => true, for the current request only */
    private array $granted = [];

    /** @var array<string, list<string>> route name => default codes (memo) */
    private array $defaults = [];

    /** @return array<string, list<string>> route name => permission codes of its active rule */
    public function rules(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => AccessRule::query()->where('is_active', true)->get(['route_name', 'permissions'])
            ->mapWithKeys(fn (AccessRule $r) => [$r->route_name => (array) $r->permissions])->all());
    }

    /** @return list<string>|null the permissions of the route's active rule, or null when the code's check applies */
    public function ruleFor(string $routeName): ?array
    {
        $codes = $this->rules()[$routeName] ?? null;

        return $codes === null || $codes === [] ? null : $codes;
    }

    /**
     * The OR door of a route (DEC-210): the codes it opens and the extra codes that open it, or null.
     *
     * @return array{opens: list<string>, any: array<string, array<string, list<string>>|null>}|null
     */
    public function doorFor(string $routeName): ?array
    {
        $door = ((array) config('access_or', []))[$routeName] ?? null;   // route names hold dots: no dotted config() lookup

        return is_array($door) && ($door['any'] ?? []) !== [] ? $door : null;
    }

    /**
     * True when the user holds one of the route's door codes (and the request matches that code's limit, if any).
     *
     * @param  callable(string): mixed  $input  reads a request value by field name
     */
    public function opensDoor(string $routeName, Authorizable $user, callable $input): bool
    {
        foreach ($this->doorFor($routeName)['any'] ?? [] as $code => $limit) {
            if (! $this->holds($user, (string) $code, $routeName)) {
                continue;
            }
            $matches = true;
            foreach ((array) $limit as $field => $allowed) {
                if (! in_array((string) $input($field), array_map('strval', (array) $allowed), true)) {
                    $matches = false;
                }
            }
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the user may open a route (for showing a link or button): its access-map rule when it has one, else its
     * own codes (`defaultsFor()`) or one of its OR-door codes (a door's request limits are not checked here).
     */
    public function allows(string $routeName, Authorizable $user): bool
    {
        $codes = $this->ruleFor($routeName) ?? [...$this->defaultsFor($routeName), ...array_keys($this->doorFor($routeName)['any'] ?? [])];
        foreach ($codes as $code) {
            if ($this->holds($user, (string) $code, $routeName)) {
                return true;
            }
        }

        return $codes === [];
    }

    /**
     * Whether a code of an access-map rule or OR door lets the user into a route. DEC-226: the everyday codes every
     * signed-in user holds (`config/everyone_permissions.php` — My Docs, tasks, tickets, raising approvals) count only on
     * routes whose own code they are; anywhere else they would open the route to everybody (a rule naming
     * `utl.appr.vw` opened booking insurance to all users).
     */
    public function holds(Authorizable $user, string $code, string $routeName): bool
    {
        if (in_array($code, (array) config('everyone_permissions', []), true) && ! in_array($code, $this->defaultsFor($routeName), true)) {
            return false;
        }

        return $user->can($code);
    }

    /** Drop the cached map (a rule was saved or reset). */
    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** True for a named route of the admin panel (the routes the map may override). */
    public function isAdminRoute(string $routeName): bool
    {
        $route = Router::getRoutes()->getByName($routeName);
        if ($route === null) {
            return false;
        }
        $middleware = $route->gatherMiddleware();

        // an admin web route, or (DEC-179 phase 2) an authenticated API route — both can carry an access rule
        return in_array((string) config('backpack.base.middleware_key', 'admin'), $middleware, true)
            || in_array('auth:sanctum', $middleware, true);
    }

    /**
     * What the code checks for a route by default: its `can:` gate codes and the codes its action checks directly.
     *
     * @return list<string>
     */
    public function defaultsFor(string $routeName): array
    {
        if (isset($this->defaults[$routeName])) {
            return $this->defaults[$routeName];
        }
        $route = Router::getRoutes()->getByName($routeName);
        if ($route === null) {
            return $this->defaults[$routeName] = [];
        }
        $codes = [];
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            if (str_starts_with($middleware, 'can:')) {
                $codes[] = explode(',', substr($middleware, 4))[0];
            } elseif (str_starts_with($middleware, 'permission:')) {
                // Spatie `permission:A|B` (API routes, DEC-179 phase 2) — each permission is a default code
                $codes = array_merge($codes, explode('|', substr($middleware, 11)));
            } elseif (str_starts_with($middleware, 'role_or_permission:')) {
                $codes = array_merge($codes, explode('|', substr($middleware, 19)));
            }
        }

        return $this->defaults[$routeName] = array_values(array_unique(array_merge($codes, $this->actionChecks($route))));
    }

    /**
     * Permission codes the route's controller checks for it (literal codes only; a code built at runtime is not seen —
     * the access-map screen says so): the action method's own `->can('…')` / `->canAny([...])`, plus those of the
     * guards it runs — the controller's own helper methods it calls (`$this->authorizeView()`, `$this->gate()`, two
     * levels) and, for a Backpack operation, its `setup{Operation}Operation()` — when that helper refuses (`abort…`).
     * A helper that only decides what to show (no `abort`) is not a guard and is left out (BUG-323).
     *
     * @return list<string>
     */
    public function actionChecks(Route $route): array
    {
        $action = $route->getActionName();
        if (! str_contains($action, '@')) {
            return [];
        }
        if (isset(self::$checks[$action])) {
            return self::$checks[$action];
        }
        [$class, $method] = explode('@', $action, 2);
        $body = $this->methodSource($class, $method);
        if ($body === null) {
            return [];
        }
        $codes = $this->literalCodes($body);
        $guards = isset(self::OPERATION_SETUP[$method]) ? ['setup'.self::OPERATION_SETUP[$method].'Operation'] : [];
        $seen = [$method => true];
        $level = [$body];
        for ($depth = 0; $depth < 2; $depth++) {
            $next = [];
            foreach ($level as $source) {
                preg_match_all('/\$this->([a-zA-Z_]\w*)\(/', $source, $calls);
                array_push($guards, ...$calls[1]);
            }
            foreach (array_unique($guards) as $helper) {
                if (isset($seen[$helper])) {
                    continue;
                }
                $seen[$helper] = true;
                $source = $this->methodSource($class, $helper, appOnly: true);
                if ($source !== null && preg_match('/\babort(_if|_unless)?\s*\(/', $source)) {
                    array_push($codes, ...$this->literalCodes($source));
                    $next[] = $source;
                }
            }
            $guards = [];
            $level = $next;
        }

        return self::$checks[$action] = array_values(array_unique($codes));
    }

    /** @var array<string, list<string>> controller action => its checked codes (the source does not change in a process) */
    private static array $checks = [];

    /** @var array<string, list<string>> file => its lines, read once per process */
    private static array $files = [];

    /** Backpack operation method => its setup step (`setupListOperation()` runs before `search()` …). */
    private const OPERATION_SETUP = ['index' => 'List', 'search' => 'List', 'showDetailsRow' => 'List', 'create' => 'Create',
        'store' => 'Create', 'edit' => 'Update', 'update' => 'Update', 'show' => 'Show', 'destroy' => 'Delete'];

    /** The source of a method (null when it does not exist; with `$appOnly`, also null for vendor code). */
    private function methodSource(string $class, string $method, bool $appOnly = false): ?string
    {
        try {
            $reflection = new ReflectionMethod($class, $method);
            $file = (string) $reflection->getFileName();
            if ($appOnly && ! str_starts_with(strtr($file, '\\', '/'), strtr(app_path(), '\\', '/'))) {
                return null;
            }
            self::$files[$file] ??= (array) file($file);
            $lines = array_slice(self::$files[$file], $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1);
        } catch (Throwable) {
            return null;
        }

        return implode('', $lines);
    }

    /** @return list<string> the literal codes of `->can('…')` / `->canAny([...])` in a source */
    private function literalCodes(string $body): array
    {
        preg_match_all("/->can\(\s*'([a-z0-9_]+\.[a-z0-9_]+\.[a-z0-9_]+)'/", $body, $single);
        preg_match_all('/->canAny\(\s*\[([^\]]*)\]/', $body, $lists);
        $codes = $single[1];
        foreach ($lists[1] as $list) {
            preg_match_all("/'([a-z0-9_]+\.[a-z0-9_]+\.[a-z0-9_]+)'/", $list, $m);
            array_push($codes, ...$m[1]);
        }

        return $codes;
    }

    /** @param list<string> $codes  the abilities that count as held for the rest of this request ([] clears) */
    public function grant(array $codes): void
    {
        $this->granted = array_fill_keys($codes, true);
    }

    /** True when the current request was let in by a rule and the ability is one of the route's default codes. */
    public function granted(string $ability): bool
    {
        return isset($this->granted[$ability]);
    }

    /**
     * Every admin route for the access-map screen: name, methods, URI, action, default codes and the current rule.
     *
     * @return list<array{name: string, methods: string, uri: string, action: string, defaults: list<string>, rule: list<string>|null, door: list<string>, note: string|null}>
     */
    public function adminRoutes(): array
    {
        $notes = AccessRule::query()->where('is_active', true)->pluck('note', 'route_name')->all();
        $rows = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if ($name === null || ! $this->isAdminRoute($name)) {
                continue;
            }
            $rows[] = [
                'name' => $name,
                'methods' => implode('|', array_diff($route->methods(), ['HEAD'])),
                'uri' => '/'.$route->uri(),
                'action' => class_basename(str_replace('@', '::', $route->getActionName())),
                'defaults' => $this->defaultsFor($name),
                'rule' => $this->ruleFor($name),
                'door' => array_keys($this->doorFor($name)['any'] ?? []),
                'note' => $notes[$name] ?? null,
            ];
        }
        usort($rows, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * Route-name → rule, keyed by request path too, so a menu link given as a URL finds its route's rule (GET routes
     * without parameters).
     *
     * @return array<string, list<string>> '/admin/org/branch' => codes
     */
    public function rulesByPath(): array
    {
        $out = [];
        foreach ($this->rules() as $name => $codes) {
            $route = Router::getRoutes()->getByName($name);
            if ($route !== null && in_array('GET', $route->methods(), true) && ! str_contains($route->uri(), '{')) {
                $out['/'.trim($route->uri(), '/')] = $codes;
            }
        }

        return $out;
    }
}
