@extends(backpack_view('blank'))

@section('title', 'New User')

@push('after_styles')

@endpush

@section('content')
<div class="container-fluid">
    <x-ui.page-header title="New User" pretitle="Organisation · Users" :pretitle-url="route('org.user.index')">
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

                    <form method="POST" action="{{ backpack_url('org/user') }}" id="userForm">
                        @csrf

                        {{-- ═══ 1. PERSON ═══ --}}
                        <h5 class="mb-3">1. Person</h5>
                        <div class="mb-3" id="personResults">
                            <label for="personSearchInput">Search for an existing person <span class="text-danger">*</span></label>
                            <input type="text" id="personSearchInput" class="form-control" placeholder="Search by name, code, or mobile..." autocomplete="off">
                            <div id="personResultsList"></div>
                            <input type="hidden" name="person_code" id="person_code" value="{{ old('person_code') }}">
                        </div>

                        <div id="selectedPersonCard" class="mb-3 p-3 border rounded d-flex align-items-center gap-3">
                            <div class="xl-avatar-56 person-avatar"  id="selectedPersonAvatar"></div>
                            <div>
                                <div class="fw-bold" id="selectedPersonName"></div>
                                <div class="small text-muted" id="selectedPersonMeta"></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="changePersonBtn">Change</button>
                        </div>

                        <hr class="my-4">

                        {{-- ═══ 2. ACCOUNT ═══ --}}
                        <h5 class="mb-3">2. Account</h5>
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label for="user_type_code">User Type <span class="text-danger">*</span></label>
                                <select name="user_type_code" id="user_type_code" class="form-select" required>
                                    <option value="">Select</option>
                                    @foreach ($userTypes as $type)
                                        <option value="{{ $type->code }}" @selected(old('user_type_code') === $type->code)>{{ $type->display_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="f-date_of_joining">Date of Joining</label>
                                <x-ui.date name="date_of_joining" id="f-date_of_joining" :value="old('date_of_joining')" />
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="f-username">Username / Display Name <span class="text-danger">*</span></label>
                                <input id="f-username" type="text" name="username" class="form-control" value="{{ old('username') }}" required>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="f-password">Password <span class="text-danger">*</span></label>
                                <input id="f-password" type="password" name="password" class="form-control" minlength="8" required>
                                <div class="form-text">Minimum 8 characters.</div>
                            </div>
                        </div>

                        {{-- DEC-119: employees get an employee code (required, pre-filled, editable) and an optional Mile ID --}}
                        <div class="row hidden-card" id="employeeRow">
                            <div class="col-md-3 mb-3">
                                <label for="f-emp_code">Employee Code <span class="text-danger">*</span></label>
                                <input id="f-emp_code" type="text" name="emp_code" class="form-control" maxlength="20"
                                       value="{{ old('emp_code', $nextEmployeeCode) }}">
                                <div class="form-text">The next free code is filled in; change it if needed. It cannot be changed later.</div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label for="f-mile_id">Mile ID</label>
                                <input id="f-mile_id" type="text" name="mile_id" class="form-control" maxlength="30" value="{{ old('mile_id') }}">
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
                                    <input type="checkbox" name="is_active" value="1" class="form-check-input" id="is_active" {{ old('is_active', '1') ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                        </div>

                        {{-- ═══ 3. ORG CARD (Employee only) ═══ --}}
                        <div id="orgCard" class="hidden-card">
                            <hr class="my-4">
                            <h5 class="mb-3">3. Organisation</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="designation_code">Designation (Role) <span class="text-danger">*</span></label>
                                    <select name="designation_code" id="designation_code" class="form-select">
                                        <option value="">Select</option>
                                        @foreach ($designations as $d)
                                            <option value="{{ $d->code }}" @selected(old('designation_code') === $d->code)>{{ $d->name }} ({{ $d->rank_label }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="vertical_codes">Verticals <span class="required-mark">*</span></label>
                                    <x-ui.select name="vertical_codes[]" id="vertical_codes" :options="$verticals->pluck('name', 'code')" multiple
                                                 data-initial="{{ json_encode(old('vertical_codes', [])) }}" />
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="reporting_manager_code">Reporting to</label>
                                    <select name="reporting_manager_code" id="reporting_manager_code" class="form-select" data-xl="select2" data-placeholder="Search a user (name or employee code)">
                                        <option value="">— None —</option>
                                        @foreach ($managers as $code => $label)
                                            @continue($code === '')
                                            <option value="{{ $code }}" @selected(old('reporting_manager_code', null) === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_branch_code">Primary Branch <span class="text-danger">*</span></label>
                                    <select name="primary_branch_code" id="primary_branch_code" class="form-select">
                                        <option value="">Select</option>
                                        @foreach ($branches as $b)
                                            <option value="{{ $b->code }}">{{ $b->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_branch_codes">Addon Branches</label>
                                    <x-ui.select name="addon_branch_codes[]" id="addon_branch_codes" :options="$branches->pluck('name', 'code')" multiple />
                                    <div class="form-text">The primary branch is hidden here automatically.</div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_loc_code">Primary Location <span class="text-danger">*</span></label>
                                    <select name="primary_loc_code" id="primary_loc_code" class="form-select" data-initial="{{ old('primary_loc_code') }}">
                                        <option value="">Select a branch first</option>
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_loc_codes">Addon Locations</label>
                                    <x-ui.select name="addon_loc_codes[]" id="addon_loc_codes" multiple data-initial="{{ json_encode(old('addon_loc_codes', [])) }}" />
                                    <div class="form-text">Children of the primary + addon branches.</div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_dept_code">Primary Department <span class="text-danger">*</span></label>
                                    <select name="primary_dept_code" id="primary_dept_code" class="form-select">
                                        <option value="">Select</option>
                                        @foreach ($departments as $dept)
                                            <option value="{{ $dept->code }}">{{ $dept->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_dept_codes">Addon Departments</label>
                                    <x-ui.select name="addon_dept_codes[]" id="addon_dept_codes" :options="$departments->pluck('name', 'code')" multiple />
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_div_code">Primary Division <span class="text-danger">*</span></label>
                                    <select name="primary_div_code" id="primary_div_code" class="form-select" data-initial="{{ old('primary_div_code') }}">
                                        <option value="">Select a department first</option>
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_div_codes">Addon Divisions</label>
                                    <x-ui.select name="addon_div_codes[]" id="addon_div_codes" multiple data-initial="{{ json_encode(old('addon_div_codes', [])) }}" />
                                    <div class="form-text">Children of the primary + addon departments.</div>
                                </div>
                            </div>
                        </div>

                        {{-- ═══ 4. VEHICLE CARD (Employee only) ═══ --}}
                        <div id="vehicleCard" class="hidden-card">
                            <hr class="my-4">
                            <h5 class="mb-3">4. Vehicle Scope</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_segment_code">Primary Segment</label>
                                    <select name="primary_segment_code" id="primary_segment_code" class="form-select">
                                        <option value="">Select</option>
                                        @foreach ($segments as $s)
                                            <option value="{{ $s->code }}">{{ $s->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_segment_codes">Addon Segments</label>
                                    <x-ui.select name="addon_segment_codes[]" id="addon_segment_codes" :options="$segments->pluck('name', 'code')" multiple />
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="primary_sub_segment_code">Primary Sub Segment</label>
                                    <select name="primary_sub_segment_code" id="primary_sub_segment_code" class="form-select" data-initial="{{ old('primary_sub_segment_code') }}">
                                        <option value="">Select a segment first</option>
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="addon_sub_segment_codes">Addon Sub Segments</label>
                                    <x-ui.select name="addon_sub_segment_codes[]" id="addon_sub_segment_codes" multiple data-initial="{{ json_encode(old('addon_sub_segment_codes', [])) }}" />
                                    <div class="form-text">Children of the primary + addon segments.</div>
                                </div>
                            </div>
                        </div>

                        {{-- ═══ 5. PERMISSIONS CARD ═══ --}}
                        <div id="permissionCard" class="hidden-card">
                            <hr class="my-4">
                            <h5 class="mb-3 d-flex justify-content-between align-items-center">
                                <span>5. Permissions</span>
                                <span class="badge text-bg-primary fs-6" id="totalCountBadge">0 / 0 permissions</span>
                            </h5>
                            <div class="mb-2">Designation: <strong id="permRoleName">—</strong></div>
                            <p class="text-muted small">Every permission the selected designation grants is pre-checked. Add or remove
                                individual permissions here to override them for this user only — the designation's own permission set
                                is never changed.</p>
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

                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a href="{{ backpack_url('org/user') }}" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">Create User</button>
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

const SEARCH_URL = @json(backpack_url('org/user/search-persons'));
const BRANCHES = @json($branches);
const LOCATIONS = @json($locations);
const DEPARTMENTS = @json($departments);
const DIVISIONS = @json($divisions);
const SEGMENTS = @json($segments);
const SUB_SEGMENTS = @json($subSegments);
const ROLE_PERMISSIONS = @json($rolePermissions);
const TYPE_ROLES = @json($typeRoles);   // DEC-119: non-employee user type → its automatic role name

// ---- 1. Person typeahead ----
const personInput = document.getElementById('personSearchInput');
const personResultsList = document.getElementById('personResultsList');
let searchTimer = null;

personInput.addEventListener('input', function () {
    clearTimeout(searchTimer);
    const q = this.value.trim();
    if (q.length < 2) { personResultsList.style.display = 'none'; return; }

    searchTimer = setTimeout(() => {
        fetch(SEARCH_URL + '?q=' + encodeURIComponent(q))
            .then(r => r.json())
            .then(persons => {
                personResultsList.innerHTML = '';
                if (!persons.length) {
                    personResultsList.innerHTML = '<div class="p-2 text-muted small">No matching persons found.</div>';
                } else {
                    persons.forEach(p => {
                        const row = document.createElement('div');
                        row.className = 'person-result';
                        row.innerHTML = `
                            <div class="person-avatar">${p.photo ? `<img src="${p.photo}" alt="">` : (p.display_name || '?').substring(0,2).toUpperCase()}</div>
                            <div>
                                <div class="fw-bold">${p.display_name}</div>
                                <div class="small text-muted">${p.person_code} ${p.mobile ? '· ' + p.mobile : ''} ${p.email ? '· ' + p.email : ''}</div>
                            </div>`;
                        row.addEventListener('click', () => selectPerson(p));
                        personResultsList.appendChild(row);
                    });
                }
                personResultsList.style.display = 'block';
            });
    }, 300);
});

function selectPerson(p) {
    document.getElementById('person_code').value = p.person_code;
    document.getElementById('selectedPersonAvatar').innerHTML = p.photo ? `<img src="${p.photo}" alt="">` : (p.display_name || '?').substring(0,2).toUpperCase();
    document.getElementById('selectedPersonName').textContent = p.display_name;
    document.getElementById('selectedPersonMeta').textContent = [p.person_code, p.mobile, p.email].filter(Boolean).join(' · ');
    document.getElementById('selectedPersonCard').style.display = 'flex';
    document.getElementById('personResults').style.display = 'none';
    personResultsList.style.display = 'none';
}

document.getElementById('changePersonBtn').addEventListener('click', () => {
    document.getElementById('person_code').value = '';
    document.getElementById('selectedPersonCard').style.display = 'none';
    document.getElementById('personResults').style.display = 'block';
    personInput.value = '';
    personInput.focus();
});

document.addEventListener('click', (e) => {
    if (!e.target.closest('#personResults')) personResultsList.style.display = 'none';
});

// ---- 2. User type toggles Org/Vehicle/Permission cards ----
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

    ['emp_code', 'designation_code', 'primary_branch_code', 'primary_loc_code', 'primary_dept_code', 'primary_div_code', 'vertical_codes[]'].forEach(name => {
        const el = document.querySelector(`[name="${name}"]`);
        if (el) emp ? el.setAttribute('required', 'required') : el.removeAttribute('required');
    });

    refreshPermissionTree();
}
onChange(userTypeSelect, toggleCards);
// toggleCards();

// ---- 3. Org / vehicle cascades: one shared script for create and edit (DEC-119) ----
XL.userOrg.init({ locations: LOCATIONS, divisions: DIVISIONS, subSegments: SUB_SEGMENTS });

// ---- 5. Permission tree ----
const tree = RbacTree.init(
    document.getElementById('rbacTree'),
    { mode: 'override' }
);

function currentRoleCode() {
    return isEmployeeType() ? document.getElementById('designation_code').value : userTypeSelect.value.toUpperCase();
}

function currentRolePermissions() {
    const code = currentRoleCode();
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

function refreshPermissionTree() {
    tree.applyOverride(currentRolePermissions(), [], []);
    updateTotalBadge();
}

onChange(document.getElementById('designation_code'), refreshPermissionTree);
document.getElementById('resetPermsBtn').addEventListener('click', refreshPermissionTree);
tree.onChange = updateTotalBadge;
MenuTree.init(document.getElementById('menuTree'), tree);   // DEC-174: the menu copy follows the tree
PermMenu.init(document.getElementById('permMenu'), tree);   // DEC-176: permissions by menu

// ---- Submit: capture override diff as real array[] inputs (not a JSON string — Laravel needs name[] repeats) ----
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
toggleCards();
</script>
@endpush
