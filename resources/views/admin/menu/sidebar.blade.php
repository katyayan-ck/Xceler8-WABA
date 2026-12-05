{{-- The sidebar (DEC-174 / DEC-178): built from config/admin_menu.php — an entry shows when the user holds the permission
     of the page it opens (App\Services\IAM\Menu\MenuService). The only menu source. --}}
@php
    $menuService = app(\App\Services\IAM\Menu\MenuService::class);
    $menuNodes = $menuService->visibleFor(backpack_user());
    $menuCounts = collect($menuService->links($menuNodes))->contains(fn ($n) => $n['badge'] !== null)
        ? app(\App\Services\Sales\MenuCountService::class)->counts()   // DEC-131: cached per data scope
        : [];
@endphp
@foreach ($menuNodes as $node)
    @include('admin.menu.node', ['node' => $node, 'depth' => 0])
@endforeach
