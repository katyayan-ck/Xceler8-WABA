<?php

declare(strict_types=1);

namespace App\Services\IAM\Menu;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Str;

/**
 * Breadcrumbs on every admin screen (DEC-287, owner 21-11), built from the one menu definition (`config/admin_menu.php`
 * via MenuService): the menu link whose URL is the longest match of the current path gives the trail — Dashboard ›
 * the heads above it › the link — and a page below the link adds its own crumb (New / Edit / View, or the page title).
 * Heads are not pages, so they carry no link; every other crumb opens its page. A page that is in no menu shows
 * Dashboard › its title.
 *
 *   app(BreadcrumbService::class)->trail('/admin/pricing/masters/rsa/12/edit', backpack_user(), 'Edit · RSA');
 *   // [['label' => 'Dashboard', 'url' => '…/admin/dashboard'], ['label' => 'Admin', 'url' => null],
 *   //  ['label' => 'Vehicles Info', 'url' => null], ['label' => 'Price List', 'url' => null],
 *   //  ['label' => 'Other Elements', 'url' => null], ['label' => 'RSA', 'url' => '…/admin/pricing/masters/rsa'],
 *   //  ['label' => 'Edit', 'url' => null]]
 */
class BreadcrumbService
{
    /** Inject the menu. */
    public function __construct(private readonly MenuService $menu) {}

    /**
     * The trail of a path for a user; the last crumb is the current page (no link).
     *
     * @return list<array{label: string, url: string|null}>
     */
    public function trail(string $path, ?Authorizable $user, ?string $title = null): array
    {
        $path = $this->normalise($path);
        $home = $this->normalise((string) parse_url(backpack_url('dashboard'), PHP_URL_PATH));
        $crumbs = [['label' => __('ui.breadcrumbs.home'), 'url' => backpack_url('dashboard')]];
        if ($path === $home) {
            return [['label' => __('ui.breadcrumbs.home'), 'url' => null]];
        }

        $match = $this->match($this->menu->visibleFor($user), $path, []);
        if ($match === null) {
            $crumbs[] = ['label' => $this->clean($title) ?? Str::headline((string) Str::of($path)->afterLast('/')), 'url' => null];

            return $crumbs;
        }
        [$heads, $link, $linkPath] = $match;
        foreach ($heads as $head) {
            $crumbs[] = ['label' => $head, 'url' => null];
        }
        if ($linkPath === $path) {
            $crumbs[] = ['label' => (string) $link['title'], 'url' => null];

            return $crumbs;
        }
        $crumbs[] = ['label' => (string) $link['title'], 'url' => $this->menu->href($link)];
        $crumbs[] = ['label' => $this->below(substr($path, strlen($linkPath)), $title), 'url' => null];

        return $crumbs;
    }

    /**
     * The menu link with the longest path that is the current path or a parent of it (whole segments), with its heads.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<string>  $heads
     * @return array{0: list<string>, 1: array<string, mixed>, 2: string}|null
     */
    private function match(array $nodes, string $path, array $heads): ?array
    {
        $best = null;
        foreach ($nodes as $node) {
            if ($node['type'] === 'head') {
                $found = $this->match($node['children'], $path, [...$heads, (string) $node['title']]);
            } elseif ($node['type'] === 'link' && ! $node['soon']) {
                $linkPath = $this->normalise((string) parse_url($this->menu->href($node), PHP_URL_PATH));
                $found = $linkPath !== '' && ($path === $linkPath || str_starts_with($path, $linkPath.'/')) ? [$heads, $node, $linkPath] : null;
            } else {
                $found = null;
            }
            if ($found !== null && ($best === null || strlen($found[2]) > strlen($best[2]))) {
                $best = $found;
            }
        }

        return $best;
    }

    /** The crumb of a page below its menu link: New / Edit / View, else the page title, else the last segment. */
    private function below(string $rest, ?string $title): string
    {
        $last = (string) Str::of(trim($rest, '/'))->afterLast('/');

        return match (true) {
            $last === 'create' => __('ui.breadcrumbs.new'),
            $last === 'edit' => __('ui.breadcrumbs.edit'),
            $last === 'show' || ctype_digit($last) => __('ui.breadcrumbs.view'),
            default => $this->clean($title) ?? Str::headline($last),
        };
    }

    /** A page title as a crumb: the part before " · " / " - " (titles often repeat the record). */
    private function clean(?string $title): ?string
    {
        $title = trim(strip_tags((string) $title));

        return $title === '' ? null : trim((string) preg_split('/\s+[·\-|]\s+/u', $title)[0]);
    }

    /** A path without the trailing slash, lower-case. */
    private function normalise(string $path): string
    {
        return strtolower(rtrim('/'.ltrim($path, '/'), '/'));
    }
}
