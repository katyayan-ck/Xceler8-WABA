{{-- Utilities → Synonyms (DEC-212): alternate spellings resolved before every master look-up (FRS 04). Open with
     utl.settings.vw; the form and the remove buttons need utl.settings.mg. --}}
@extends(backpack_view('blank'))

@section('content')
<x-ui.page-header :title="$title" pretitle="Utilities" />

@if ($canManage)
<div class="card mb-3" id="synonymCard">
    <div class="card-header"><h3 class="card-title mb-0">Add or change synonyms</h3></div>
    <div class="card-body">
        <p class="text-body-secondary small mb-3">
            Every typed, imported or API value of these types is turned into its <strong>canonical value</strong> before it is
            matched to a master code — e.g. Branch <code>BKN</code> for "BIKANER, BEEKANER". <strong>Add</strong> keeps the value's other
            synonyms (a synonym already under another value moves here); <strong>Replace</strong> removes the value's current synonyms first.
            Changes apply at once to imports, forms, the API and the pricing engine.
        </p>
        <form method="POST" action="{{ route('utils.synonyms.save') }}" class="row g-3">
            @csrf
            <div class="col-12 col-md-3">
                <label for="synType" class="form-label">Type</label>
                <x-ui.select name="entity_type" id="synType" :options="array_combine($types, $types)" :selected="[old('entity_type')]" required placeholder="Pick a type" />
                @error('entity_type')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-3">
                <label for="synCanonical" class="form-label">Canonical value (the master's code / name)</label>
                <input type="text" id="synCanonical" name="canonical" class="form-control" maxlength="191" required value="{{ old('canonical') }}" list="synCanonicals" autocomplete="off">
                <datalist id="synCanonicals"></datalist>
                @error('canonical')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-4">
                <label for="synList" class="form-label">Synonyms (comma-separated)</label>
                <input type="text" id="synList" name="synonyms" class="form-control" maxlength="2000" required value="{{ old('synonyms') }}" placeholder="BIKANER, BEEKANER">
                @error('synonyms')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-2">
                <span class="form-label d-block">Action</span>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="action" id="synAdd" value="ADD" @checked(old('action', 'ADD') === 'ADD')>
                    <label class="form-check-label" for="synAdd">Add</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="action" id="synReplace" value="REPLACE" @checked(old('action') === 'REPLACE')>
                    <label class="form-check-label" for="synReplace">Replace</label>
                </div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary"><i class="la la-save me-1" aria-hidden="true"></i>Save</button>
            </div>
        </form>
    </div>
</div>
@endif

<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <label for="synFilter" class="visually-hidden">Filter synonyms</label>
            <input type="search" id="synFilter" class="form-control form-control-sm xl-toolbar-search" placeholder="Filter: type, value or synonym" autocomplete="off">
            <label for="synTypeFilter" class="visually-hidden">Type</label>
            <select id="synTypeFilter" class="form-select form-select-sm w-auto" data-xl="off">
                <option value="">All types</option>
                @foreach ($types as $type)<option value="{{ strtolower($type) }}">{{ $type }}</option>@endforeach
            </select>
            <span class="badge text-bg-primary" id="synCount">{{ $rows->count() }} synonyms</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0" data-xl="off">
                <thead>
                    <tr>
                        <th scope="col">Type</th>
                        <th scope="col">Canonical value</th>
                        <th scope="col">Synonym</th>
                        <th scope="col">Changed</th>
                        @if ($canManage)<th scope="col"><span class="visually-hidden">Actions</span></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="xl-syn-row" data-type="{{ strtolower($row->entity_type) }}"
                            data-search="{{ strtolower($row->entity_type.' '.$row->canonical.' '.$row->synonym) }}"
                            data-entity="{{ $row->entity_type }}" data-canonical="{{ $row->canonical }}">
                            <td class="small">{{ $row->entity_type }}</td>
                            <td class="font-monospace small">{{ $row->canonical }}</td>
                            <td class="small">{{ $row->synonym }}</td>
                            <td class="small text-body-secondary">@sitedate($row->updated_at)</td>
                            @if ($canManage)
                                <td>
                                    <div class="xl-row-actions">
                                        <x-ui.row-action action="edit" type="button" class="js-syn-edit" tip="Add synonyms to this value" />
                                        <form method="POST" action="{{ route('utils.synonyms.remove') }}" class="d-inline js-syn-remove">
                                            @csrf
                                            <input type="hidden" name="entity_type" value="{{ $row->entity_type }}">
                                            <input type="hidden" name="synonym" value="{{ $row->synonym }}">
                                            <x-ui.row-action action="delete" type="submit" tip="Remove this synonym" />
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-body-secondary small">No synonyms yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<script>
(function () {
    const canonicals = @json($canonicals);
    const rows = Array.from(document.querySelectorAll('.xl-syn-row'));
    const filter = document.getElementById('synFilter');
    const typeFilter = document.getElementById('synTypeFilter');
    const count = document.getElementById('synCount');
    function apply() {
        const q = filter.value.trim().toLowerCase();
        const t = typeFilter.value;
        let shown = 0;
        rows.forEach((row) => {
            const hit = (q === '' || row.dataset.search.includes(q)) && (t === '' || row.dataset.type === t);
            row.classList.toggle('d-none', !hit);
            shown += hit ? 1 : 0;
        });
        count.textContent = shown + ' synonyms';
    }
    filter.addEventListener('input', apply);
    filter.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    typeFilter.addEventListener('change', apply);

    const type = document.getElementById('synType');
    const list = document.getElementById('synCanonicals');
    function fillCanonicals() {
        if (!type || !list) return;
        list.innerHTML = '';
        (canonicals[type.value] || []).forEach((v) => { const o = document.createElement('option'); o.value = v; list.appendChild(o); });
    }
    if (type) { type.addEventListener('change', fillCanonicals); fillCanonicals(); }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.js-syn-edit');
        if (!btn || !type) return;
        const row = btn.closest('.xl-syn-row');
        type.value = row.dataset.entity;
        if (window.jQuery && window.jQuery(type).data('select2')) { window.jQuery(type).trigger('change.select2'); }
        fillCanonicals();
        document.getElementById('synCanonical').value = row.dataset.canonical;
        document.getElementById('synList').focus();
        document.getElementById('synonymCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    document.querySelectorAll('.js-syn-remove').forEach((form) => form.addEventListener('submit', (e) => {
        if (!window.confirm('Remove the synonym "' + form.querySelector('[name=synonym]').value + '"?')) { e.preventDefault(); }
    }));
})();
</script>
@endpush
