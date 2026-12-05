{{-- DEC-176: the permissions arranged by the menu — Menu path | P1 … Pn. Every head and entry of the menu is a row (at any
     depth), carrying the permissions that sit on it (MenuService::permissionTree: placed from the menu definition, no
     upkeep); "Not in the menu" lists the rest by module / process. A row's checkbox covers everything below it
     (ticked / partial / clear). Each permission appears once; the boxes drive the module grid (public/js/xl-permission-menu.js),
     which stays the one that is saved. $tree = PermissionTreeService::buildTree(). --}}
@php
    $catalogue = \App\Services\IAM\Menu\MenuService::catalogue($tree);
    $byMenu = app(\App\Services\IAM\Menu\MenuService::class)->permissionTree($catalogue);
    $widest = function (array $nodes) use (&$widest): int {
        $max = 0;
        foreach ($nodes as $node) {
            $max = max($max, count($node['perms']), $widest($node['children']));
        }

        return $max;
    };
    $columns = max(1, $widest($byMenu['nodes']), collect($byMenu['unplaced'])->map(fn ($g) => count($g['perms']))->max() ?? 0);
@endphp
<div class="rbac-tree rbac-grid xl-pm" id="permMenu">
    <div class="d-flex flex-wrap align-items-center gap-2 pb-2">
        <label for="pmFilter" class="visually-hidden">Filter the menu</label>
        <input type="search" id="pmFilter" class="form-control form-control-sm rbac-filter" placeholder="Filter: menu entry, permission or code" autocomplete="off">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-pm-expand="1">Expand all</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-pm-expand="0">Collapse all</button>
    </div>
    <div class="rbac-grid-wrap">   {{-- own scroll box (not .table-responsive: Backpack forces it visible) --}}
        <table class="table table-sm table-bordered align-middle mb-0 rbac-grid-table" data-xl="off">
            <thead>
                <tr>
                    <th scope="col" class="xl-pm-name">Menu</th>
                    @for ($i = 1; $i <= $columns; $i++)
                        <th scope="col" class="rbac-grid-perm">P{{ $i }}</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @foreach ($byMenu['nodes'] as $node)
                    @include('admin.iam.partials.permission-menu-row', ['node' => $node, 'depth' => 0])
                @endforeach
            </tbody>
            @if ($byMenu['unplaced'] !== [])
                <tbody class="xl-pm-unplaced">
                    <tr class="xl-pm-row" data-path="np" data-depth="0">
                        <th scope="row" class="xl-pm-name xl-pm-d0">
                            <div class="d-flex align-items-center gap-1">
                                <button type="button" class="rbac-caret" aria-label="Expand / collapse Not in the menu"></button>
                                <input type="checkbox" class="rbac-check xl-pm-check-row" id="pm-row-np" aria-label="Every permission not in the menu">
                                <label for="pm-row-np" class="rbac-label fw-semibold">Not in the menu</label>
                                <span class="rbac-count" data-pm-count="np">0/0</span>
                            </div>
                        </th>
                        <td colspan="{{ $columns }}" class="text-body-secondary small">Screens reached from My Account, a page or the API — or not in the menu yet</td>
                    </tr>
                    @foreach ($byMenu['unplaced'] as $g => $group)
                        @include('admin.iam.partials.permission-menu-row', ['node' => [
                            'id' => 'np-'.$g, 'type' => 'link', 'title' => $group['module'].' › '.$group['process'], 'icon' => null,
                            'perms' => $group['perms'], 'children' => [],
                        ], 'depth' => 1])
                    @endforeach
                </tbody>
            @endif
        </table>
    </div>
</div>
