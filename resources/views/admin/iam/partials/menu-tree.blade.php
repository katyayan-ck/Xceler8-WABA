{{-- DEC-174: a working copy of the top-bar menu for the designation / user forms — the same dropdowns and nested
     sub-menus (Backpack's menu-dropdown markup), with a checkbox in front of every head and item. Driven by the
     permission grid on the same page (public/js/xl-menu-tree.js): an item is ticked when every permission on its path
     is; ticking it grants them, unticking it removes its own (a view takes the screen's actions with it); a head is
     ticked / partial / clear from the items under it. Items open to everyone, "instead of" items and items whose
     permission is not created yet are locked. Items are labels, not links: ticking never navigates. --}}
@php($menuTree = $menuTree ?? app(\App\Services\IAM\Menu\MenuService::class)->formTree())
<div class="xl-menu-tree" id="menuTree">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <span class="badge text-bg-primary" id="menuCountBadge">0 / 0 menu items</span>
        <span class="text-body-secondary small">Open a menu as in the top bar; tick to grant, untick to remove. The Permissions tab changes with it.</span>
    </div>
    <div class="navbar navbar-expand-lg xl-menu-replica">
        <ul class="navbar-nav flex-wrap">
            @foreach ($menuTree as $node)
                @include('admin.iam.partials.menu-tree-node', ['node' => $node, 'depth' => 0])
            @endforeach
        </ul>
    </div>
</div>
