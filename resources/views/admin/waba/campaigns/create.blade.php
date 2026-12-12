@extends(backpack_view('blank'))

@section('title', $title)

{{--
    WABA → Campaigns → New: name, WABA account, an APPROVED template of it, and the contacts — an Excel / CSV upload, a
    list pasted from Excel (number first; a header row names the columns used as template variables) or a saved filter of
    Sales → Enquiry Filter. "Preview contacts" shows the count, invalid numbers, duplicates and opt-outs before anything is
    saved. Creates a DRAFT; the campaign page then maps the variables, sends a test and launches.
--}}
@section('content')
@php
    $source = old('contact_source', $presetFilter !== '' && $filters !== null ? 'ENQUIRY' : 'EXCEL');
    $preTemplate = (string) old('template_code', request('template'));
    $preAccount = (string) old('account_code', (collect($templates)->firstWhere('code', $preTemplate) ?? [])['account'] ?? array_key_first($accounts));
@endphp
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="WhatsApp · Campaigns" :pretitle-url="route('waba.campaigns.index')">
        <a href="{{ route('waba.campaigns.index') }}" class="btn btn-sm btn-outline-secondary"><i class="la la-arrow-left me-1"></i>Back</a>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    @if ($accounts === [])
        <div class="alert alert-warning">No active WABA account. <a href="{{ route('waba.accounts.create') }}">Add one in the WhatsApp Accounts</a> first.</div>
    @elseif ($templates === [])
        <div class="alert alert-warning">No APPROVED template yet. <a href="{{ route('waba.templates.create') }}">Create a template</a> and wait for WhatsApp's approval, or <strong>Sync from WhatsApp</strong> on the Templates page.</div>
    @endif

    <form method="POST" action="{{ route('waba.campaigns.store') }}" enctype="multipart/form-data" id="wabaCmpForm">
        @csrf
        <input type="hidden" name="contact_source" id="wabaSource" value="{{ $source }}">
        <div class="row row-cards">
            <div class="col-lg-7">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">1. Campaign</h3></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label required" for="name">Campaign name</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" maxlength="150" required
                                   value="{{ old('name') }}" placeholder="e.g. Diwali offer">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        {{-- DEC-368: what the campaign is for (WhatsApp meeting 05-12) --}}
                        <div class="mb-3">
                            <label class="form-label required" for="wabaPurpose">Purpose</label>
                            <x-ui.select name="purpose_code" id="wabaPurpose" :options="$purposes" :selected="old('purpose_code')" placeholder="Pick the purpose" required />
                            @error('purpose_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label required" for="wabaAccount">WABA account</label>
                                <x-ui.select name="account_code" id="wabaAccount" :options="$accounts" :selected="$preAccount" required />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="wabaTemplate">Template (approved)</label>
                                <select name="template_code" id="wabaTemplate" class="form-select @error('template_code') is-invalid @enderror" data-xl="select2" data-placeholder="Pick a template" required></select>
                                @error('template_code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">2. Contacts</h3>
                        <div class="card-actions">
                            <a href="{{ route('waba.campaigns.sample') }}" class="btn btn-sm btn-ghost-secondary"><i class="la la-download me-1"></i>Sample file</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <ul class="nav nav-tabs mb-3" role="tablist">
                            <li class="nav-item"><a href="#" class="nav-link {{ $source === 'EXCEL' ? 'active' : '' }}" data-waba-source="EXCEL"><i class="la la-file-excel me-1"></i>Upload Excel / CSV</a></li>
                            <li class="nav-item"><a href="#" class="nav-link {{ $source === 'PASTE' ? 'active' : '' }}" data-waba-source="PASTE"><i class="la la-paste me-1"></i>Copy &amp; paste</a></li>
                            @if ($filters !== null)
                                <li class="nav-item"><a href="#" class="nav-link {{ $source === 'ENQUIRY' ? 'active' : '' }}" data-waba-source="ENQUIRY"><i class="la la-filter me-1"></i>From Enquiry Filter</a></li>
                            @endif
                        </ul>
                        <div data-waba-pane="EXCEL" class="{{ $source === 'EXCEL' ? '' : 'd-none' }}">
                            <x-ui.upload name="contacts_file" accept=".xlsx,.xls,.csv" :max-kb="$maxKb" />
                            @error('contacts_file')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        </div>
                        <div data-waba-pane="PASTE" class="{{ $source === 'PASTE' ? '' : 'd-none' }}">
                            <textarea class="form-control waba-paste @error('contacts_text') is-invalid @enderror" name="contacts_text" id="contacts_text" rows="10"
                                      placeholder="Phone&#9;Name&#9;Model&#10;9876543210&#9;Amit Jain&#9;Thar Roxx&#10;919812345678&#9;Neha Sharma&#9;XUV 3XO">{{ old('contacts_text') }}</textarea>
                            <div class="d-flex justify-content-between">
                                <small class="form-hint">Copy cells from Excel and paste, or type one contact per line: <code>number, name, value…</code></small>
                                <small class="form-hint"><span id="wabaPasteCount">0</span> line(s)</small>
                            </div>
                            @error('contacts_text')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        @if ($filters !== null)
                            <div data-waba-pane="ENQUIRY" class="{{ $source === 'ENQUIRY' ? '' : 'd-none' }}">
                                @if ($filters === [])
                                    <div class="alert alert-info mb-0">No saved filter yet. Build one on <a href="{{ route('sales.enquiry-filter.index') }}">Sales → Enquiry Filter</a> and save it by name.</div>
                                @else
                                    <label class="form-label" for="xl-enquiry_filter_name">Saved enquiry filter</label>
                                    <x-ui.select name="enquiry_filter_name" :options="$filters" :selected="old('enquiry_filter_name', $presetFilter)" placeholder="Pick a saved filter" />
                                    <small class="form-hint">Every enquiry the filter matches, newest first; one contact per mobile. Name, Segment, Model, Variant, District, Tehsil and Stage become columns for the variables, and each contact keeps its enquiry.</small>
                                @endif
                                @error('enquiry_filter_name')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            </div>
                        @endif
                        @error('contacts')<div class="alert alert-danger mt-2 mb-0">{{ $message }}</div>@enderror
                        <div class="mt-3">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="wabaPreviewBtn"><i class="la la-search me-1"></i>Preview contacts</button>
                            <div class="mt-2 d-none" id="wabaPreview"></div>
                        </div>
                        <div class="small text-body-secondary mt-3">
                            <i class="la la-info-circle me-1"></i>
                            The phone column is found by its heading (Phone, Mobile, Number, WhatsApp …), otherwise the first column. A 10-digit number gets
                            +{{ config('waba.default_country_code') }}. Other columns (Name, Model, Offer …) can fill the template variables. Duplicates and invalid numbers are left out.
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card position-sticky waba-sticky">
                    <div class="card-header"><h3 class="card-title"><i class="la la-whatsapp me-1"></i>Template</h3></div>
                    <div class="card-body">
                        <div class="waba-phone">
                            <div class="waba-bubble"><div class="waba-bubble-body" id="wabaTplBody">Pick a template.</div></div>
                        </div>
                        <div class="small mt-2" id="wabaTplVars"></div>
                    </div>
                    <div class="card-footer text-end">
                        <button type="submit" class="btn btn-primary" @disabled($templates === [])><i class="la la-arrow-right me-1"></i>Create &amp; continue</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@include('admin.waba._partials.styles')

@push('after_scripts')
<script>
(function () {
    const templates = @json($templates);
    const preTemplate = @json($preTemplate);
    const account = document.getElementById('wabaAccount');
    const select = document.getElementById('wabaTemplate');
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const onChange = (el, fn) => { el.addEventListener('change', fn); if (window.jQuery) window.jQuery(el).on('change', fn); };

    function fillTemplates() {
        const list = templates.filter((t) => String(t.account) === String(account.value));
        const keep = select.value || preTemplate;
        select.innerHTML = '<option value=""></option>' + list.map((t) =>
            `<option value="${t.code}" ${String(t.code) === String(keep) ? 'selected' : ''}>${esc(t.name)} · ${esc(t.language)} · ${esc(t.category.toLowerCase())}</option>`).join('');
        if (window.jQuery) window.jQuery(select).trigger('change.select2');
        showTemplate();
    }

    function showTemplate() {
        const t = templates.find((x) => String(x.code) === String(select.value));
        const body = document.getElementById('wabaTplBody');
        const vars = document.getElementById('wabaTplVars');
        if (!t) { body.textContent = 'Pick a template.'; vars.innerHTML = ''; return; }
        body.innerHTML = esc(t.body).replace(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g, '<span class="waba-var">$&</span>');
        const header = t.header_type !== 'NONE' ? `<div class="mb-1"><span class="badge bg-secondary-lt">${esc(t.header_type.toLowerCase())} header</span></div>` : '';
        vars.innerHTML = header + (t.variables.length
            ? '<span class="text-body-secondary">Variables to fill from your columns:</span> ' + t.variables.map((v) => `<span class="badge bg-primary-lt">${esc(v)}</span>`).join(' ')
            : '<span class="text-body-secondary">No variables: every contact gets the same text.</span>');
    }

    document.querySelectorAll('[data-waba-source]').forEach((tab) => tab.addEventListener('click', (e) => {
        e.preventDefault();
        const src = tab.dataset.wabaSource;
        document.getElementById('wabaSource').value = src;
        document.querySelectorAll('[data-waba-source]').forEach((t) => t.classList.toggle('active', t === tab));
        document.querySelectorAll('[data-waba-pane]').forEach((p) => p.classList.toggle('d-none', p.dataset.wabaPane !== src));
    }));
    const paste = document.getElementById('contacts_text');
    const countLines = () => { document.getElementById('wabaPasteCount').textContent = paste.value.split(/\r?\n/).filter((l) => l.trim()).length; };
    paste.addEventListener('input', countLines);

    // preview: what the contacts give, nothing saved
    const previewBox = document.getElementById('wabaPreview');
    document.getElementById('wabaPreviewBtn').addEventListener('click', (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        previewBox.classList.remove('d-none');
        previewBox.innerHTML = '<span class="text-body-secondary small">Reading the contacts…</span>';
        fetch(@json(route('waba.campaigns.preview')), { method: 'POST', body: new FormData(document.getElementById('wabaCmpForm')), headers: { 'Accept': 'application/json' } })
            .then(async (r) => ({ ok: r.ok, json: await r.json().catch(() => ({})) }))
            .then(({ ok, json }) => {
                if (!ok) {
                    previewBox.innerHTML = '<div class="alert alert-danger py-2 mb-0">' + esc(Object.values(json.errors || {}).flat().join(' ') || json.message || 'Could not read the contacts.') + '</div>';
                    return;
                }
                const samples = (json.invalid_samples || []).map((r) => `row ${r.line} "${esc(r.value)}" (${esc(r.reason)})`).join(', ');
                previewBox.innerHTML = '<div class="alert alert-info py-2 mb-0 small">'
                    + `<strong>${json.recipients.toLocaleString()}</strong> contact(s) will be added · ${json.invalid} invalid · ${json.duplicates} duplicate · ${json.opted_out} opted out (skipped when sending)`
                    + (samples ? `<div class="mt-1">Invalid: ${samples}</div>` : '')
                    + `<div class="mt-1">Template variables: ${json.variables.length ? json.variables.map(esc).join(', ') : 'none'}${json.columns.length ? ' · columns: ' + json.columns.map(esc).join(', ') : ''}</div>`
                    + '</div>';
            })
            .catch(() => { previewBox.innerHTML = '<div class="alert alert-danger py-2 mb-0">Could not read the contacts.</div>'; })
            .finally(() => { btn.disabled = false; });
    });

    onChange(account, fillTemplates);
    onChange(select, showTemplate);
    fillTemplates();
    countLines();
})();
</script>
@endpush
