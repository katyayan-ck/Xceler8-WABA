<?php

declare(strict_types=1);

namespace App\Services\IAM\Menu;

use App\Models\IAM\Permission;
use App\Services\IAM\AccessMap;
use App\Services\Vehicle\Pricing\Engine\PriceListService;
use App\Support\Permissions\PermissionCode;
use App\Support\PricingMaster\MasterDefinition;
use App\Support\PricingMaster\MasterRegistry;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Route;

/**
 * The admin menu built from one definition, `config/admin_menu.php` (DEC-174): the sidebar shows an entry to a user who
 * holds the action permission of the page it opens, and the designation / user forms show the same tree with each
 * entry's permission chain, so the menu follows the permissions with nothing to manage separately.
 *
 * An access-map rule (DEC-179) on the route a link opens replaces that link's own `can` (sidebar and forms alike);
 * `superadmin => true` shows an entry to superadmin only. `feature => config key` drops a node while that config is off
 * (DEC-345, e.g. the GPS fleet module on production).
 *
 * A node (after normalise()):
 *   ['type' => head|link|separator|header|divider, 'id' => 'menu-1-3', 'title', 'icon' => 'la-…'|null,
 *    'can' => list<string>|null (any one of them), 'unless' => string|null, 'route', 'params', 'url', 'soon',
 *    'badge' => string|null, 'gates' => list<list<string>> (links: every `can` on the path, outermost first),
 *    'children' => list<node>]
 *
 *   app(MenuService::class)->visibleFor(backpack_user());   // the sidebar tree for this user
 *   app(MenuService::class)->formTree();                     // every entry + its gates, for the menu-tree partial
 */
final class MenuService
{
    /** @var list<array<string, mixed>>|null */
    private ?array $tree = null;

    /** @var array{byRoute: array<string, list<string>>, byPath: array<string, list<string>>}|null access-map rules (DEC-179) */
    private ?array $rules = null;

    /** @var array<string, true>|null GET paths registered in this copy (DEC-355) */
    private ?array $servedPaths = null;

    /**
     * The whole menu, normalised: dynamic sources expanded, ids assigned, each link's gate chain resolved.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        return $this->tree ??= $this->normaliseLevel((array) config('admin_menu', []), 'menu', []);
    }

    /**
     * The menu a user sees: links whose gates (and `unless`) pass, heads with at least one visible link, and
     * separators / headers / dividers only where something visible follows them.
     *
     * @return list<array<string, mixed>>
     */
    public function visibleFor(?Authorizable $user): array
    {
        return $user === null ? [] : $this->filterLevel($this->tree(), $user);
    }

    /**
     * The tree for the designation / user forms: every head and link (no separators), each link with its gates, the
     * permission codes that do not exist yet (`missing`) and `always` (no gate: every signed-in user sees it).
     *
     * @return list<array<string, mixed>>
     */
    public function formTree(): array
    {
        $known = array_flip(Permission::query()->pluck('name')->all());

        return $this->formLevel($this->tree(), $known);
    }

    /**
     * The permissions arranged by the menu (DEC-176): the menu's heads and links, each carrying the permissions that sit
     * on it, plus the permissions the menu never names.
     *
     * Placement, derived from the definition (nothing to maintain): a permission sits on the head whose own `can` it is
     * (the shallowest), else on the nearest common parent of the entries it opens (one entry → that entry); an action
     * the menu never names sits with its process's view; the rest are `unplaced` (module → process → permissions).
     * Every permission appears exactly once. Within a node the view comes first.
     *
     * @param  array<string, array{label: string, description: string, module: string, process: string, module_label: string, process_label: string}>  $catalogue  code => info (PermissionTreeService::buildTree, flattened)
     * @return array{nodes: list<array<string, mixed>>, unplaced: list<array{module: string, process: string, perms: list<string>}>}
     */
    public function permissionTree(array $catalogue): array
    {
        $home = [];        // code => node id
        $openers = [];     // code => ids of the nodes whose own `can` names it
        $headOf = [];      // code => shallowest head id whose own `can` names it
        $walk = function (array $nodes) use (&$walk, &$openers, &$headOf): void {
            foreach ($nodes as $node) {
                foreach ($node['can'] ?? [] as $code) {
                    $openers[$code][] = $node['id'];
                    if ($node['type'] === 'head' && (! isset($headOf[$code]) || substr_count($node['id'], '-') < substr_count($headOf[$code], '-'))) {
                        $headOf[$code] = $node['id'];
                    }
                }
                $walk($node['children']);
            }
        };
        $walk($this->tree());

        foreach (array_keys($catalogue) as $code) {
            if (isset($headOf[$code])) {
                $home[$code] = $headOf[$code];
            } elseif (isset($openers[$code]) && ($parent = $this->commonParent($openers[$code])) !== 'menu') {
                $home[$code] = $parent;   // entries under different top-level menus share no node: left unplaced
            }
        }
        foreach (array_keys($catalogue) as $code) {   // actions the menu never names: with their process's view
            $parts = explode('.', $code);
            $view = count($parts) === 3 ? $parts[0].'.'.$parts[1].'.vw' : null;
            if (! isset($home[$code]) && $view !== null && isset($home[$view])) {
                $home[$code] = $home[$view];
            }
        }

        $byNode = [];
        foreach ($home as $code => $id) {
            $byNode[$id][] = $code;
        }
        $viewFirst = function (array $codes): array {
            usort($codes, fn (string $a, string $b) => [! str_ends_with($a, '.vw'), $a] <=> [! str_ends_with($b, '.vw'), $b]);

            return $codes;
        };
        $attach = function (array $nodes) use (&$attach, $byNode, $viewFirst): array {
            $out = [];
            foreach ($nodes as $node) {
                if (! in_array($node['type'], ['head', 'link'], true)) {
                    continue;
                }
                $node['perms'] = $viewFirst($byNode[$node['id']] ?? []);
                $node['children'] = $attach($node['children']);
                $out[] = $node;
            }

            return $out;
        };

        $unplaced = [];
        foreach ($catalogue as $code => $info) {
            if (! isset($home[$code])) {
                $unplaced[$info['module'].'|'.$info['process']] ??= ['module' => $info['module_label'], 'process' => $info['process_label'], 'perms' => []];
                $unplaced[$info['module'].'|'.$info['process']]['perms'][] = $code;
            }
        }
        foreach ($unplaced as &$group) {
            $group['perms'] = $viewFirst($group['perms']);
        }
        unset($group);

        return ['nodes' => $attach($this->tree()), 'unplaced' => array_values($unplaced)];
    }

    /**
     * code => label / description / module / process, from PermissionTreeService::buildTree() (the forms' $permissionTree).
     *
     * @param  list<array<string, mixed>>  $tree
     * @return array<string, array{label: string, description: string, module: string, process: string, module_label: string, process_label: string}>
     */
    public static function catalogue(array $tree): array
    {
        $out = [];
        foreach ($tree as $module) {
            foreach ($module['processes'] as $process) {
                foreach ($process['permissions'] as $permission) {
                    $out[(string) $permission['code']] = [
                        'label' => (string) $permission['label'], 'description' => (string) ($permission['description'] ?? ''),
                        'module' => (string) $module['code'], 'process' => (string) $process['code'],
                        'module_label' => (string) $module['label'], 'process_label' => (string) $process['label'],
                    ];
                }
            }
        }

        return $out;
    }

    /** The deepest node id that is (or contains) every given id: `menu-1-3-2` + `menu-1-3-5` → `menu-1-3`. @param list<string> $ids */
    private function commonParent(array $ids): string
    {
        $paths = array_map(fn (string $id) => explode('-', $id), array_values(array_unique($ids)));
        $common = array_shift($paths);
        foreach ($paths as $path) {
            $i = 0;
            while ($i < count($common) && $i < count($path) && $common[$i] === $path[$i]) {
                $i++;
            }
            $common = array_slice($common, 0, $i);
        }

        return implode('-', $common);
    }

    /**
     * Every link of the menu, flattened (tests, parity checks).
     *
     * @param  list<array<string, mixed>>|null  $nodes
     * @return list<array<string, mixed>>
     */
    public function links(?array $nodes = null): array
    {
        $out = [];
        foreach ($nodes ?? $this->tree() as $node) {
            if ($node['type'] === 'link') {
                $out[] = $node;
            } elseif ($node['type'] === 'head') {
                array_push($out, ...$this->links($node['children']));
            }
        }

        return $out;
    }

    /** The URL a link opens. @param array<string, mixed> $node */
    public function href(array $node): string
    {
        if ($node['soon']) {
            return route('admin.coming-soon', ['feature' => $node['title']]);
        }
        if ($node['route'] !== null) {
            return route($node['route'], $node['params']);
        }

        return backpack_url((string) $node['url']);
    }

    /**
     * @param  list<array<string, mixed>>  $raw
     * @param  list<list<string>>  $gates
     * @return list<array<string, mixed>>
     */
    private function normaliseLevel(array $raw, string $prefix, array $gates): array
    {
        $out = [];
        foreach ($this->expandSources($raw) as $i => $item) {
            if (isset($item['feature']) && ! config((string) $item['feature'])) {
                continue;   // DEC-345: a switched-off module (e.g. fleet.enabled) leaves no menu entry and no form-tree node
            }
            if (isset($item['link']) && ! $this->served($item)) {
                continue;   // DEC-355: a screen this copy does not carry (the WABA edition) leaves no menu entry
            }
            $id = $prefix.'-'.$i;
            $can = isset($item['link']) ? ($this->ruleFor($item) ?? $this->canOf($item['can'] ?? null)) : $this->canOf($item['can'] ?? null);
            $node = [
                'type' => match (true) {
                    isset($item['head']) => 'head',
                    isset($item['link']) => 'link',
                    isset($item['separator']) => 'separator',
                    isset($item['header']) => 'header',
                    default => 'divider',
                },
                'id' => $id,
                'title' => (string) ($item['head'] ?? $item['link'] ?? $item['separator'] ?? $item['header'] ?? ''),
                'icon' => $item['icon'] ?? null,
                'can' => $can,
                'unless' => $item['unless'] ?? null,
                'route' => $item['route'] ?? null,
                'params' => $item['params'] ?? [],
                'url' => $item['url'] ?? null,
                'soon' => (bool) ($item['soon'] ?? false),
                'badge' => $item['badge'] ?? null,
                'superadmin' => (bool) ($item['superadmin'] ?? false),
                'gates' => $can === null ? $gates : array_merge($gates, [$can]),
                'children' => [],
            ];
            if ($node['type'] === 'head') {
                $node['children'] = $this->normaliseLevel($item['children'] ?? [], $id, $node['gates']);
            }
            $out[] = $node;
        }

        return $out;
    }

    /**
     * The access-map rule (DEC-179) on the route a raw link opens: by route name, or for a `url` link by its path.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>|null
     */
    private function ruleFor(array $item): ?array
    {
        if ($this->rules === null) {
            $map = app(AccessMap::class);
            $this->rules = ['byRoute' => $map->rules(), 'byPath' => []];
            if ($this->rules['byRoute'] !== []) {
                $this->rules['byPath'] = $map->rulesByPath();
            }
        }
        if ($this->rules['byRoute'] === []) {
            return null;
        }
        if (isset($item['route'])) {
            return $this->rules['byRoute'][$item['route']] ?? null;
        }
        if (isset($item['url'])) {
            $path = '/'.trim((string) config('backpack.base.route_prefix', 'admin'), '/').'/'.trim((string) $item['url'], '/');

            return $this->rules['byPath'][$path] ?? null;
        }

        return null;
    }

    /**
     * Whether a link's screen is registered in this copy: its route name, or for a `url` link its GET path. Always true
     * while no route is registered yet (nothing to compare with). DEC-355: the WABA edition drops whole modules.
     *
     * @param  array<string, mixed>  $item
     */
    private function served(array $item): bool
    {
        if ($this->servedPaths === null) {
            $this->servedPaths = [];
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (in_array('GET', $route->methods(), true)) {
                    $this->servedPaths[trim($route->uri(), '/')] = true;
                }
            }
        }
        if ($this->servedPaths === []) {
            return true;
        }
        if (isset($item['route'])) {
            return Route::has((string) $item['route']);
        }
        if (isset($item['url'])) {
            $path = trim((string) config('backpack.base.route_prefix', 'admin'), '/').'/'.trim((string) $item['url'], '/');

            return isset($this->servedPaths[trim($path, '/')]);
        }

        return true;
    }

    /**
     * Replace `source` entries with the links they stand for (pricing masters, price lists).
     *
     * @param  list<array<string, mixed>>  $raw
     * @return list<array<string, mixed>>
     */
    private function expandSources(array $raw): array
    {
        $out = [];
        foreach ($raw as $item) {
            if (isset($item['source']) && ! class_exists(MasterRegistry::class)) {
                continue;   // DEC-355: the pricing sources are not in the WABA edition
            }
            match ($item['source'] ?? null) {
                // DEC-227: `only` / `except` (master keys) split the masters into sub-menus (Add-ons, Discounts, RTO & Insurance)
                'pricing_masters' => array_push($out, ...array_map(fn ($m) => [
                    'link' => $m->label(), 'icon' => $m->icon(), 'route' => 'pricing.masters.index', 'params' => [$m->key()],
                    // DEC-222: the source's own `can` (the menu code) when it has one, else each master's view
                    'can' => $item['can'] ?? PermissionCode::with($m->permission(), 'VIEW'),
                ], $this->mastersOf($item))),
                'price_lists' => array_push($out, ...array_map(fn (string $key, array $def) => [
                    'link' => $def['label'], 'icon' => 'la-list', 'route' => 'pricing.price-list.show', 'params' => [$key],
                ] + (isset($item['can']) ? ['can' => $item['can']] : []), array_keys(PriceListService::LISTS), array_values(PriceListService::LISTS))),
                default => $out[] = $item,
            };
        }

        return $out;
    }

    /**
     * The pricing masters a `pricing_masters` source stands for: `only` keys in the order listed (DEC-282), else the
     * registry order less `except`.
     *
     * @param  array<string, mixed>  $item
     * @return list<MasterDefinition>
     */
    private function mastersOf(array $item): array
    {
        $all = array_filter(MasterRegistry::all(), fn ($m) => ! in_array($m->key(), $item['except'] ?? [], true));
        if (! isset($item['only'])) {
            return array_values($all);
        }
        $byKey = [];
        foreach ($all as $m) {
            $byKey[$m->key()] = $m;
        }

        return array_values(array_filter(array_map(fn (string $key) => $byKey[$key] ?? null, $item['only'])));
    }

    /** @return list<string>|null */
    private function canOf(mixed $can): ?array
    {
        if ($can === null || $can === '' || $can === []) {
            return null;
        }

        return is_array($can) ? array_values((array) ($can['any'] ?? $can)) : [(string) $can];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private function filterLevel(array $nodes, Authorizable $user): array
    {
        $kept = [];
        foreach ($nodes as $node) {
            if ($node['can'] !== null && ! $this->passes($user, $node['can'])) {
                continue;
            }
            if ($node['superadmin'] && ! (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())) {
                continue;
            }
            if ($node['type'] === 'link' && $node['unless'] !== null && $user->can($node['unless'])) {
                continue;
            }
            if ($node['type'] === 'head') {
                $node['children'] = $this->filterLevel($node['children'], $user);
                if ($this->links($node['children']) === []) {
                    continue;
                }
            }
            $kept[] = $node;
        }

        return $this->tidy($kept);
    }

    /**
     * Drop separators / headers with nothing visible after them and dividers at the edges or next to each other.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private function tidy(array $nodes): array
    {
        $out = [];
        $lastType = null;
        $count = count($nodes);
        foreach ($nodes as $i => $node) {
            if (in_array($node['type'], ['separator', 'header'], true)) {
                $next = $nodes[$i + 1] ?? null;
                if ($next === null || ! in_array($next['type'], ['link', 'head'], true)) {
                    continue;
                }
            }
            if ($node['type'] === 'divider') {
                $rest = array_slice($nodes, $i + 1);
                $contentAfter = array_filter($rest, fn ($n) => in_array($n['type'], ['link', 'head'], true)) !== [];
                if ($lastType === null || $lastType === 'divider' || ! $contentAfter || $i === $count - 1) {
                    continue;
                }
            }
            $out[] = $node;
            $lastType = (string) $node['type'];
        }

        return $out;
    }

    /** @param list<string> $anyOf */
    private function passes(Authorizable $user, array $anyOf): bool
    {
        foreach ($anyOf as $code) {
            if ($user->can($code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  array<string, int>  $known
     * @return list<array<string, mixed>>
     */
    private function formLevel(array $nodes, array $known): array
    {
        $out = [];
        foreach ($nodes as $node) {
            if ($node['type'] === 'head') {
                $node['children'] = $this->formLevel($node['children'], $known);
                if ($node['children'] !== []) {
                    $out[] = $node;
                }
            } elseif ($node['type'] === 'link') {
                $codes = array_merge(...($node['gates'] ?: [[]]));
                $node['missing'] = array_values(array_filter(array_unique($codes), fn (string $c) => ! isset($known[$c])));
                $node['always'] = $node['gates'] === [] && ! $node['superadmin'];
                $out[] = $node;
            }
        }

        return $out;
    }
}
