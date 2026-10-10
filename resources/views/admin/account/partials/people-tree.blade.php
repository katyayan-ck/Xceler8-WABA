{{-- A reporting tree, multi-branch to any depth (My account → My upline / My downline, owner 05-10).
     $nodes = MyAccountService::hierarchy() nodes {name, code, designation, branch, me, children, team}; $depth = level of
     these nodes (0 = the root). The same markup is drawn as an org chart or an outline by people-tree-view (CSS only).
     <details> gives open / close without a script: the root level starts open, deeper branches closed
     ($openDepth, default 1 = the root shows its direct reports). --}}
@php $depth ??= 0; $openDepth ??= 1; @endphp
<ul class="xl-people-tree">
    @foreach ($nodes as $person)
        <li>
            @if ($person['children'] !== [])
                <details @if ($depth < $openDepth) open @endif>
                    <summary>@include('admin.account.partials.people-node', ['person' => $person])</summary>
                    @include('admin.account.partials.people-tree', ['nodes' => $person['children'], 'depth' => $depth + 1, 'openDepth' => $openDepth])
                </details>
            @else
                <div class="xl-people-leaf">@include('admin.account.partials.people-node', ['person' => $person])</div>
            @endif
        </li>
    @endforeach
</ul>
