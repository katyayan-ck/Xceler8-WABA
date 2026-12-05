@extends(backpack_view('blank'))

@section('title', $title)

{{--
    Enquiry Filter (DEC-123 / DEC-124, owner 09-10): the lite edition's one enquiry list.
      1. Saved filters — full width, a radio list in a 6-column grid; choosing one applies it. sls.wcmp.mg saves /
         updates / deletes; everyone else only applies.
      2. Filter selection — full width, Select2 multi-selects + one flatpickr date range in a 6-column grid. Filters
         cascade (each offers only the values still possible under the others, with their counts), a filter with no
         values is disabled, and the count of eligible enquiries sits in the card header. Every change updates the
         count, the choices and the list at once (POST facets, then the grid).
      3. Enquiry list — a plain paginated AG Grid listing (server pages of 25 / 50 / 100); no actions, no export (owner 10-10).
    The WhatsApp campaign module reads a saved filter's audience through EnquiryAudienceService::forSaved().
--}}
@section('content')
@php
    $count = $facets['count'];
    $choices = $facets['options'];
@endphp
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="Sales · Enquiries" />

    {{-- 1. Saved filters --}}
    <div class="card mb-3" id="enqSavedCard">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0">Saved filters</h3>
            @can('waba.wcam.mg')
                {{-- DEC-291 (MOM 1): a saved filter is a WhatsApp campaign audience; the campaign form opens with it chosen --}}
                <a href="#" class="btn btn-sm btn-outline-success disabled" id="enqFilterCampaign" aria-disabled="true"
                   data-xl-tip="Pick a saved filter, then start a WhatsApp campaign with its enquiries"><i class="la la-whatsapp" aria-hidden="true"></i><span>Send WhatsApp</span></a>
            @endcan
            @if ($canManage)
                <div class="ms-auto d-flex flex-wrap gap-2 align-items-center">
                    <label class="visually-hidden" for="enqFilterName">Filter name</label>
                    <input type="text" class="form-control form-control-sm xl-toolbar-search" id="enqFilterName" maxlength="100" placeholder="Name this filter">
                    <button type="button" class="btn btn-sm btn-primary" id="enqFilterSave"><i class="la la-save me-1" aria-hidden="true"></i> Save as new</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="enqFilterUpdate" disabled><i class="la la-pen me-1" aria-hidden="true"></i> Update selected</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="enqFilterDelete" disabled><i class="la la-trash-alt me-1" aria-hidden="true"></i> Delete selected</button>
                </div>
            @endif
        </div>
        <div class="card-body">
            <div class="row g-2" id="enqSavedList" role="radiogroup" aria-label="Saved filters"></div>
        </div>
    </div>

    {{-- 2. Filter selection --}}
    <form class="card mb-3" id="enqFilterForm" onsubmit="return false">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0">Filters</h3>
            <span class="badge bg-primary text-white fs-4 ms-2" id="enqCount" aria-live="polite">{{ number_format($count) }}</span>
            <span class="text-body-secondary small">eligible enquiries</span>
            <span class="spinner-border spinner-border-sm text-primary d-none" id="enqBusy" role="status" aria-label="Updating"></span>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="enqFilterReset"><i class="la la-undo me-1" aria-hidden="true"></i> Reset</button>
        </div>
        <div class="card-body">
            <div class="row g-3">
                @foreach ($definitions as $key => $def)
                    <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                        @if ($def['kind'] === 'list')
                            @php $list = $choices[$key] ?? []; @endphp
                            <label class="form-label" for="f_{{ $key }}">{{ $def['label'] }}</label>
                            <x-ui.select :name="'filters['.$key.'][]'" :id="'f_'.$key" multiple placeholder="All"
                                :options="collect($list)->mapWithKeys(fn ($o) => [$o['value'] => $o['label'].' ('.number_format($o['count']).')'])->all()"
                                :disabled="$list === []" data-filter-key="{{ $key }}" />
                        @else
                            <label class="form-label" for="f_{{ $key }}">{{ $def['label'] }}</label>
                            <x-ui.date :name="'filters['.$key.']'" :id="'f_'.$key" range placeholder="From – to" data-filter-key="{{ $key }}" />
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </form>

    {{-- 3. Enquiry list --}}
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0">Enquiries</h3>
            <span class="badge bg-secondary-lt" id="enqListCount">{{ number_format($count) }}</span>
        </div>
        <div class="card-body p-0 xl-grid-host">
            <div id="enqFilterGrid" class="ag-theme-quartz xl-grid xl-grid-page"></div>
        </div>
    </div>
</div>
@endsection

@push('after_scripts')
<x-ui.ag-grid-script />
<script>
(function () {
    const urls = {
        data: @json(route('sales.enquiry-filter.data')),
        facets: @json(route('sales.enquiry-filter.facets')),
        store: @json(route('sales.enquiry-filter.store')),
        one: @json(url(config('backpack.base.route_prefix').'/sales/enquiry-filter')),
    };
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const canManage = @json($canManage);
    let saved = @json($saved);
    let selectedSaved = null;     // the saved filter whose radio is on
    let current = {};             // the filters the count / list show
    let applying = false;         // true while the form is filled from a saved filter (no per-field refresh)
    let seq = 0;                  // only the latest facets answer is applied

    const form = document.getElementById('enqFilterForm');
    const $ = window.jQuery;
    const fmt = (n) => Number(n || 0).toLocaleString('en-IN');

    function send(url, body, method) {
        return fetch(url, { method: method || 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: body ? JSON.stringify(body) : undefined })
            .then((r) => r.json().then((json) => ({ ok: r.ok, json })));
    }

    /* the form's values as the filters object the service expects */
    function readForm() {
        const out = {};
        form.querySelectorAll('select[data-filter-key]').forEach((sel) => {
            const values = Array.from(sel.selectedOptions).map((o) => o.value).filter(Boolean);
            if (values.length) out[sel.dataset.filterKey] = values;
        });
        const range = form.querySelector('input[data-filter-key="enquiry_date"]');
        const fp = range && range._flatpickr;
        if (fp && fp.selectedDates.length) {
            const iso = fp.selectedDates.map((d) => fp.formatDate(d, 'Y-m-d'));
            out.enquiry_date = { from: iso[0], to: iso[1] || iso[0] };
        }
        return out;
    }

    /* fill the form from a filters object (a saved filter, or {} to reset) */
    function writeForm(filters) {
        applying = true;
        form.querySelectorAll('select[data-filter-key]').forEach((sel) => {
            const wanted = (filters[sel.dataset.filterKey] || []).map(String);
            wanted.forEach((v) => {   // a saved value may not be offered right now: keep it selectable
                if (!Array.from(sel.options).some((o) => o.value === v)) sel.add(new Option(v + ' (0)', v));
            });
            Array.from(sel.options).forEach((o) => { o.selected = wanted.includes(o.value); });
            if ($) $(sel).trigger('change.select2');
        });
        const range = form.querySelector('input[data-filter-key="enquiry_date"]');
        const dates = filters.enquiry_date || {};
        if (range && range._flatpickr) {
            range._flatpickr.setDate(dates.from ? [dates.from, dates.to || dates.from] : [], false, 'Y-m-d');
        }
        applying = false;
    }

    /* rebuild each filter's choices from the cascade, keeping what is selected; disable a filter with nothing to offer */
    function applyFacets(facets) {
        document.getElementById('enqCount').textContent = fmt(facets.count);
        document.getElementById('enqListCount').textContent = fmt(facets.count);
        form.querySelectorAll('select[data-filter-key]').forEach((sel) => {
            const chosen = Array.from(sel.selectedOptions).map((o) => o.value);
            const list = facets.options[sel.dataset.filterKey] || [];
            sel.innerHTML = '';
            list.forEach((o) => sel.add(new Option(o.label + ' (' + fmt(o.count) + ')', o.value, false, chosen.includes(o.value))));
            sel.disabled = list.length === 0;
            if ($) $(sel).trigger('change.select2');
        });
    }

    let timer = null;
    function refresh() {
        clearTimeout(timer);
        timer = setTimeout(() => {
            current = readForm();
            const mine = ++seq;
            document.getElementById('enqBusy').classList.remove('d-none');
            send(urls.facets, { filters: current }).then(({ ok, json }) => {
                if (mine !== seq) return;
                document.getElementById('enqBusy').classList.add('d-none');
                if (ok) applyFacets(json);
            });
            grid.purgeInfiniteCache();
        }, 250);
    }

    form.addEventListener('change', (e) => {
        if (applying || !e.target.matches('[data-filter-key]')) return;
        const fp = e.target._flatpickr;
        if (fp && fp.selectedDates.length === 1 && fp.config.mode === 'range') return;   // wait for the second date
        markSaved(null);
        refresh();
    });
    document.getElementById('enqFilterReset').addEventListener('click', () => { markSaved(null); writeForm({}); refresh(); });

    /* ── the grid ─────────────────────────────────────────────────────────────────────────── */
    const columns = [
        ['enquiry_no', 'Enquiry No.'], ['enquiry_date', 'Enquiry Date'], ['customer_name', 'Customer'], ['customer_mobile', 'Mobile'],
        ['customer_email', 'Email'], ['segment', 'Segment'], ['model', 'Model'], ['variant', 'Variant'], ['territory', 'Territory'],
        ['state', 'State'], ['district', 'District'], ['tehsil', 'Tehsil'], ['enquiry_origin', 'Origin'], ['enquiry_type', 'Type'],
        ['enquiry_source', 'Source'], ['enquiry_stage', 'Stage'], ['assigned_fsc', 'Assigned FSC'], ['assigned_cre', 'Assigned CRE'],
        ['assigned_crm', 'Assigned CRM'],
    ].map(([field, headerName]) => ({ field, headerName, sortable: false }));
    const grid = agGrid.createGrid(document.getElementById('enqFilterGrid'), {
        columnDefs: columns,
        rowModelType: 'infinite',
        // owner 10-10: paged list (server pages of the same size)
        pagination: true,
        paginationPageSize: 50,
        paginationPageSizeSelector: [25, 50, 100],
        cacheBlockSize: 50,
        datasource: {
            getRows(params) {
                send(urls.data, { filters: current, offset: params.startRow, limit: params.endRow - params.startRow })
                    .then(({ ok, json }) => ok ? params.successCallback(json.rows, json.total) : params.failCallback())
                    .catch(() => params.failCallback());
            },
        },
    });

    /* ── saved filters: radios in a 6-column grid ─────────────────────────────────────────── */
    function renderSaved() {
        const list = document.getElementById('enqSavedList');
        list.innerHTML = '';
        if (!saved.length) {
            list.innerHTML = '<div class="col-12 text-body-secondary small">No saved filters yet.</div>';
            return;
        }
        saved.forEach((f) => {
            const col = document.createElement('div');
            col.className = 'col-12 col-sm-6 col-md-4 col-lg-2';
            const id = 'savedFilter' + f.id;
            col.innerHTML = '<label class="form-check border rounded px-3 py-2 ps-5 mb-0 h-100" for="' + id + '">'
                + '<input class="form-check-input" type="radio" name="saved_filter" id="' + id + '" value="' + f.id + '">'
                + '<span class="form-check-label d-block fw-medium text-truncate"></span>'
                + '<span class="d-block small text-body-secondary text-truncate"></span></label>';
            col.querySelector('.form-check-label').textContent = f.name;
            col.querySelector('.small').textContent = '#' + f.id + (f.created_by ? ' · ' + f.created_by : '');
            col.querySelector('input').checked = !!selectedSaved && selectedSaved.id === f.id;
            list.append(col);
        });
    }

    function markSaved(f) {
        selectedSaved = f;
        document.querySelectorAll('input[name="saved_filter"]').forEach((r) => { r.checked = !!f && String(f.id) === r.value; });
        const campaign = document.getElementById('enqFilterCampaign');
        if (campaign) {
            campaign.classList.toggle('disabled', !f);
            campaign.setAttribute('aria-disabled', String(!f));
            campaign.href = f ? @json(route('waba.campaigns.create')) + '?filter=' + encodeURIComponent(f.name) : '#';
        }
        if (!canManage) return;
        document.getElementById('enqFilterUpdate').disabled = !f;
        document.getElementById('enqFilterDelete').disabled = !f;
        document.getElementById('enqFilterName').value = f ? f.name : '';
    }

    document.getElementById('enqSavedList').addEventListener('change', (e) => {
        const f = saved.find((s) => String(s.id) === e.target.value);
        if (!f) return;
        writeForm(f.filters);
        markSaved(f);
        refresh();
    });

    function notify(text, ok) {
        if (window.Noty) new Noty({ type: ok ? 'success' : 'error', text }).show();
    }

    function saveTo(url, method) {
        const name = document.getElementById('enqFilterName').value.trim();
        send(url, { name, filters: readForm() }, method).then(({ ok, json }) => {
            notify(json.message, ok);
            if (!ok) return;
            saved = json.saved;
            renderSaved();
            markSaved(saved.find((s) => s.id === json.id) || null);
        });
    }

    if (canManage) {
        document.getElementById('enqFilterSave').addEventListener('click', () => saveTo(urls.store, 'POST'));
        document.getElementById('enqFilterUpdate').addEventListener('click', () => selectedSaved && saveTo(urls.one + '/' + selectedSaved.id, 'PUT'));
        document.getElementById('enqFilterDelete').addEventListener('click', () => {
            if (!selectedSaved || !confirm('Delete the saved filter "' + selectedSaved.name + '"?')) return;
            send(urls.one + '/' + selectedSaved.id, null, 'DELETE').then(({ ok, json }) => {
                notify(json.message, ok);
                if (!ok) return;
                saved = json.saved;
                markSaved(null);
                renderSaved();
            });
        });
    }

    renderSaved();
})();
</script>
@endpush
