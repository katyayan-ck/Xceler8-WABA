@extends(backpack_view('blank'))

@section('title', $title)

{{--
    WABA → Templates: create / edit a template (draft or rejected). Header (none / text / image / video / document),
    body with {{1}}, {{2}} … variables and an example for each, footer, up to 3 buttons; live WhatsApp preview.
    "Save draft" keeps it here; "Save & submit" sends it to Meta for approval.
--}}
@section('content')
@php
    $editing = $template->exists;
    $buttons = old('buttons', $template->buttons ?? []);
    $examples = old('body_examples', $template->body_examples ?? []);
@endphp
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="WhatsApp · Templates" :pretitle-url="route('waba.templates.index')">
        <a href="{{ $editing ? route('waba.templates.show', $template->code) : route('waba.templates.index') }}" class="btn btn-sm btn-outline-secondary"><i class="la la-arrow-left me-1"></i>Back</a>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')
    @if ($template->status === 'REJECTED')
        <div class="alert alert-warning">Meta rejected this template{{ $template->rejection_reason ? ': '.$template->rejection_reason : '' }}. Fix it and submit again.</div>
    @endif

    <form method="POST" action="{{ $editing ? route('waba.templates.update', $template->code) : route('waba.templates.store') }}" enctype="multipart/form-data" id="wabaTplForm">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row row-cards">
            <div class="col-lg-7">
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Template</h3></div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label required" for="xl-account_code">WABA account</label>
                                <x-ui.select name="account_code" :options="$accounts" :selected="$template->account_code ?? array_key_first($accounts)" required />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="name">Name</label>
                                <input type="text" class="form-control waba-mono @error('name') is-invalid @enderror" id="name" name="name" maxlength="512" required
                                       value="{{ old('name', $template->name) }}" placeholder="diwali_offer_2026" pattern="[a-z0-9_]+" @readonly($template->meta_template_id)>
                                <small class="form-hint">Lower case, digits and _ only.@if ($template->meta_template_id) Fixed once sent to Meta.@endif</small>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="xl-language">Language</label>
                                <x-ui.select name="language" :options="$languages" :selected="$template->language" required />
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="xl-category">Category</label>
                                <x-ui.select name="category" :options="['MARKETING' => 'Marketing', 'UTILITY' => 'Utility', 'AUTHENTICATION' => 'Authentication']" :selected="$template->category" required />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Header <span class="text-body-secondary small fw-normal">optional</span></h3></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <x-ui.select name="header_type" id="wabaHeaderType" :options="['NONE' => 'None', 'TEXT' => 'Text', 'IMAGE' => 'Image', 'VIDEO' => 'Video', 'DOCUMENT' => 'Document (PDF)']" :selected="$template->header_type" />
                        </div>
                        <div data-waba-header="TEXT" class="row g-3">
                            <div class="col-md-7">
                                <label class="form-label" for="header_text">Header text</label>
                                <input type="text" class="form-control @error('header_text') is-invalid @enderror" id="header_text" name="header_text" maxlength="60"
                                       value="{{ old('header_text', $template->header_text) }}" placeholder="Festive offer for @{{1}}">
                                <small class="form-hint">Up to 60 characters; at most one variable <code>@{{1}}</code>.</small>
                                @error('header_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="header_example">Example for @{{1}}</label>
                                <input type="text" class="form-control @error('header_example') is-invalid @enderror" id="header_example" name="header_example" maxlength="255"
                                       value="{{ old('header_example', $template->header_example) }}" placeholder="Amit">
                                @error('header_example')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div data-waba-header="MEDIA">
                            <label class="form-label">Sample file</label>
                            <x-ui.upload name="header_media" accept=".jpg,.jpeg,.png,.mp4,.pdf" :max-kb="16384" />
                            <small class="form-hint">
                                Meta reviews the template with this sample; each campaign sends its own file. Needs <code>WABA_APP_ID</code> (Meta App ID) in <code>.env</code>.
                                @if ($mediaUrl) Current: <a href="{{ $mediaUrl }}" target="_blank" rel="noopener">{{ basename((string) $template->header_media_path) }}</a>@endif
                            </small>
                            @error('header_media')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Body</h3></div>
                    <div class="card-body">
                        <textarea class="form-control @error('body_text') is-invalid @enderror" id="body_text" name="body_text" rows="6" maxlength="1024" required
                                  placeholder="Hi @{{1}}, this Diwali get @{{2}} on the @{{3}}. Visit our showroom today!">{{ old('body_text', $template->body_text) }}</textarea>
                        <div class="d-flex justify-content-between">
                            <small class="form-hint">Variables <code>@{{1}}</code>, <code>@{{2}}</code> … in order. Formatting: *bold*, _italic_, ~strike~.</small>
                            <small class="form-hint"><span id="wabaBodyCount">0</span>/1024</small>
                        </div>
                        @error('body_text')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="wabaAddVar"><i class="la la-plus me-1"></i>Add variable</button>
                        </div>
                        <div id="wabaExamples" class="row g-2 mt-2"></div>
                        @error('body_examples')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Footer &amp; buttons <span class="text-body-secondary small fw-normal">optional</span></h3></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="footer_text">Footer</label>
                            <input type="text" class="form-control" id="footer_text" name="footer_text" maxlength="60"
                                   value="{{ old('footer_text', $template->footer_text) }}" placeholder="Reply STOP to unsubscribe">
                        </div>
                        @for ($i = 0; $i < 3; $i++)
                            @php $b = $buttons[$i] ?? []; @endphp
                            <div class="row g-2 mb-2 align-items-start" data-waba-button>
                                <div class="col-md-3">
                                    <x-ui.select :name="'buttons['.$i.'][type]'" :options="['QUICK_REPLY' => 'Quick reply', 'URL' => 'Visit website', 'PHONE_NUMBER' => 'Call phone']" :selected="$b['type'] ?? null" placeholder="Button {{ $i + 1 }}: none" data-waba-btype />
                                </div>
                                <div class="col-md-4">
                                    <input type="text" class="form-control @error('buttons.'.$i.'.text') is-invalid @enderror" name="buttons[{{ $i }}][text]" maxlength="25" placeholder="Button text" value="{{ $b['text'] ?? '' }}" data-waba-btext>
                                </div>
                                <div class="col-md-5">
                                    <input type="url" class="form-control @error('buttons.'.$i.'.url') is-invalid @enderror" name="buttons[{{ $i }}][url]" placeholder="https://…" value="{{ $b['url'] ?? '' }}" data-waba-burl>
                                    <input type="text" class="form-control @error('buttons.'.$i.'.phone_number') is-invalid @enderror" name="buttons[{{ $i }}][phone_number]" placeholder="+919876543210" value="{{ $b['phone_number'] ?? '' }}" data-waba-bphone>
                                </div>
                            </div>
                        @endfor
                        <small class="form-hint">Marketing templates usually add a "Stop promotions" quick reply so customers can opt out.</small>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card position-sticky waba-sticky">
                    <div class="card-header"><h3 class="card-title"><i class="la la-whatsapp me-1"></i>Preview</h3></div>
                    <div class="card-body">
                        <div class="waba-phone">
                            <div class="waba-bubble">
                                <div class="waba-bubble-media d-none" id="wabaPvMedia"><i class="la la-image"></i></div>
                                <div class="waba-bubble-header d-none" id="wabaPvHeader"></div>
                                <div class="waba-bubble-body" id="wabaPvBody"></div>
                                <div class="waba-bubble-footer d-none" id="wabaPvFooter"></div>
                            </div>
                            <div class="waba-bubble-buttons" id="wabaPvButtons"></div>
                        </div>
                        <small class="form-hint mt-2 d-block">Variables show their example values.</small>
                    </div>
                    <div class="card-footer d-flex justify-content-end gap-2">
                        <button type="submit" name="action" value="draft" class="btn btn-outline-primary"><i class="la la-save me-1"></i>Save draft</button>
                        <button type="submit" name="action" value="submit" class="btn btn-primary"><i class="la la-paper-plane me-1"></i>Save &amp; submit to Meta</button>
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
    const form = document.getElementById('wabaTplForm');
    const $ = (sel) => form.querySelector(sel);
    const body = $('#body_text');
    const headerType = document.getElementById('wabaHeaderType');
    const examplesBox = document.getElementById('wabaExamples');
    const initialExamples = @json(array_values((array) $examples));
    const OPEN = '{' + '{', CLOSE = '}' + '}';
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const vars = (text) => [...new Set([...String(text).matchAll(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g)].map((m) => m[1]))];
    const fmt = (s) => esc(s).replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>').replace(/_([^_\n]+)_/g, '<em>$1</em>').replace(/~([^~\n]+)~/g, '<s>$1</s>');

    function syncExamples() {
        const names = vars(body.value);
        const current = [...examplesBox.querySelectorAll('input')].map((i) => i.value);
        const values = current.length ? current : initialExamples;
        examplesBox.innerHTML = names.map((n, i) =>
            `<div class="col-md-6"><div class="input-group input-group-sm"><span class="input-group-text">Example ${OPEN}${esc(n)}${CLOSE}</span>`
            + `<input type="text" class="form-control" name="body_examples[]" maxlength="255" required value="${esc(values[i] || '')}"></div></div>`).join('');
        examplesBox.querySelectorAll('input').forEach((i) => i.addEventListener('input', preview));
    }

    function headerMode() {
        const t = headerType.value || 'NONE';
        form.querySelector('[data-waba-header="TEXT"]').classList.toggle('d-none', t !== 'TEXT');
        form.querySelector('[data-waba-header="MEDIA"]').classList.toggle('d-none', !['IMAGE', 'VIDEO', 'DOCUMENT'].includes(t));
        preview();
    }

    function buttonMode() {
        form.querySelectorAll('[data-waba-button]').forEach((row) => {
            const t = row.querySelector('[data-waba-btype]').value;
            row.querySelector('[data-waba-burl]').classList.toggle('d-none', t !== 'URL');
            row.querySelector('[data-waba-bphone]').classList.toggle('d-none', t !== 'PHONE_NUMBER');
        });
        preview();
    }

    function preview() {
        const examples = [...examplesBox.querySelectorAll('input')].map((i) => i.value);
        let text = fmt(body.value || 'Your message…');
        vars(body.value).forEach((n, i) => {
            text = text.split(new RegExp('\\{\\{\\s*' + n + '\\s*\\}\\}', 'g')).join(`<span class="waba-var">${esc(examples[i] || OPEN + n + CLOSE)}</span>`);
        });
        document.getElementById('wabaPvBody').innerHTML = text;
        document.getElementById('wabaBodyCount').textContent = body.value.length;

        const t = headerType.value || 'NONE';
        const h = document.getElementById('wabaPvHeader');
        const headerText = $('#header_text').value.replace(/\{\{\s*1\s*\}\}/, $('#header_example').value || OPEN + '1' + CLOSE);
        h.textContent = headerText;
        h.classList.toggle('d-none', t !== 'TEXT' || !headerText);
        const m = document.getElementById('wabaPvMedia');
        m.classList.toggle('d-none', !['IMAGE', 'VIDEO', 'DOCUMENT'].includes(t));
        m.innerHTML = `<i class="la ${t === 'VIDEO' ? 'la-video' : t === 'DOCUMENT' ? 'la-file-pdf' : 'la-image'}"></i>`;

        const f = document.getElementById('wabaPvFooter');
        f.textContent = $('#footer_text').value;
        f.classList.toggle('d-none', !$('#footer_text').value);

        document.getElementById('wabaPvButtons').innerHTML = [...form.querySelectorAll('[data-waba-button]')].map((row) => {
            const type = row.querySelector('[data-waba-btype]').value;
            const label = row.querySelector('[data-waba-btext]').value;
            if (!type || !label) return '';
            const icon = type === 'URL' ? 'la-external-link-alt' : type === 'PHONE_NUMBER' ? 'la-phone' : 'la-reply';
            return `<span><i class="la ${icon} me-1"></i>${esc(label)}</span>`;
        }).join('');
    }

    document.getElementById('wabaAddVar').addEventListener('click', () => {
        const next = vars(body.value).filter((v) => /^\d+$/.test(v)).length + 1;
        const pos = body.selectionStart ?? body.value.length;
        body.value = body.value.slice(0, pos) + OPEN + next + CLOSE + body.value.slice(pos);
        body.focus();
        syncExamples();
        preview();
    });
    body.addEventListener('input', () => { syncExamples(); preview(); });
    ['#header_text', '#header_example', '#footer_text'].forEach((s) => $(s).addEventListener('input', preview));
    form.querySelectorAll('[data-waba-btext]').forEach((i) => i.addEventListener('input', preview));
    // Select2 announces changes through jQuery only
    const onSelect = (el, fn) => { el.addEventListener('change', fn); if (window.jQuery) window.jQuery(el).on('change', fn); };
    onSelect(headerType, headerMode);
    form.querySelectorAll('[data-waba-btype]').forEach((s) => onSelect(s, buttonMode));

    syncExamples();
    headerMode();
    buttonMode();
})();
</script>
@endpush
