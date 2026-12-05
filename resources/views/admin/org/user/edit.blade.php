@extends(backpack_view('blank'))

@section('title', 'Edit User - ' . $user->username)

@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="'Edit User — '.$user->username" pretitle="Organisation · Users" :pretitle-url="route('org.user.index')">
        <a href="{{ backpack_url('org/user/'.$user->id.'/show') }}" class="btn btn-outline-primary btn-sm"><i class="la la-eye"></i> View</a>
        <a href="{{ route('org.user.index') }}" class="btn btn-outline-secondary btn-sm"><i class="la la-arrow-left"></i> Back to list</a>
    </x-ui.page-header>
    <div class="row">
        <div class="col-lg-10 mx-auto">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>

                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ backpack_url('org/user/'.$user->id) }}" id="userForm">
                        @csrf
                        @method('PUT')

                        <h5 class="mb-3">Person</h5>
                        <div class="mb-3 p-3 border rounded">
                            <div class="fw-bold">{{ $person?->display_name ?: $person?->full_name ?: '—' }}</div>
                            <div class="small text-muted">
                                {{ $person?->person_code }} · {{ $person?->primary_mobile }} · {{ $person?->primary_email }}
                            </div>
                        </div>

                        <hr class="my-4">

                        <h5 class="mb-3">Account</h5>
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label for="user_type_code">User Type <span class="text-danger">*</span></label>
                                <select name="user_type_code" id="user_type_code" class="form-select" required>
                                    <option value="">Select</option>
                                    @foreach ($userTypes as $type)
                                        <option value="{{ $type->code }}" @selected(strtoupper((string) old('user_type_code', $userTypeCode)) === strtoupper($type->code))>{{ $type->display_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="date_of_joining">Date of Joining</label>
                                <x-ui.date name="date_of_joining" id="date_of_joining" :value="old('date_of_joining', $employee?->joining_date)" />
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="f-username">Username / Display Name <span class="text-danger">*</span></label>
                                <input id="f-username" type="text" name="username" class="form-control" value="{{ old('username', $user->username) }}" required>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="f-password">Password</label>
                                <input id="f-password" type="password" name="password" class="form-control" minlength="8" placeholder="Leave blank to keep current">
                            </div>
                        </div>

                        {{-- DEC-119: employees show their employee code (fixed once created) and an optional Mile ID --}}
                        <div class="row hidden-card" id="employeeRow">
                            <div class="col-md-3 mb-3">
                                <label for="f-emp_code">Employee Code</label>
                                <input id="f-emp_code" type="text" class="form-control" value="{{ $employee?->code ?? 'Assigned when saved as an employee' }}" readonly>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="f-mile_id">Mile ID</label>
                                <input id="f-mile_id" type="text" name="mile_id" class="form-control" maxlength="30" value="{{ old('mile_id', $employee?->mile_id) }}">
                            </div>
                        </div>
                        {{-- DEC-119: non-employees get the role named after their user type, automatically (no Role dropdown) --}}
                        <div class="row hidden-card" id="nonEmployeeRoleRow">
                            <div class="col-12 mb-3 text-body-secondary small">
                                <i class="la la-info-circle me-1" aria-hidden="true"></i>Role: <strong id="typeRoleName">—</strong> — assigned automatically for this user type.
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <div class="form-check">
                                    <input type="checkbox" name="is_active" value="1" class="form-check-input" id="is_active" {{ old('is_active', $user->is_active) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                        </div>

                        <div id="orgCard" class="hidden-card">
                            <hr class="my-4">
                            <h5 class="mb-1">Organisation</h5>
                            <p class="text-muted small">Changing any of these requires a reason and effective date — recorded in Employment History.</p>
                            {{-- DEC-119: saved values outside the rules (legacy data) are listed before they are removed on save --}}
                            <div id="orgDroppedNotice" class="alert alert-warning small d-none" role="status">
                                These saved values no longer fit (already the primary, or not under the chosen primary / add-on parents)
                                and will be removed when you save — give a reason below:
                                <ul class="mb-0 mt-1"></ul>
                            </div>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="designation_code">Designation (Role) <span class="text-danger">*</span></label>
                                    <select name="designation_code" id="designation_code" class="form-select org-field" data-original="{{ $employee?->designation_code }}">
                                        <option value="">Select</option>
                                        @foreach ($designations as $d)
                                            <option value="{{ $d->code }}" @selected(old('designation_code', $employee?->designation_code) === $d->code)>{{ $d->name }} ({{ $d->rank_label }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="vertical_codes">Verticals <span class="required-mark">*</span></label>
                                    <x-ui.select name="vertical_codes[]" id="vertical_codes" :options="$verticals->pluck('name', 'code')" multiple
                                                 data-initial="{{ json_encode(old('vertical_codes', $currentVerticals)) }}" />
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="reporting_manager_code">Reporting to</label>
                                    <select name="reporting_manager_code" id="reporting_manager_code" class="form-select" data-xl="select2" data-placeholder="Search a user (name or employee code)">
                                        <option value="">— None —</option>
                                        @foreach ($managers as $code => $label)
                                            @continue($code === ($employee?->code ?? ''))
                                            <option value="{{ $code }}" @selected(old('reporting_manager_code', $employee?->reporting_manager_code) === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_branch_code">Primary Branch <span class="text-danger">*</span></label>
                                    <select name="primary_branch_code" id="primary_branch_code" class="form-select org-field" data-original="{{ $employee?->primary_branch_code }}">
                                        <option value="">Select</option>
                                        @foreach ($branches as $b)
                                            <option value="{{ $b->code }}" @selected(old('primary_branch_code', $employee?->primary_branch_code) === $b->code)>{{ $b->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_branch_codes">Addon Branches</label>
                                    <x-ui.select name="addon_branch_codes[]" id="addon_branch_codes" class="org-field-multi" :options="$branches->pluck('name', 'code')" multiple data-initial="{{ json_encode(old('addon_branch_codes', $currentAddonScopes['branch'] ?? [])) }}" />
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_loc_code">Primary Location <span class="text-danger">*</span></label>
                                    <select name="primary_loc_code" id="primary_loc_code" class="form-select org-field" data-initial="{{ old('primary_loc_code', $employee?->primary_loc_code) }}"></select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_loc_codes">Addon Locations</label>
                                    <x-ui.select name="addon_loc_codes[]" id="addon_loc_codes" class="org-field-multi" multiple data-initial="{{ json_encode(old('addon_loc_codes', $currentAddonScopes['location'] ?? [])) }}" />
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_dept_code">Primary Department <span class="text-danger">*</span></label>
                                    <select name="primary_dept_code" id="primary_dept_code" class="form-select org-field" data-original="{{ $employee?->primary_dept_code }}">
                                        <option value="">Select</option>
                                        @foreach ($departments as $dept)
                                            <option value="{{ $dept->code }}" @selected(old('primary_dept_code', $employee?->primary_dept_code) === $dept->code)>{{ $dept->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_dept_codes">Addon Departments</label>
                                    <x-ui.select name="addon_dept_codes[]" id="addon_dept_codes" class="org-field-multi" :options="$departments->pluck('name', 'code')" multiple data-initial="{{ json_encode(old('addon_dept_codes', $currentAddonScopes['department'] ?? [])) }}" />
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_div_code">Primary Division <span class="text-danger">*</span></label>
                                    <select name="primary_div_code" id="primary_div_code" class="form-select org-field" data-initial="{{ old('primary_div_code', $employee?->primary_div_code) }}"></select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_div_codes">Addon Divisions</label>
                                    <x-ui.select name="addon_div_codes[]" id="addon_div_codes" class="org-field-multi" multiple data-initial="{{ json_encode(old('addon_div_codes', $currentAddonScopes['division'] ?? [])) }}" />
                                </div>
                            </div>
                        </div>

                        <div id="vehicleCard" class="hidden-card">
                            <hr class="my-4">
                            <h5 class="mb-3">Vehicle Scope</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_segment_code">Primary Segment</label>
                                    <select name="primary_segment_code" id="primary_segment_code" class="form-select org-field" data-original="{{ $employee?->segment_code }}">
                                        <option value="">Select</option>
                                        @foreach ($segments as $s)
                                            <option value="{{ $s->code }}" @selected(old('primary_segment_code', $employee?->segment_code) === $s->code)>{{ $s->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_segment_codes">Addon Segments</label>
                                    <x-ui.select name="addon_segment_codes[]" id="addon_segment_codes" class="org-field-multi" :options="$segments->pluck('name', 'code')" multiple data-initial="{{ json_encode(old('addon_segment_codes', $currentAddonScopes['segment'] ?? [])) }}" />
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_sub_segment_code">Primary Sub Segment</label>
                                    <select name="primary_sub_segment_code" id="primary_sub_segment_code" class="form-select org-field" data-initial="{{ old('primary_sub_segment_code', $employee?->sub_segment_code) }}"></select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_sub_segment_codes">Addon Sub Segments</label>
                                    <x-ui.select name="addon_sub_segment_codes[]" id="addon_sub_segment_codes" class="org-field-multi" multiple data-initial="{{ json_encode(old('addon_sub_segment_codes', $currentAddonScopes['sub_segment'] ?? [])) }}" />
                                </div>
                            </div>
                        </div>

                        <div id="orgChangeBlock" class="xl-org-change mt-2 mb-3">
                            <div class="fw-semibold text-warning mb-2"><i class="la la-exclamation-triangle"></i> Org/vehicle info changed — this will be recorded in Employment History</div>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="f-change_reason">Reason <span class="text-danger">*</span></label>
                                    <select id="f-change_reason" name="change_reason" class="form-select">
                                        <option value="">— select —</option>
                                        <option value="transfer" @selected(old('change_reason') === 'transfer')>Transfer</option>
                                        <option value="promotion" @selected(old('change_reason') === 'promotion')>Promotion</option>
                                        <option value="demotion" @selected(old('change_reason') === 'demotion')>Demotion</option>
                                        <option value="additional_charge" @selected(old('change_reason') === 'additional_charge')>Additional Charge</option>
                                        <option value="scope_change" @selected(old('change_reason') === 'scope_change')>Scope Change</option>
                                        <option value="designation_change" @selected(old('change_reason') === 'designation_change')>Designation Change</option>
                                        <option value="other" @selected(old('change_reason') === 'other')>Other</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="effective_date">Effective Date <span class="text-danger">*</span></label>
                                    <x-ui.date name="effective_date" id="effective_date" :value="old('effective_date', now()->toDateString())" />
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="f-remarks">Remarks</label>
                                <textarea id="f-remarks" name="remarks" class="form-control" rows="2">{{ old('remarks') }}</textarea>
                            </div>
                        </div>

                        <div id="permissionCard" class="hidden-card">
                            <hr class="my-4">
                            <h5 class="mb-3 d-flex justify-content-between align-items-center">
                                <span>Permissions</span>
                                <span class="badge text-bg-primary fs-6" id="totalCountBadge">0 / 0 permissions</span>
                            </h5>
                            <div class="mb-2">Designation: <strong id="permRoleName">—</strong></div>
                            <p class="text-muted small">Every permission the selected designation grants is pre-checked, plus this
                                user's own existing overrides. Add or remove individual permissions to change this user's overrides —
                                the designation's own permission set is never changed.</p>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <button type="button" class="btn btn-outline-danger btn-sm" id="resetPermsBtn">Reset to designation defaults</button>
                            </div>
                            <ul class="nav nav-tabs mb-2" role="tablist">
                                <li class="nav-item" role="presentation"><button type="button" class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabPermissions" role="tab">Permissions by module</button></li>
<li class="nav-item" role="presentation"><button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPermMenu" role="tab">Permissions by menu</button></li>
                                <li class="nav-item" role="presentation"><button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMenu" role="tab">Menu <span class="text-body-secondary small ms-1">(follows the permissions)</span></button></li>
                            </ul>
                            <div class="tab-content">
                                <div class="tab-pane fade show active" id="tabPermissions" role="tabpanel">
                                    @include('admin.iam.partials.permission-grid', ['tree' => $permissionTree])
                                </div>
                                {{-- DEC-176: the same permissions arranged by the menu (any depth); drives the module grid --}}
                                <div class="tab-pane fade" id="tabPermMenu" role="tabpanel">
                                    @include('admin.iam.partials.permission-menu-grid', ['tree' => $permissionTree])
                                </div>
                                {{-- DEC-174: live menu copy; an unticked designation permission becomes a user denial, as in the tree --}}
                                <div class="tab-pane fade" id="tabMenu" role="tabpanel">
                                    @include('admin.iam.partials.menu-tree')
                                </div>
                            </div>
                            <div id="permissionOverrideInputs"></div>
                        </div>

                        {{-- DEC-071: what the saved scopes resolve to — a parent covers its children unless a child is assigned --}}
                        @isset($effectiveScope)
                            <hr class="my-4">
                            <details class="mb-2">
                                <summary class="fw-semibold">Effective data access (saved scopes)</summary>
                                <div class="mt-2">@include('admin.org.user._effective_access', ['scope' => $effectiveScope])</div>
                            </details>
                        @endisset

                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a href="{{ backpack_url('org/user') }}" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<script src="{{ asset('js/xl-permission-tree.js') }}?v={{ @filemtime(public_path('js/xl-permission-tree.js')) }}"></script>
<script src="{{ asset('js/xl-menu-tree.js') }}?v={{ @filemtime(public_path('js/xl-menu-tree.js')) }}"></script>
<script src="{{ asset('js/xl-permission-menu.js') }}?v={{ @filemtime(public_path('js/xl-permission-menu.js')) }}"></script>
<script src="{{ asset('js/xl-user-org.js') }}?v={{ @filemtime(public_path('js/xl-user-org.js')) }}"></script>
<script>
// BUG-236: the multi-selects are Select2 widgets (xl-ui.js), which announce changes through jQuery only — native
// listeners never hear them. Listen through jQuery when it is there (it also catches native events), and redraw a
// widget after its options are rebuilt.
function onChange(el, fn) { if (window.jQuery) { window.jQuery(el).on('change', fn); } else { el.addEventListener('change', fn); } }
function redraw(select) { if (window.jQuery && window.jQuery(select).data('select2')) { window.jQuery(select).trigger('change.select2'); } }

const BRANCHES = @json($branches);
const LOCATIONS = @json($locations);
const DEPARTMENTS = @json($departments);
const DIVISIONS = @json($divisions);
const SEGMENTS = @json($segments);
const SUB_SEGMENTS = @json($subSegments);
const ROLE_PERMISSIONS = @json($rolePermissions);
const TYPE_ROLES = @json($typeRoles);   // DEC-119: non-employee user type → its automatic role name
const CURRENT_ADDONS = @json($currentAddonScopes);
const CURRENT_OVERRIDES = @json($currentOverrides);

const userTypeSelect = document.getElementById('user_type_code');
const orgCard = document.getElementById('orgCard');
const vehicleCard = document.getElementById('vehicleCard');
const permissionCard = document.getElementById('permissionCard');
const nonEmployeeRoleRow = document.getElementById('nonEmployeeRoleRow');

function isEmployeeType() {
    const opt = userTypeSelect.options[userTypeSelect.selectedIndex];
    return opt && opt.value.toUpperCase() === 'EMP';
}

function toggleCards() {
    const emp = isEmployeeType();
    orgCard.classList.toggle('hidden-card', !emp);
    vehicleCard.classList.toggle('hidden-card', !emp);
    permissionCard.classList.toggle('hidden-card', !userTypeSelect.value);
    nonEmployeeRoleRow.classList.toggle('hidden-card', emp || !userTypeSelect.value);
    document.getElementById('employeeRow').classList.toggle('hidden-card', !emp);
    document.getElementById('typeRoleName').textContent = TYPE_ROLES[userTypeSelect.value.toUpperCase()] || 'none';

    ['designation_code', 'primary_branch_code', 'primary_loc_code', 'primary_dept_code', 'primary_div_code', 'vertical_codes[]'].forEach(name => {
        const el = document.querySelector(`[name="${name}"]`);
        if (el) emp ? el.setAttribute('required', 'required') : el.removeAttribute('required');
    });
}
onChange(userTypeSelect, toggleCards);

// ---- Org / vehicle cascades: one shared script for create and edit (DEC-119) ----
XL.userOrg.init({ locations: LOCATIONS, divisions: DIVISIONS, subSegments: SUB_SEGMENTS });

// ---- Permission tree ----
const tree = RbacTree.init(document.getElementById('rbacTree'), { mode: 'override' });

function currentRolePermissions() {
    const code = isEmployeeType() ? document.getElementById('designation_code').value : userTypeSelect.value.toUpperCase();
    const designation = document.getElementById('designation_code');
    document.getElementById('permRoleName').textContent = isEmployeeType()
        ? (designation.value ? designation.options[designation.selectedIndex].text : '— pick a designation —')
        : (TYPE_ROLES[code] || 'none');
    return ROLE_PERMISSIONS[code] || [];
}

function updateTotalBadge() {
    const total = document.querySelectorAll('.rbac-check-perm').length;
    const checked = tree.getCheckedCodes().length;
    document.getElementById('totalCountBadge').textContent = `${checked} / ${total} permissions`;
}

function refreshPermissionTree(keepOverrides) {
    if (keepOverrides) {
        tree.applyOverride(currentRolePermissions(), CURRENT_OVERRIDES.added, CURRENT_OVERRIDES.removed);
    } else {
        tree.applyOverride(currentRolePermissions(), [], []);
    }
    updateTotalBadge();
}

onChange(document.getElementById('designation_code'), () => refreshPermissionTree(false));
document.getElementById('resetPermsBtn').addEventListener('click', () => refreshPermissionTree(false));
tree.onChange = updateTotalBadge;
MenuTree.init(document.getElementById('menuTree'), tree);   // DEC-174: the menu copy follows the tree
PermMenu.init(document.getElementById('permMenu'), tree);   // DEC-176: permissions by menu

// ---- Org-change detection (drives the reason / effective-date block): every org and vehicle field, add-ons included ----
const ORG_SNAPSHOT = XL.userOrg.snapshot();
// saved values the rules no longer allow (legacy data, BUG-218): listed, and they count as a change (a reason is needed)
const DROPPED = XL.userOrg.dropped();
if (DROPPED.length) {
    const box = document.getElementById('orgDroppedNotice');
    const esc = (t) => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    box.querySelector('ul').innerHTML = DROPPED.map(d => `<li><strong>${esc(d.field)}:</strong> ${d.values.map(esc).join(', ')}</li>`).join('');
    box.classList.remove('d-none');
}
function checkOrgChanged() {
    const changed = DROPPED.length > 0 || XL.userOrg.snapshot() !== ORG_SNAPSHOT;
    document.getElementById('orgChangeBlock').style.display = changed ? 'block' : 'none';
}
document.querySelectorAll('#orgCard select, #vehicleCard select').forEach(el => onChange(el, checkOrgChanged));

// ---- Initial state ----
toggleCards();
refreshPermissionTree(true);
checkOrgChanged();

// ---- Submit: capture override diff as real array[] inputs ----
document.getElementById('userForm').addEventListener('submit', function () {
    const container = document.getElementById('permissionOverrideInputs');
    container.innerHTML = '';
    if (permissionCard.classList.contains('hidden-card')) return;

    const diff = tree.getOverrideDiff();
    diff.added.forEach(code => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'added_permissions[]';
        input.value = code;
        container.appendChild(input);
    });
    diff.removed.forEach(code => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'removed_permissions[]';
        input.value = code;
        container.appendChild(input);
    });
});
</script>
@endpush
