{{-- One row of the by-menu permission grid (DEC-176) and, for a head, the rows below it. Uses $catalogue / $columns of
     permission-menu-grid.blade.php. data-path = the node id, so a row's subtree = the rows whose path starts with it. --}}
@php
    $isHead = $node['type'] === 'head';
@endphp
<tr class="xl-pm-row{{ $isHead ? ' xl-pm-head' : '' }}" data-path="{{ $node['id'] }}" data-depth="{{ $depth }}"
    data-search="{{ strtolower($node['title'].' '.implode(' ', $node['perms'])) }}">
    <th scope="row" class="xl-pm-name xl-pm-d{{ min($depth, 6) }}">
        <div class="d-flex align-items-center gap-1">
            @if ($isHead)
                <button type="button" class="rbac-caret" aria-label="Expand / collapse {{ $node['title'] }}"></button>
            @else
                <span class="xl-pm-leaf" aria-hidden="true"></span>
            @endif
            <input type="checkbox" class="rbac-check xl-pm-check-row" id="pm-row-{{ $node['id'] }}" aria-label="{{ $node['title'] }} (everything below)">
            <label for="pm-row-{{ $node['id'] }}" class="rbac-label {{ $isHead ? 'fw-semibold' : '' }}">
                @if ($node['icon'])<i class="la {{ $node['icon'] }} me-1" aria-hidden="true"></i>@endif{{ $node['title'] }}
            </label>
            <span class="rbac-count" data-pm-count="{{ $node['id'] }}">0/0</span>
        </div>
    </th>
    @for ($i = 0; $i < $columns; $i++)
        @php
            $code = $node['perms'][$i] ?? null;
            $info = $code !== null ? ($catalogue[$code] ?? null) : null;
        @endphp
        @if ($code !== null)
            <td class="rbac-grid-perm{{ str_ends_with($code, '.vw') ? ' rbac-perm-view' : '' }}">
                <div class="d-flex align-items-center gap-1">
                    <input type="checkbox" class="rbac-check xl-pm-check" id="pm-{{ $node['id'] }}-{{ $i }}" data-code="{{ $code }}">
                    <label for="pm-{{ $node['id'] }}-{{ $i }}" class="rbac-label rbac-label-perm"
                           title="{{ $code }}{{ ! empty($info['description']) ? ' — '.$info['description'] : '' }}">{{ $info['label'] ?? $code }}<span class="xl-pm-proc">{{ $info ? ' · '.$info['process_label'] : '' }}</span></label>
                </div>
            </td>
        @else
            <td class="rbac-grid-empty"></td>
        @endif
    @endfor
</tr>
@foreach ($node['children'] as $child)
    @include('admin.iam.partials.permission-menu-row', ['node' => $child, 'depth' => $depth + 1])
@endforeach
