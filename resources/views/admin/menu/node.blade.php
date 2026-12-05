{{-- One menu node (DEC-174): head (dropdown, nested below the top level), link, separator, header or divider. --}}
@switch($node['type'])
    @case('head')
        <x-backpack::menu-dropdown :title="$node['title']" :icon="$node['icon'] ? 'la '.$node['icon'] : null" :nested="$depth > 0">
            @foreach ($node['children'] as $child)
                @include('admin.menu.node', ['node' => $child, 'depth' => $depth + 1])
            @endforeach
        </x-backpack::menu-dropdown>
        @break
    @case('link')
        <a class="dropdown-item d-flex align-items-center justify-content-between" href="{{ $menuService->href($node) }}">
            <span>@if ($node['icon'])<i class="la {{ $node['icon'] }} me-2"></i>@endif{{ $node['title'] }}</span>
            @if ($node['badge'] !== null)
                <span class="badge rounded-pill bg-secondary-lt">{{ $menuCounts[$node['badge']] ?? 0 }}</span>
            @endif
        </a>
        @break
    @case('separator')
        <x-backpack::menu-separator :title="$node['title']" />
        @break
    @case('header')
        <h6 class="dropdown-header">{{ $node['title'] }}</h6>
        @break
    @default
        <div class="dropdown-divider"></div>
@endswitch
