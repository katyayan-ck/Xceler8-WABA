{{-- One head or item of the menu copy (DEC-174), in the top bar's markup (theme-tabler components/menu-dropdown):
     a top-level head is li.nav-item.dropdown, a nested head div.dropend with a .dropdown-submenu. The checkbox sits in
     front of the toggle (a sibling, so Bootstrap still finds the menu next to it). Gates travel as JSON: a list of
     "any of" permission lists, outermost first. --}}
@if ($node['type'] === 'head')
    @php
        $toggle = 'menu-toggle-'.$node['id'];
    @endphp
    @if ($depth === 0)
        <li class="nav-item dropdown xl-menu-head" data-id="{{ $node['id'] }}">
            <input type="checkbox" class="form-check-input xl-menu-check xl-menu-check-head" id="{{ $node['id'] }}" data-head="{{ $node['id'] }}" aria-label="{{ $node['title'] }} (all items)">
            <a class="nav-link dropdown-toggle" href="#" id="{{ $toggle }}" data-bs-toggle="dropdown" data-bs-auto-close="false" role="button" aria-expanded="false">
                @if ($node['icon'])<i class="nav-icon la {{ $node['icon'] }} d-block d-lg-none d-xl-block" aria-hidden="true"></i>@endif<span>{{ $node['title'] }}</span>
            </a>
            <div class="dropdown-menu" data-bs-popper="static" aria-labelledby="{{ $toggle }}">
                @foreach ($node['children'] as $child)
                    @include('admin.iam.partials.menu-tree-node', ['node' => $child, 'depth' => 1])
                @endforeach
            </div>
        </li>
    @else
        <div class="dropend xl-menu-head" data-id="{{ $node['id'] }}">
            <input type="checkbox" class="form-check-input xl-menu-check xl-menu-check-head" id="{{ $node['id'] }}" data-head="{{ $node['id'] }}" aria-label="{{ $node['title'] }} (all items)">
            <a class="dropdown-item dropdown-toggle" href="#" id="{{ $toggle }}" data-bs-toggle="dropdown" data-bs-auto-close="false" role="button" aria-expanded="false">
                @if ($node['icon'])<i class="nav-icon la {{ $node['icon'] }} d-block d-lg-none d-xl-block" aria-hidden="true"></i>@endif<span>{{ $node['title'] }}</span>
            </a>
            <div class="dropdown-menu dropdown-submenu" aria-labelledby="{{ $toggle }}">
                @foreach ($node['children'] as $child)
                    @include('admin.iam.partials.menu-tree-node', ['node' => $child, 'depth' => $depth + 1])
                @endforeach
            </div>
        </div>
    @endif
@else
    @php
        $lockReason = match (true) {
            $node['superadmin'] => 'Superadmin only',
            $node['always'] => 'Shown to every signed-in user',
            $node['unless'] !== null => 'Shown instead of the other entry when the user lacks '.$node['unless'],
            $node['missing'] !== [] => 'Permission not created yet: '.implode(', ', $node['missing']),
            default => null,
        };
        $own = $node['can'] ?? [];
        $codes = implode(' | ', array_merge(...($node['gates'] ?: [[]])));
    @endphp
    <label class="dropdown-item d-flex align-items-center justify-content-between gap-2 xl-menu-item" for="{{ $node['id'] }}"
           data-xl-tip="{{ $lockReason ?? ($codes !== '' ? $codes : '') }}">
        <span class="d-flex align-items-center gap-2">
            <input type="checkbox" class="form-check-input xl-menu-check xl-menu-check-item m-0" id="{{ $node['id'] }}"
                   data-gates='@json($node['gates'])' data-own='@json($own)' data-unless="{{ $node['unless'] }}"
                   @if ($lockReason) data-locked="{{ $node['always'] ? 'always' : 'locked' }}" disabled @endif>
            <span>@if ($node['icon'])<i class="la {{ $node['icon'] }} me-1" aria-hidden="true"></i>@endif{{ $node['title'] }}</span>
        </span>
        @if ($lockReason)<i class="la la-lock text-body-secondary" aria-hidden="true"></i>@endif
    </label>
@endif
