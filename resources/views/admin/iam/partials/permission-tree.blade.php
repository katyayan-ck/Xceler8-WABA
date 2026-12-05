{{-- Module -> Process -> Permission tree (compact folder tree, owner 05-10). Shared by the designation and user forms
     and demo/roles + demo/users.
     - +/- box at module and process level (modules start collapsed); permissions of a process sit inline as chips.
     - Every label carries its description as hover text (DEC-104); the filter box matches label, code and description.
     - Ticking a module / process selects or clears everything below it (public/js/xl-permission-tree.js); checkbox states are set
       by JS after render, based on the role / user being edited. --}}
<div class="rbac-tree" id="rbacTree">
    <div class="rbac-toolbar">
        <label for="rbacFilter" class="visually-hidden">Filter permissions</label>
        <input type="search" id="rbacFilter" class="form-control form-control-sm rbac-filter" placeholder="Filter: module, process, permission or description" autocomplete="off">
    </div>
    @foreach ($tree as $module)
        <div class="rbac-module collapsed" data-code="{{ $module['code'] }}">
            <div class="rbac-row rbac-row-module">
                <button type="button" class="rbac-caret" aria-label="Expand / collapse {{ $module['label'] }}"></button>
                <input type="checkbox" class="rbac-check rbac-check-module" id="mod-{{ $module['code'] }}"
                       data-level="module" data-code="{{ $module['code'] }}">
                <label for="mod-{{ $module['code'] }}" class="rbac-label rbac-label-module" title="{{ $module['description'] ?? '' }}">{{ $module['label'] }}</label>
                <span class="rbac-count" data-count-for="{{ $module['code'] }}">0/0</span>
            </div>
            <div class="rbac-module-body">
                @foreach ($module['processes'] as $process)
                    <div class="rbac-process" data-code="{{ $process['code'] }}" data-module="{{ $module['code'] }}">
                        <div class="rbac-row rbac-row-process">
                            <button type="button" class="rbac-caret" aria-label="Expand / collapse {{ $process['label'] }}"></button>
                            <input type="checkbox" class="rbac-check rbac-check-process" id="proc-{{ $module['code'] }}-{{ $process['code'] }}"
                                   data-level="process" data-code="{{ $process['code'] }}" data-module="{{ $module['code'] }}">
                            <label for="proc-{{ $module['code'] }}-{{ $process['code'] }}" class="rbac-label rbac-label-process" title="{{ $process['description'] ?? '' }}">{{ $process['label'] }}</label>
                            <span class="rbac-count" data-count-for="{{ $module['code'] }}.{{ $process['code'] }}">0/0</span>
                        </div>
                        <div class="rbac-process-body">
                            @foreach ($process['permissions'] as $permission)
                                <div class="rbac-row rbac-row-perm" data-code="{{ $permission['code'] }}"
                                     data-search="{{ strtolower($module['label'].' '.$process['label'].' '.$permission['label'].' '.$permission['code'].' '.($permission['description'] ?? '')) }}">
                                    <input type="checkbox" class="rbac-check rbac-check-perm" id="perm-{{ $permission['code'] }}"
                                           data-level="perm" data-code="{{ $permission['code'] }}"
                                           data-process="{{ $process['code'] }}" data-module="{{ $module['code'] }}">
                                    <label for="perm-{{ $permission['code'] }}" class="rbac-label rbac-label-perm"
                                           title="{{ $permission['code'] }}{{ ! empty($permission['description']) ? ' — '.$permission['description'] : '' }}">{{ $permission['label'] }}</label>
                                    <span class="rbac-state-badge"></span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
