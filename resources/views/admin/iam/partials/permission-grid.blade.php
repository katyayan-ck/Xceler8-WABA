{{-- Permission grid (owner 17-10, DEC-174): one row per process — Module | Process | P1 … Pn — with a checkbox on the
     module, the process and every permission. P1 is always the process's View (the minimum: no view, no process).
     Same classes / data attributes as the tree, so public/js/xl-permission-tree.js and the menu tab drive it:
     ticking a module or process ticks everything below it, unticking clears it, a parent is partial while only some of
     its permissions are ticked; ticking an action ticks the View, unticking the View clears the process.
     $tree = PermissionTreeService::buildTree(). --}}
@php
    $viewFirst = function (array $permissions): array {
        usort($permissions, fn ($a, $b) => [! str_ends_with($a['code'], '.vw')] <=> [! str_ends_with($b['code'], '.vw')]);

        return $permissions;
    };
    $columns = max(1, collect($tree)->flatMap(fn ($m) => $m['processes'])->map(fn ($p) => count($p['permissions']))->max() ?? 1);
@endphp
<div class="rbac-tree rbac-grid" id="rbacTree">
    <div class="rbac-toolbar">
        <label for="rbacFilter" class="visually-hidden">Filter permissions</label>
        <input type="search" id="rbacFilter" class="form-control form-control-sm rbac-filter" placeholder="Filter: module, process, permission or description" autocomplete="off">
    </div>
    <div class="rbac-grid-wrap">   {{-- not .table-responsive: Backpack forces overflow visible on it; this box pans both ways --}}
        <table class="table table-sm table-bordered align-middle mb-0 rbac-grid-table" data-xl="off">
            <thead>
                <tr>
                    <th scope="col" class="rbac-grid-module">Module</th>
                    <th scope="col" class="rbac-grid-process">Process</th>
                    @for ($i = 1; $i <= $columns; $i++)
                        <th scope="col" class="rbac-grid-perm">P{{ $i }}@if ($i === 1)<span class="text-body-secondary fw-normal"> · view</span>@endif</th>
                    @endfor
                </tr>
            </thead>
            @foreach ($tree as $module)
                <tbody class="rbac-module" data-code="{{ $module['code'] }}">
                    @foreach ($module['processes'] as $p => $process)
                        @php $permissions = $viewFirst($process['permissions']); @endphp
                        <tr class="rbac-process" data-code="{{ $process['code'] }}" data-module="{{ $module['code'] }}"
                            data-search="{{ strtolower($module['label'].' '.$process['label'].' '.$process['code']) }}">
                            @if ($p === 0)
                                <th scope="rowgroup" rowspan="{{ count($module['processes']) }}" class="rbac-row-module rbac-grid-module">
                                    <div class="d-flex align-items-center gap-1">
                                        <input type="checkbox" class="rbac-check rbac-check-module" id="mod-{{ $module['code'] }}"
                                               data-level="module" data-code="{{ $module['code'] }}">
                                        <label for="mod-{{ $module['code'] }}" class="rbac-label rbac-label-module" title="{{ $module['description'] ?? '' }}">{{ $module['label'] }}</label>
                                    </div>
                                    <span class="rbac-count" data-count-for="{{ $module['code'] }}">0/0</span>
                                </th>
                            @endif
                            <td class="rbac-row-process rbac-grid-process">
                                <div class="d-flex align-items-center gap-1">
                                    <input type="checkbox" class="rbac-check rbac-check-process" id="proc-{{ $module['code'] }}-{{ $process['code'] }}"
                                           data-level="process" data-code="{{ $process['code'] }}" data-module="{{ $module['code'] }}">
                                    <label for="proc-{{ $module['code'] }}-{{ $process['code'] }}" class="rbac-label rbac-label-process" title="{{ $process['description'] ?? '' }}">{{ $process['label'] }}</label>
                                    <span class="rbac-count" data-count-for="{{ $module['code'] }}.{{ $process['code'] }}">0/0</span>
                                </div>
                            </td>
                            @for ($i = 0; $i < $columns; $i++)
                                @php $permission = $permissions[$i] ?? null; @endphp
                                @if ($permission)
                                    <td class="rbac-row-perm rbac-grid-perm{{ str_ends_with($permission['code'], '.vw') ? ' rbac-perm-view' : '' }}" data-code="{{ $permission['code'] }}"
                                        data-search="{{ strtolower($permission['label'].' '.$permission['code'].' '.($permission['description'] ?? '')) }}">
                                        <div class="d-flex align-items-center gap-1">
                                            <input type="checkbox" class="rbac-check rbac-check-perm" id="perm-{{ $permission['code'] }}"
                                                   data-level="perm" data-code="{{ $permission['code'] }}"
                                                   data-process="{{ $process['code'] }}" data-module="{{ $module['code'] }}">
                                            <label for="perm-{{ $permission['code'] }}" class="rbac-label rbac-label-perm"
                                                   title="{{ $permission['code'] }}{{ ! empty($permission['description']) ? ' — '.$permission['description'] : '' }}">{{ $permission['label'] }}</label>
                                            <span class="rbac-state-badge"></span>
                                        </div>
                                    </td>
                                @else
                                    <td class="rbac-grid-empty"></td>
                                @endif
                            @endfor
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
</div>
