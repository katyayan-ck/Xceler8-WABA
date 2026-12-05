@extends(backpack_view('blank'))

@section('title', $title ?? 'Designation Form')

@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="isset($designation) ? 'Edit Designation Information' : 'Add New Designation'" pretitle="Organisation · Designations" :pretitle-url="route('org.designation.index')" />
    <div class="row">
        <div class="col-12">
            
            {{-- MAIN FORM CARD --}}
            <div class="card">
                <div class="card-header"><h3 class="card-title">Details</h3></div>
                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors->all() as $error): ?>
                                    <li>{{ $error }}</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    @endif

                    <form method="POST" id="designationForm" action="{{ isset($designation) ? backpack_url('org/designation/' . $designation->id) : backpack_url('org/designation') }}" enctype="multipart/form-data">
                        <div id="createPermissionInputs"></div>   {{-- DEC-174: on create the ticked permissions are posted with the form --}}
                        @csrf
                        @if(isset($designation))
                            @method('PUT')
                        @endif

                        <div class="row">
                            {{-- CODE --}}
                            <div class="col-md-3 mb-3">
                                <label for="desg-code">
                                    Designation Code
                                    @if(!isset($designation)) <span class="text-danger">*</span> @endif
                                </label>
                                
                                @if(isset($designation))
                                    <!-- Visually disabled field for the user -->
                                    <input type="text" id="desg-code" class="form-control" value="{{ $designation->code }}" readonly disabled>
                                    <!-- Hidden field to safely pass validation -->
                                    <input type="hidden" name="code" value="{{ $designation->code }}">
                                    <div class="form-text">Code cannot be changed after creation.</div>
                                @else
                                    <input type="text" id="desg-code" name="code" class="form-control text-uppercase" value="{{ old('code') }}" maxlength="10" minlength="3" required>
                                    <div id="codeError" class="text-danger mt-1"></div>
                                @endif
                            </div>

                            {{-- NAME --}}
                            <div class="col-md-3 mb-3">
                                <label for="name">Designation Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $designation->name ?? '') }}" required>
                            </div>

                            {{-- RANK --}}
                            <div class="col-md-3 mb-3">
                                <label for="f-rank">Rank</label>
                                <select id="f-rank" name="rank" class="form-control form-select">
                                    <option value="">Select Rank</option>
                                    <option value="1" {{ old('rank', $designation->rank ?? '') == 1 ? 'selected' : '' }}>A</option>
                                    <option value="2" {{ old('rank', $designation->rank ?? '') == 2 ? 'selected' : '' }}>B</option>
                                    <option value="3" {{ old('rank', $designation->rank ?? '') == 3 ? 'selected' : '' }}>C</option>
                                    <option value="4" {{ old('rank', $designation->rank ?? '') == 4 ? 'selected' : '' }}>D</option>
                                    <option value="5" {{ old('rank', $designation->rank ?? '') == 5 ? 'selected' : '' }}>E</option>
                                </select>
                            </div>

                            {{-- REPORTS TO --}}
                            <div class="col-md-3 mb-3">
                                <label for="f-parent_desig_code">Reports To</label>
                                <select id="f-parent_desig_code" name="parent_desig_code" class="form-control form-select">
                                    <option value="">-- Select Designation --</option>
                                    <?php 
                                        $filteredDesignations = isset($designation) 
                                            ? $designations->where('id', '!=', $designation->id) 
                                            : $designations;
                                        foreach($filteredDesignations as $desig): 
                                    ?>
                                        <option value="{{ $desig->code }}" data-rank="{{ $desig->rank }}" {{ old('parent_desig_code', $designation->parent_desig_code ?? '') == $desig->code ? 'selected' : '' }}>
                                            {{ $desig->name }} ({{ $desig->code }}) — Rank {{ $desig->rank_label }}
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Must be same or higher rank (A is highest, E is lowest).</div>
                            </div>

                            {{-- TOP MGMT --}}
                            <div class="col-md-2 mb-3">
                                <label class="form-label" for="desg-is_top_mgmt">Is Top Management?</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_top_mgmt" value="0">
                                    <input type="checkbox" id="desg-is_top_mgmt" name="is_top_mgmt" value="1" class="form-check-input" 
                                        {{ old('is_top_mgmt', $designation->is_top_mgmt ?? false) ? 'checked' : '' }}>
                                </div>
                            </div>

                            {{-- ACTIVE --}}
                            <div class="col-md-1 mb-3">
                                <label class="form-label" for="desg-is_active">Is Active?</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" id="desg-is_active" name="is_active" value="1" class="form-check-input" 
                                        {{ old('is_active', $designation->is_active ?? true) ? 'checked' : '' }}>
                                </div>
                            </div>

                            {{-- DESCRIPTION --}}
                            <div class="col-md-6 mb-3">
                                <label for="f-description">Description</label>
                                <textarea id="f-description" name="description" class="form-control" rows="4">{{ old('description', $designation->description ?? '') }}</textarea>
                            </div>
                        </div>

                        @include('admin.org.partials.media-fields', ['imageCollection' => 'designation_image', 'model' => $designation ?? null])

                        <div class="mt-4">
                            <button type="submit" class="btn btn-success btn-lg px-5">
                                <i class="la la-save"></i> 
                                {{ isset($designation) ? 'Update Designation' : 'Create Designation' }}
                            </button>
                            <a href="{{ backpack_url('org/designation') }}" class="btn btn-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>

            {{-- PERMISSIONS + MENU CARD (DEC-174: on create too, for users who may also edit designations) --}}
            @if(isset($permissionTree))
                <div class="card mt-4">
                    <div class="card-header text-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <h2 class="mb-0">Permissions{{ isset($designation) ? ' — '.$designation->name : '' }}</h2>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge text-bg-primary fs-6" id="totalCountBadge">0 / 0 permissions</span>
                            @isset($designation)
                                <button type="button" class="btn btn-success btn-sm" id="savePermissionsBtn">
                                    <i class="la la-save"></i> Save permissions
                                </button>
                            @else
                                <span class="text-body-secondary small">Saved with the designation</span>
                            @endisset
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <button type="button" class="btn btn-outline-success btn-sm" id="checkAllBtn">Select all</button>
                            <button type="button" class="btn btn-outline-danger btn-sm" id="uncheckAllBtn">Clear all</button>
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
                            <div class="tab-pane fade" id="tabMenu" role="tabpanel">
                                @include('admin.iam.partials.menu-tree')
                            </div>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>
@endsection

@push('after_scripts')
@basset('https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js')

<script>
    document.getElementById('name')?.focus();

    $('input[name="code"]').on('input', function () {
        this.value = this.value
            .replace(/[^A-Za-z0-9]/g, '')
            .toUpperCase()
            .slice(0, 10);

        let code = this.value.trim();
        let error = $('#codeError');

        if (code.length > 0 && code.length < 3) {
            error.text('Designation Code must be at least 3 characters.');
        } else {
            error.text('');
        }
    });

    $('form').on('submit', function (e) {
        let codeInput = $('input[name="code"]');
        
        if (codeInput.length > 0 && !codeInput.prop('disabled')) {
            const code = codeInput.val().trim();

            if (code.length < 3) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Validation Error',
                    text: 'Designation Code must be at least 3 characters.'
                });
                return false;
            }
        }
    });
</script>

@if(isset($permissionTree))
<script src="{{ asset('js/xl-permission-tree.js') }}?v={{ @filemtime(public_path('js/xl-permission-tree.js')) }}"></script>
<script src="{{ asset('js/xl-menu-tree.js') }}?v={{ @filemtime(public_path('js/xl-menu-tree.js')) }}"></script>
<script src="{{ asset('js/xl-permission-menu.js') }}?v={{ @filemtime(public_path('js/xl-permission-menu.js')) }}"></script>
<script>
    // ---- Permission tree (Module -> Process -> Permission) ----
    const tree = RbacTree.init(document.getElementById('rbacTree'), { mode: 'role' });
    const ASSIGNED_PERMISSIONS = @json($assignedPermissions ?? []);

    function updateTotalBadge() {
        const total = document.querySelectorAll('.rbac-check-perm').length;
        const checked = tree.getCheckedCodes().length;
        document.getElementById('totalCountBadge').textContent = `${checked} / ${total} permissions`;
    }

    tree.onChange = updateTotalBadge;
    tree.applyPermissionSet(ASSIGNED_PERMISSIONS);
    updateTotalBadge();

    document.getElementById('checkAllBtn').addEventListener('click', () => {
        const allCodes = Array.from(document.querySelectorAll('.rbac-check-perm')).map(cb => cb.dataset.code);
        tree.applyPermissionSet(allCodes);
        updateTotalBadge();
    });
    document.getElementById('uncheckAllBtn').addEventListener('click', () => {
        tree.applyPermissionSet([]);
        updateTotalBadge();
    });

    // DEC-174: the live menu copy follows the tree (and drives it)
    MenuTree.init(document.getElementById('menuTree'), tree);
    PermMenu.init(document.getElementById('permMenu'), tree);   // DEC-176: permissions by menu

    // create: the ticked permissions go with the form
    document.getElementById('designationForm').addEventListener('submit', function () {
        const box = document.getElementById('createPermissionInputs');
        box.innerHTML = '';
        if (document.getElementById('savePermissionsBtn')) return;
        tree.getCheckedCodes().forEach(code => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'permissions[]';
            input.value = code;
            box.appendChild(input);
        });
    });

    document.getElementById('savePermissionsBtn')?.addEventListener('click', function () {
        const btn = this;
        const payload = { permissions: tree.getCheckedCodes() };

        btn.disabled = true;
        fetch(@json(isset($designation) ? route('org.designation.permissions', $designation->id) : ''), {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': @json(csrf_token()),
                'Accept': 'application/json',
            },
            body: JSON.stringify(payload),
        })
        .then(res => res.json().then(data => ({ ok: res.ok, data })))
        .then(({ ok, data }) => {
            if (!ok) throw new Error(data.message || 'Failed to save permissions.');
            Swal.fire({ icon: 'success', title: 'Saved', text: data.message, timer: 1800, showConfirmButton: false });
        })
        .catch(err => Swal.fire({ icon: 'error', title: 'Error', text: err.message }))
        .finally(() => { btn.disabled = false; });
    });
</script>
@endif
@endpush