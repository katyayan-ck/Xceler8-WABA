{{-- IAM → RBAC → Access map (DEC-179, superadmin only): every admin route, the permissions its code checks, and the rule
     that overrides them at runtime (any one of the rule's permissions opens it). --}}
@extends(backpack_view('blank'))

@section('content')
<x-ui.page-header :title="$title" pretitle="IAM · RBAC" />

<div class="card mb-3" id="accessRuleCard">
    <div class="card-header"><h3 class="card-title mb-0">{{ __('iam.access_map.title') }} — edit a rule</h3></div>
    <div class="card-body">
        <p class="text-body-secondary small mb-3">
            Pick a route below (<i class="la la-pen" aria-hidden="true"></i>), choose the permissions that open it — <strong>any one</strong> of them —
            and save. Users holding one of them get in, and the route's own checks (shown under "Checks in the code") count as passed for
            that page. Users without any are refused. The menu and the designation / user forms follow. Reset brings back the check in the code.
        </p>
        <form method="POST" action="{{ route('iam.access-map.save') }}" class="row g-3">
            @csrf
            <div class="col-12 col-lg-4">
                <label for="ruleRoute" class="form-label">Route</label>
                <input type="text" id="ruleRoute" name="route_name" class="form-control" value="{{ old('route_name') }}" required readonly
                       placeholder="Pick a route from the list">
                @error('route_name')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                <div class="form-text" id="ruleDefaults"></div>
            </div>
            <div class="col-12 col-lg-5">
                <label for="rulePermissions" class="form-label">Permissions (any one opens it)</label>
                <x-ui.select name="permissions[]" id="rulePermissions" :options="$permissions" multiple placeholder="Pick one or more permissions" />
                @error('permissions')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                @error('permissions.*')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-lg-3">
                <label for="ruleNote" class="form-label">Note (why)</label>
                <input type="text" id="ruleNote" name="note" class="form-control" maxlength="500" value="{{ old('note') }}">
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="la la-save me-1" aria-hidden="true"></i>Save rule</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <label for="routeFilter" class="visually-hidden">Filter routes</label>
            <input type="search" id="routeFilter" class="form-control form-control-sm xl-toolbar-search" placeholder="Filter: route, URI, action or permission" autocomplete="off">
            <div class="form-check mb-0">
                <input type="checkbox" class="form-check-input" id="onlyRules">
                <label for="onlyRules" class="form-check-label small">Only routes with a rule</label>
            </div>
            <span class="badge text-bg-primary" id="routeCount">{{ count($routes) }} routes</span>
        </div>
        <div class="rbac-grid-wrap">
            <table class="table table-sm table-bordered align-middle mb-0 rbac-grid-table xl-access-table" data-xl="off">
                <thead>
                    <tr>
                        <th scope="col">Route</th>
                        <th scope="col">Method · URI</th>
                        <th scope="col">Action</th>
                        <th scope="col">Checks in the code</th>
                        <th scope="col">Rule (any one opens it)</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($routes as $r)
                        <tr class="xl-access-row{{ $r['rule'] ? ' xl-access-ruled' : '' }}"
                            data-search="{{ strtolower($r['name'].' '.$r['uri'].' '.$r['action'].' '.implode(' ', $r['defaults']).' '.implode(' ', $r['rule'] ?? []).' '.implode(' ', $r['door'])) }}"
                            data-route="{{ $r['name'] }}" data-rule='@json($r['rule'] ?? [])' data-defaults='@json($r['defaults'])' data-note="{{ $r['note'] }}">
                            <td class="font-monospace small">{{ $r['name'] }}</td>
                            <td class="small"><span class="text-body-secondary">{{ $r['methods'] }}</span> {{ $r['uri'] }}</td>
                            <td class="small">{{ $r['action'] }}</td>
                            <td class="small">
                                @forelse ($r['defaults'] as $code)
                                    <span class="badge bg-secondary-lt">{{ $code }}</span>
                                @empty
                                    <span class="text-body-secondary" data-xl-tip="No fixed permission found in the route or its action (a check built at runtime, a helper, or none). A rule here only adds a requirement.">none found</span>
                                @endforelse
                            </td>
                            <td class="small">
                                @if ($r['rule'])
                                    @foreach ($r['rule'] as $code)<span class="badge bg-primary-lt">{{ $code }}</span> @endforeach
                                    @if ($r['note'])<div class="text-body-secondary">{{ $r['note'] }}</div>@endif
                                @else
                                    <span class="text-body-secondary">the code's check</span>
                                    @if ($r['door'])
                                        <div class="text-body-secondary" data-xl-tip="DEC-210 (config/access_or.php): these permissions also open the route.">or: @foreach ($r['door'] as $code)<span class="badge bg-azure-lt">{{ $code }}</span> @endforeach</div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                <div class="xl-row-actions">
                                    <x-ui.row-action action="edit" type="button" class="js-edit-rule" tip="Set the permissions that open this route" />
                                    @if ($r['rule'])
                                        <form method="POST" action="{{ route('iam.access-map.reset') }}" class="d-inline js-reset-rule">
                                            @csrf
                                            <input type="hidden" name="route_name" value="{{ $r['name'] }}">
                                            <x-ui.row-action action="restore" type="submit" tip="Reset to the check in the code" />
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<script>
(function () {
    const rows = Array.from(document.querySelectorAll('.xl-access-row'));
    const filter = document.getElementById('routeFilter');
    const only = document.getElementById('onlyRules');
    const count = document.getElementById('routeCount');
    function apply() {
        const q = filter.value.trim().toLowerCase();
        let shown = 0;
        rows.forEach((row) => {
            const hit = (q === '' || row.dataset.search.includes(q)) && (!only.checked || row.classList.contains('xl-access-ruled'));
            row.classList.toggle('d-none', !hit);
            shown += hit ? 1 : 0;
        });
        count.textContent = shown + ' routes';
    }
    filter.addEventListener('input', apply);
    filter.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    only.addEventListener('change', apply);

    // edit: fill the form with the route, its rule (or its code checks as a starting point) and note
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-edit-rule');
        if (!btn) return;
        const row = btn.closest('.xl-access-row');
        const rule = JSON.parse(row.dataset.rule || '[]');
        const defaults = JSON.parse(row.dataset.defaults || '[]');
        document.getElementById('ruleRoute').value = row.dataset.route;
        document.getElementById('ruleNote').value = row.dataset.note || '';
        document.getElementById('ruleDefaults').textContent = defaults.length ? 'Checks in the code: ' + defaults.join(', ') : 'No fixed check found in the code for this route.';
        const select = document.getElementById('rulePermissions');
        const pick = new Set(rule.length ? rule : defaults);
        Array.from(select.options).forEach((o) => { o.selected = pick.has(o.value); });
        if (window.jQuery && window.jQuery(select).data('select2')) { window.jQuery(select).trigger('change.select2'); }
        document.getElementById('accessRuleCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    document.querySelectorAll('.js-reset-rule').forEach((form) => form.addEventListener('submit', (e) => {
        if (!window.confirm('Reset ' + form.querySelector('[name=route_name]').value + ' to the check in the code?')) { e.preventDefault(); }
    }));
})();
</script>
@endpush
