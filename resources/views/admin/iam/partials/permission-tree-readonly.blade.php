{{-- Read-only Module -> Process -> Permission tree (My account → Access, owner 05-10): the same compact look as the
     designation / user editor (public/css/xl-ui.css .rbac-*), built on <details> so +/- works without a script.
     $tree = PermissionTreeService::buildTree() shape (here: only the permissions the user holds). Hover = description. --}}
<div class="rbac-tree rbac-readonly">
    @foreach ($tree as $module)
        @php $count = collect($module['processes'])->sum(fn ($p) => count($p['permissions'])); @endphp
        <details class="rbac-module">
            <summary class="rbac-row rbac-row-module">
                <span class="rbac-caret" aria-hidden="true"></span>
                <span class="rbac-label rbac-label-module" title="{{ $module['description'] ?? '' }}">{{ $module['label'] }}</span>
                <span class="rbac-count">{{ $count }}</span>
            </summary>
            <div class="rbac-module-body">
                @foreach ($module['processes'] as $process)
                    <details class="rbac-process" open>
                        <summary class="rbac-row rbac-row-process">
                            <span class="rbac-caret" aria-hidden="true"></span>
                            <span class="rbac-label rbac-label-process" title="{{ $process['description'] ?? '' }}">{{ $process['label'] }}</span>
                            <span class="rbac-count">{{ count($process['permissions']) }}</span>
                        </summary>
                        <div class="rbac-process-body">
                            @foreach ($process['permissions'] as $permission)
                                <span class="rbac-row rbac-row-perm" title="{{ $permission['code'] }}{{ ! empty($permission['description']) ? ' — '.$permission['description'] : '' }}">
                                    <span class="rbac-label rbac-label-perm">{{ $permission['label'] }}</span>
                                </span>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>
        </details>
    @endforeach
</div>
