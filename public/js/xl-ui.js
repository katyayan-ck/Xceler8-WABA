/*!
 * Xceler8 UI layer (DEC-066, the project UI rules) — loaded on every admin page.
 *
 * Progressive enhancement, so every screen follows the UI standards without per-view code:
 *  - dates:   <input type="date|datetime-local"> and [data-xl-date] → flatpickr showing the SITE format
 *             ([data-xl-date="range"] → one range picker, value "Y-m-d to Y-m-d")
 *             (meta xl-date-format), while the submitted value stays ISO (Y-m-d / Y-m-d H:i).
 *  - selects: <select multiple> and [data-xl="select2"] → Select2 (searchable, clearable, chips).
 *  - uploads: <input type="file"> → drop-zone with previews, remove-before-upload, type/size checks
 *             from Settings, and (with data-xl-upload-url) AJAX upload with per-file progress + errors.
 *  - tables:  bare <table class="table"> gets a .table-responsive wrapper (phones scroll, page doesn't).
 *  - cards:   .card with a .card-header inside a <form> → collapsible, draggable (order remembered per screen) with a
 *             required filled / total badge (to-do U1).
 *  - images:  <img> without a loading attribute → loading="lazy" decoding="async" (to-do U4). * Opt out per element or container with data-xl="off". Everything is idempotent; content added later
 * (AJAX, modals) is enhanced by a MutationObserver.
 *
 * Helpers for page scripts: XL.formatDate(value, withTime), XL.enhance(root).
 */
(function () {
    'use strict';

    const meta = (name, fallback) => document.querySelector(`meta[name="${name}"]`)?.content || fallback;
    const XL = (window.XL = window.XL || {});
    XL.dateFormat = meta('xl-date-format', 'd-M-Y');
    XL.dateTimeFormat = meta('xl-datetime-format', XL.dateFormat + ' H:i');
    XL.uploadMaxKb = parseInt(meta('xl-upload-max-kb', '10240'), 10) || 10240;
    XL.uploadTypes = meta('xl-upload-types', '').split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);

    // ── Date formatting (PHP tokens, same as the server) ─────────────────────────────────────────
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    const pad = (n) => String(n).padStart(2, '0');

    /** Parse ISO-ish strings as LOCAL time (new Date('2026-09-28') would be UTC midnight). */
    XL.parseDate = function (value) {
        if (value instanceof Date) return isNaN(value) ? null : value;
        if (value === null || value === undefined || value === '') return null;
        const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
        if (m) return new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0));
        const d = new Date(value);
        return isNaN(d) ? null : d;
    };

    XL.formatDate = function (value, withTime, fallback) {
        const d = XL.parseDate(value);
        if (!d) return fallback !== undefined ? fallback : value || '';
        const h = d.getHours();
        const tokens = {
            d: pad(d.getDate()), j: d.getDate(), D: DAYS[d.getDay()].slice(0, 3), l: DAYS[d.getDay()],
            m: pad(d.getMonth() + 1), n: d.getMonth() + 1, M: MONTHS[d.getMonth()].slice(0, 3), F: MONTHS[d.getMonth()],
            Y: d.getFullYear(), y: String(d.getFullYear()).slice(2), H: pad(h), G: h, h: pad(h % 12 || 12), g: h % 12 || 12,
            i: pad(d.getMinutes()), s: pad(d.getSeconds()), A: h < 12 ? 'AM' : 'PM', a: h < 12 ? 'am' : 'pm',
        };
        return (withTime ? XL.dateTimeFormat : XL.dateFormat).replace(/\\?([a-zA-Z])/g, (all, t) => (all[0] === '\\' ? t : tokens[t] !== undefined ? tokens[t] : t));
    };

    const isOff = (el) => el.dataset.xl === 'off' || !!el.closest('[data-xl="off"]');
    const inGrid = (el) => !!el.closest('.ag-root-wrapper, .ag-theme-quartz, .ag-theme-alpine, .ag-theme-balham');

    // ── Dates ───────────────────────────────────────────────────────────────────────────────────
    // DEC-301 (owner 21-11: times in AM / PM): the site time format (`display.time_format`, PHP tokens) for flatpickr —
    // PHP h (01-12) = flatpickr G, g (1-12) = h, A / a (AM / PM) = K; the other date tokens are the same in both.
    const SITE_TIME = (XL.dateTimeFormat.slice(XL.dateFormat.length).trim()) || 'H:i';
    const TWELVE_HOUR = /[hgAa]/.test(SITE_TIME.replace(/\\./g, ''));
    // every flatpickr a page builds itself (enquiry, booking, receipts …) gets the same 12-hour / 24-hour clock
    if (window.flatpickr && typeof window.flatpickr.setDefaults === 'function') {
        window.flatpickr.setDefaults({ time_24hr: !TWELVE_HOUR });
    }
    function flatpickrFormat(php) {
        const map = { h: 'G', g: 'h', A: 'K', a: 'K' };
        return php.replace(/\\?[a-zA-Z]/g, (t) => (t.length === 2 ? t : (map[t] || t)));
    }

    function enhanceDates(root) {
        if (!window.flatpickr) return;
        root.querySelectorAll('input[type="date"], input[type="datetime-local"], input[data-xl-date]').forEach((el) => {
            if (el._flatpickr || isOff(el) || inGrid(el)) return;
            const native = el.getAttribute('type');
            const clock = el.dataset.xlDate === 'time';   // <x-ui.date clock>: time of day only, value "H:i" (DEC-298)
            const time = clock || native === 'datetime-local' || el.dataset.xlDate === 'datetime';
            const range = el.dataset.xlDate === 'range';   // <x-ui.date range>: one input, value "Y-m-d to Y-m-d" (DEC-123)
            const valueFormat = clock ? 'H:i' : (time ? (native === 'datetime-local' ? 'Y-m-d\\TH:i' : 'Y-m-d H:i') : 'Y-m-d');
            el.setAttribute('type', 'text');
            el.setAttribute('autocomplete', 'off');
            window.flatpickr(el, {
                allowInput: true,
                altInput: true,
                altFormat: flatpickrFormat(clock ? SITE_TIME : (time ? XL.dateTimeFormat : XL.dateFormat)),
                altInputClass: el.className + ' xl-date',
                dateFormat: valueFormat,
                enableTime: time,
                noCalendar: clock,
                mode: range ? 'range' : 'single',
                locale: range ? { rangeSeparator: ' to ' } : undefined,
                time_24hr: !TWELVE_HOUR,
                minDate: el.getAttribute('min') || el.dataset.min || null,
                maxDate: el.getAttribute('max') || el.dataset.max || null,
                disableMobile: true, // native mobile pickers ignore the site format
                onReady: (d, s, fp) => {
                    fp.altInput.placeholder = el.getAttribute('placeholder') || (clock ? (TWELVE_HOUR ? '02:30 PM' : '14:30') : range ? XL.formatDate(new Date(2026, 8, 1)) + ' to ' + XL.formatDate(new Date(2026, 8, 28))
                        : (time ? XL.formatDate(new Date(2026, 8, 28, 14, 30), true) : XL.formatDate(new Date(2026, 8, 28))));
                    fp.altInput.required = el.required;
                    fp.altInput.disabled = el.disabled;
                    fp.altInput.readOnly = el.readOnly;
                    if (el.id) {
                        document.querySelectorAll(`label[for="${CSS.escape(el.id)}"]`).forEach((label) => {
                            fp.altInput.id = el.id + '_display';
                            label.setAttribute('for', fp.altInput.id);
                        });
                    }
                },
            });
        });
    }

    // ── Select all / Clear all under every multi-select (DEC-119, owner 07-10) ──────────────────────
    // Acts on the options the list offers right now (a cascade may have narrowed them) and fires a real `change`, so
    // dependent pickers react. Not for AJAX-sourced lists ("all" is unknown) or with data-xl-bulk="off".
    function addBulkLinks(el) {
        if (!el.multiple || el.dataset.xlSource || el.dataset.xlBulk === 'off' || el.dataset.xlBulkDone) return;
        el.dataset.xlBulkDone = '1';
        const $ = window.jQuery;
        const bar = document.createElement('div');
        bar.className = 'xl-select-bulk';
        bar.innerHTML = '<button type="button" class="btn btn-link btn-sm p-0" data-xl-bulk-all>Select all</button>'
            + '<span class="text-body-secondary" aria-hidden="true">·</span>'
            + '<button type="button" class="btn btn-link btn-sm p-0" data-xl-bulk-none>Clear</button>';
        const container = el.nextElementSibling && el.nextElementSibling.classList.contains('select2') ? el.nextElementSibling : el;
        container.insertAdjacentElement('afterend', bar);
        const apply = (selectAll) => {
            Array.from(el.options).forEach((o) => { if (o.value && !o.disabled) o.selected = selectAll; });
            $(el).trigger('change');
        };
        bar.querySelector('[data-xl-bulk-all]').addEventListener('click', () => apply(true));
        bar.querySelector('[data-xl-bulk-none]').addEventListener('click', () => apply(false));
    }

    // ── Select2 ─────────────────────────────────────────────────────────────────────────────────
    function enhanceSelects(root) {
        const $ = window.jQuery;
        if (!$ || !$.fn || !$.fn.select2) return;
        root.querySelectorAll('select[multiple], select[data-xl="select2"]').forEach((el) => {
            if (isOff(el) || inGrid(el) || el.classList.contains('select2-hidden-accessible')) return;
            // a select the page hides on purpose (driven by its own custom UI) must stay hidden (DEC-068)
            if (el.hidden || el.style.display === 'none') return;
            const modal = el.closest('.modal');
            const options = {
                width: '100%',
                placeholder: el.dataset.placeholder || el.getAttribute('placeholder') || (el.multiple ? 'Select one or more…' : 'Select…'),
                allowClear: !el.required,
                closeOnSelect: !el.multiple,
                dropdownParent: modal ? $(modal) : $(document.body),
                dropdownCssClass: 'xl-select2-dropdown',
                selectionCssClass: 'xl-select2-selection' + (el.classList.contains('form-select-sm') ? ' xl-select2-sm' : ''),
            };
            if (el.dataset.xlSource) {
                options.ajax = { url: el.dataset.xlSource, dataType: 'json', delay: 250, data: (p) => ({ q: p.term, page: p.page || 1 }) };
                options.minimumInputLength = 1;
            }
            $(el).select2(options);
            bridgeChange(el);
            addBulkLinks(el);
        });
    }

    /**
     * Select2 announces a change with jQuery's `.trigger('change')` only, which native `addEventListener('change')`
     * listeners never hear (BUG-236 — every browser). jQuery's trigger calls a native `elem.change()` method when one
     * exists, with its own handlers switched off for that call; so giving the select one that dispatches a native
     * `change` event reaches native listeners without firing jQuery handlers twice. Namespaced triggers such as
     * Select2's internal `change.select2` redraw do not reach the `.xlBridge` marker, so they never dispatch (no loops).
     */
    function bridgeChange(el) {
        const $ = window.jQuery;
        if (!$ || el.__xlBridge) return;
        el.__xlBridge = true;
        let plain = false;
        $(el).on('change.xlBridge', () => { plain = true; });
        el.change = function () {
            if (!plain) return;
            plain = false;
            this.dispatchEvent(new Event('change', { bubbles: true }));
        };
    }

    // ── Drop-zone uploads ───────────────────────────────────────────────────────────────────────
    const human = (bytes) => (bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB');
    const extOf = (name) => (name.includes('.') ? name.split('.').pop().toLowerCase() : '');
    const ICONS = { pdf: 'la-file-pdf', doc: 'la-file-word', docx: 'la-file-word', xls: 'la-file-excel', xlsx: 'la-file-excel', csv: 'la-file-csv', mp3: 'la-file-audio', wav: 'la-file-audio', mp4: 'la-file-video', zip: 'la-file-archive', json: 'la-file-code' };
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    function acceptRules(input) {
        const accept = (input.getAttribute('accept') || '').split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);
        return accept.length ? accept : XL.uploadTypes.map((t) => '.' + t.replace(/^\./, ''));
    }

    function check(file, input) {
        const maxKb = parseInt(input.dataset.maxKb || XL.uploadMaxKb, 10);
        if (file.size > maxKb * 1024) return `larger than ${human(maxKb * 1024)}`;
        const rules = acceptRules(input);
        if (!rules.length) return null;
        const ext = '.' + extOf(file.name);
        const type = (file.type || '').toLowerCase();
        const ok = rules.some((r) => (r.startsWith('.') ? r === ext : r.endsWith('/*') ? type.startsWith(r.slice(0, -1)) : r === type));
        return ok ? null : 'this file type is not allowed';
    }

    function buildDropzone(input) {
        input.dataset.xlDone = '1';
        const multiple = input.multiple;
        const ajaxUrl = input.dataset.xlUploadUrl || '';
        const zone = document.createElement('div');
        zone.className = 'xl-dropzone';
        const rules = acceptRules(input);
        const hint = [rules.length ? rules.map((r) => r.replace(/^\./, '')).join(', ') : null, 'max ' + human(parseInt(input.dataset.maxKb || XL.uploadMaxKb, 10) * 1024)].filter(Boolean).join(' · ');
        zone.innerHTML =
            `<div class="xl-dropzone-target" tabindex="0" role="button" aria-label="${multiple ? 'Choose files' : 'Choose a file'}">
                <span class="xl-dropzone-icon"><i class="la la-cloud-upload-alt"></i></span>
                <span class="xl-dropzone-text">${input.closest('[data-xl-upload-compact]')
                    ? '<strong>Drop</strong> or <span class="xl-link">browse</span>'   /* DEC-301: import rows — the short label */
                    : `<strong>Drop ${multiple ? 'files' : 'a file'} here</strong> or <span class="xl-link">browse</span>`}</span>
                <span class="xl-dropzone-hint">${esc(hint)}</span>
            </div>
            <ul class="xl-dropzone-list" aria-live="polite"></ul>
            ${ajaxUrl ? '<div class="xl-dropzone-actions"><button type="button" class="btn btn-primary btn-sm xl-dropzone-send" disabled><i class="la la-upload me-1"></i>Upload</button></div>' : ''}`;
        input.parentNode.insertBefore(zone, input);
        zone.appendChild(input);
        input.classList.add('xl-dropzone-input');
        input.tabIndex = -1;

        const target = zone.querySelector('.xl-dropzone-target');
        const list = zone.querySelector('.xl-dropzone-list');
        const send = zone.querySelector('.xl-dropzone-send');
        let store = new DataTransfer();
        let messages = [];

        const sync = () => {
            try { input.files = store.files; } catch (e) { /* very old browsers: keep the native selection */ }
            render();
            input.dispatchEvent(new CustomEvent('xl:files', { bubbles: true, detail: { files: store.files } }));
        };
        const add = (files) => {
            messages = [];
            if (!multiple) store = new DataTransfer();
            Array.from(files).forEach((file, index) => {
                if (!multiple && index > 0) { messages.push(`${file.name}: only one file can be attached here`); return; }
                const problem = check(file, input);
                if (problem) { messages.push(`${file.name}: ${problem}`); return; }
                const duplicate = Array.from(store.files).some((f) => f.name === file.name && f.size === file.size);
                if (!duplicate) store.items.add(file);
            });
            sync();
        };
        const remove = (index) => {
            const next = new DataTransfer();
            Array.from(store.files).forEach((f, i) => { if (i !== index) next.items.add(f); });
            store = next;
            messages = [];
            sync();
        };
        function render() {
            list.innerHTML = '';
            Array.from(store.files).forEach((file, i) => {
                const li = document.createElement('li');
                li.className = 'xl-dropzone-item';
                const isImage = (file.type || '').startsWith('image/');
                const thumb = isImage ? `<img src="${URL.createObjectURL(file)}" alt="">` : `<i class="la ${ICONS[extOf(file.name)] || 'la-file-alt'}"></i>`;
                li.innerHTML = `<span class="xl-dropzone-thumb">${thumb}</span>
                    <span class="xl-dropzone-meta"><span class="xl-dropzone-name" title="${esc(file.name)}">${esc(file.name)}</span><span class="xl-dropzone-size">${human(file.size)}</span>
                    <span class="xl-dropzone-progress" hidden><span></span></span><span class="xl-dropzone-error"></span></span>
                    <button type="button" class="btn btn-icon btn-ghost-danger xl-dropzone-remove" aria-label="Remove ${esc(file.name)}"><i class="la la-times"></i></button>`;
                li.querySelector('.xl-dropzone-remove').addEventListener('click', () => remove(i));
                list.appendChild(li);
            });
            messages.forEach((m) => {
                const li = document.createElement('li');
                li.className = 'xl-dropzone-item is-rejected';
                li.innerHTML = `<i class="la la-exclamation-circle"></i><span>${esc(m)}</span>`;
                list.appendChild(li);
            });
            zone.classList.toggle('has-files', store.files.length > 0);
            if (send) send.disabled = store.files.length === 0;
        }

        target.addEventListener('click', () => input.click());
        target.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
        ['dragenter', 'dragover'].forEach((t) => zone.addEventListener(t, (e) => { e.preventDefault(); zone.classList.add('is-dragover'); }));
        ['dragleave', 'dragend'].forEach((t) => zone.addEventListener(t, (e) => { if (!zone.contains(e.relatedTarget)) zone.classList.remove('is-dragover'); }));
        zone.addEventListener('drop', (e) => { e.preventDefault(); zone.classList.remove('is-dragover'); if (e.dataTransfer?.files?.length) add(e.dataTransfer.files); });
        input.addEventListener('change', () => {
            if (input._xlSyncing) return;
            const picked = Array.from(input.files || []);
            if (multiple) { const keep = store; store = new DataTransfer(); Array.from(keep.files).forEach((f) => store.items.add(f)); }
            add(picked);
        });
        const form = input.form;
        if (form && !ajaxUrl) {
            form.addEventListener('submit', () => { if (store.files.length) zone.classList.add('is-uploading'); });
        }
        if (send) send.addEventListener('click', () => ajaxUpload(zone, input, store, ajaxUrl, list, () => { store = new DataTransfer(); sync(); }));
    }

    /** AJAX mode: one request per file, per-file progress and server errors; fields from data-xl-upload-fields (JSON). */
    function ajaxUpload(zone, input, store, url, list, done) {
        const files = Array.from(store.files);
        const token = meta('csrf-token', '');
        const extra = input.dataset.xlUploadFields ? JSON.parse(input.dataset.xlUploadFields) : {};
        const items = list.querySelectorAll('.xl-dropzone-item:not(.is-rejected)');
        zone.classList.add('is-uploading');
        let failed = 0;
        const one = (file, i) => new Promise((resolve) => {
            const item = items[i];
            const bar = item?.querySelector('.xl-dropzone-progress');
            const error = item?.querySelector('.xl-dropzone-error');
            if (bar) bar.hidden = false;
            const body = new FormData();
            Object.entries(extra).forEach(([k, v]) => body.append(k, v));
            body.append(input.name || 'file', file);
            const xhr = new XMLHttpRequest();
            xhr.open('POST', url);
            xhr.setRequestHeader('X-CSRF-TOKEN', token);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.upload.onprogress = (e) => { if (bar && e.lengthComputable) bar.firstElementChild.style.width = Math.round((e.loaded / e.total) * 100) + '%'; };
            xhr.onload = () => {
                let res = {};
                try { res = JSON.parse(xhr.responseText); } catch (e) { /* not JSON */ }
                const ok = xhr.status < 300 && res.ok !== false;
                if (!ok) {
                    failed++;
                    item?.classList.add('is-failed');
                    if (error) error.textContent = res.message || (res.errors ? Object.values(res.errors).flat().join(' ') : 'Upload failed');
                } else {
                    item?.classList.add('is-done');
                }
                resolve();
            };
            xhr.onerror = () => { failed++; item?.classList.add('is-failed'); if (error) error.textContent = 'Network error'; resolve(); };
            xhr.send(body);
        });
        files.reduce((p, f, i) => p.then(() => one(f, i)), Promise.resolve()).then(() => {
            zone.classList.remove('is-uploading');
            zone.dispatchEvent(new CustomEvent('xl:uploaded', { bubbles: true, detail: { failed, total: files.length } }));
            if (failed === 0) {
                if (input.dataset.xlReload !== undefined) window.location.reload();
                else setTimeout(done, 800);
            }
        });
    }

    function enhanceUploads(root) {
        if (typeof DataTransfer === 'undefined') return;
        root.querySelectorAll('input[type="file"]').forEach((input) => {
            // SweetAlert dialogs read their own file input (Swal.getInput()) — never turn it into a drop-zone (testers 15-10)
            if (input.dataset.xlDone || isOff(input) || inGrid(input) || input.closest('.xl-dropzone, .swal2-container')) return;
            buildDropzone(input);
        });
    }

    // ── Responsive tables ───────────────────────────────────────────────────────────────────────
    function wrapTables(root) {
        root.querySelectorAll('table.table').forEach((table) => {
            if (isOff(table) || table.id === 'crudTable' || table.closest('.table-responsive, .dataTables_wrapper, .dt-container, .ag-root-wrapper, .dropdown-menu')) return;
            const wrap = document.createElement('div');
            wrap.className = 'table-responsive';
            table.parentNode.insertBefore(wrap, table);
            wrap.appendChild(table);
        });
    }

    // ── Numeric table columns (owner 07-11, DEC-249): a body column whose filled cells are all numbers is right-aligned ──
    const NUMERIC = /^[-+]?(₹\s*)?[\d,]+(\.\d+)?\s*%?$/;
    function alignTableNumbers(root) {
        root.querySelectorAll('table.table').forEach((table) => {
            if (isOff(table) || !table.tBodies.length) return;
            const rows = Array.from(table.tBodies[0].rows).filter((r) => r.cells.length > 1);
            const width = rows.reduce((m, r) => Math.max(m, r.cells.length), 0);
            for (let i = 0; i < width; i++) {
                const cells = rows.map((r) => r.cells[i]).filter((c) => c && c.colSpan === 1);
                const filled = cells.filter((c) => c.textContent.trim() !== '');
                if (filled.length && filled.every((c) => NUMERIC.test(c.textContent.trim()))) cells.forEach((c) => c.classList.add('xl-num'));
            }
        });
    }

    // ── Form cards (to-do U1): collapse, drag to reorder, required filled / total ─────────────────
    // Every .card with a .card-header inside a <form> gets a grip (drag, or Alt+↑/↓ on it), a collapse chevron and a
    // "filled / total" badge for its required fields. Order and collapsed cards are remembered per screen (record ids
    // in the URL are ignored, so every edit page of an entity shares one layout) in localStorage "xl.cards:{path}".
    const CARD_STORE = 'xl.cards:' + location.pathname.replace(/\/\d+(?=\/|$)/g, '/#');
    const readCards = () => { try { return JSON.parse(localStorage.getItem(CARD_STORE) || '{}') || {}; } catch (e) { return {}; } };
    const writeCards = (state) => { try { localStorage.setItem(CARD_STORE, JSON.stringify(state)); } catch (e) { /* private mode */ } };
    const cardsOf = (parent) => Array.from(parent.children).filter((el) => el.classList.contains('xl-card'));
    const groupKey = (parent) => parent.id || 'g' + Array.from(document.querySelectorAll('.xl-card-group')).indexOf(parent);

    function cardKey(card, used) {
        const header = card.querySelector(':scope > .card-header');
        const title = (header.querySelector('.card-title') || header).textContent || 'card';
        let key = title.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40) || 'card';
        let n = 1;
        while (used.has(key)) key = key.replace(/~\d+$/, '') + '~' + ++n;
        used.add(key);
        return key;
    }

    /** Required fields of a card: Backpack's `.form-group.required` wrappers plus any [required] control outside one. */
    function requiredCount(card) {
        const controls = (scope) => Array.from(scope.querySelectorAll('input, select, textarea'))
            .filter((c) => !c.disabled && c.name !== '_token' && c.name !== '_method');
        const filled = (list) => list.some((c) => (c.type === 'checkbox' || c.type === 'radio') ? c.checked
            : (c.multiple ? c.selectedOptions.length > 0 : String(c.value || '').trim() !== ''));
        let total = 0, done = 0;
        const wrappers = Array.from(card.querySelectorAll('.form-group.required, [bp-field-wrapper].required'));
        wrappers.forEach((w) => { const list = controls(w); if (!list.length) return; total++; if (filled(list)) done++; });
        const seen = new Set();
        card.querySelectorAll('[required]').forEach((c) => {
            if (c.disabled || wrappers.some((w) => w.contains(c))) return;
            const key = (c.type === 'radio' || c.type === 'checkbox') && c.name ? c.name : c;
            if (seen.has(key)) return;
            seen.add(key);
            total++;
            const group = typeof key === 'string' ? Array.from(card.querySelectorAll(`[name="${CSS.escape(key)}"]`)) : [c];
            if (filled(group)) done++;
        });
        return { total, done };
    }

    function refreshCount(card) {
        const badge = card.querySelector(':scope > .card-header .xl-req');
        if (!badge) return;
        const { total, done } = requiredCount(card);
        badge.hidden = total === 0;
        badge.textContent = done + '/' + total;
        badge.className = 'badge xl-req ' + (done >= total ? 'bg-success-lt' : 'bg-warning-lt');
        badge.title = `Required fields filled: ${done} of ${total}`;
    }

    function saveOrder(parent) {
        const state = readCards();
        state.order = state.order || {};
        state.order[groupKey(parent)] = cardsOf(parent).map((c) => c.dataset.xlCard);
        writeCards(state);
    }

    function setCollapsed(card, collapsed, save) {
        card.classList.toggle('xl-collapsed', collapsed);
        card.querySelector(':scope > .card-header .xl-card-toggle')?.setAttribute('aria-expanded', String(!collapsed));
        if (!save) return;
        const state = readCards();
        const list = new Set(state.collapsed || []);
        collapsed ? list.add(card.dataset.xlCard) : list.delete(card.dataset.xlCard);
        state.collapsed = Array.from(list);
        writeCards(state);
    }

    /** Put the cards of one parent in the saved order; other children (buttons, hidden inputs) keep their places. */
    function restoreOrder(parent, saved) {
        const cards = cardsOf(parent);
        if (!saved || cards.length < 2) return;
        const rank = (c) => { const i = saved.indexOf(c.dataset.xlCard); return i < 0 ? saved.length + cards.indexOf(c) : i; };
        const sorted = cards.slice().sort((a, b) => rank(a) - rank(b));
        if (sorted.every((c, i) => c === cards[i])) return;
        const slots = cards.map((c) => { const mark = document.createComment('xl'); parent.insertBefore(mark, c); return mark; });
        slots.forEach((mark, i) => { parent.insertBefore(sorted[i], mark); mark.remove(); });
    }

    let dragged = null;
    function wireDrag(card, handle) {
        handle.addEventListener('pointerdown', () => { card.draggable = true; });
        handle.addEventListener('pointerup', () => { card.draggable = false; });
        card.addEventListener('dragstart', (e) => {
            if (!card.draggable) return;
            e.stopPropagation();
            dragged = card;
            card.classList.add('xl-dragging');
            e.dataTransfer.effectAllowed = 'move';
            // a private type: Firefox needs data to start a drag, and inputs never accept it as dropped text
            try { e.dataTransfer.setData('application/x-xl-card', card.dataset.xlCard); } catch (err) { /* old browsers */ }
        });
        card.addEventListener('dragover', (e) => {
            if (!dragged || dragged === card || dragged.parentNode !== card.parentNode) return;
            e.preventDefault();
            const box = card.getBoundingClientRect();
            card.parentNode.insertBefore(dragged, e.clientY > box.top + box.height / 2 ? card.nextSibling : card);
        });
        card.addEventListener('drop', (e) => { if (dragged) e.preventDefault(); });
        card.addEventListener('dragend', () => {
            card.draggable = false;
            card.classList.remove('xl-dragging');
            if (dragged) saveOrder(dragged.parentNode);
            dragged = null;
        });
        handle.addEventListener('keydown', (e) => {
            if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
            e.preventDefault();
            const siblings = cardsOf(card.parentNode);
            const target = siblings[siblings.indexOf(card) + (e.key === 'ArrowUp' ? -1 : 1)];
            if (!target) return;
            card.parentNode.insertBefore(card, e.key === 'ArrowUp' ? target : target.nextSibling);
            saveOrder(card.parentNode);
            handle.focus();
        });
    }

    function enhanceCards(root) {
        const scope = (root.matches && root.matches('.card') ? [root] : []).concat(Array.from(root.querySelectorAll('form .card')));
        const fresh = scope.filter((card) => !card.dataset.xlCard && card.closest('form') && !isOff(card)
            && card.querySelector(':scope > .card-header') && !inGrid(card));
        if (fresh.length) {
            const state = readCards();
            const collapsed = new Set(state.collapsed || []);
            const used = new Set(Array.from(document.querySelectorAll('[data-xl-card]')).map((c) => c.dataset.xlCard));
            const parents = new Set();
            fresh.forEach((card) => {
                card.dataset.xlCard = cardKey(card, used);
                card.classList.add('xl-card');
                card.parentNode.classList.add('xl-card-group');
                parents.add(card.parentNode);
                const header = card.querySelector(':scope > .card-header');
                const tools = document.createElement('div');
                tools.className = 'xl-card-tools';
                tools.innerHTML = '<span class="badge xl-req" hidden></span>'
                    + '<button type="button" class="btn btn-ghost-secondary btn-sm xl-card-toggle" aria-expanded="true" title="Collapse / expand"><i class="la la-angle-down"></i></button>';
                const actions = header.querySelector(':scope > .card-actions');
                actions ? actions.prepend(tools) : header.appendChild(tools);
                tools.querySelector('.xl-card-toggle').addEventListener('click', () => setCollapsed(card, !card.classList.contains('xl-collapsed'), true));
                if (collapsed.has(card.dataset.xlCard)) setCollapsed(card, true, false);
                refreshCount(card);
            });
            parents.forEach((parent) => {
                const siblings = cardsOf(parent);
                if (siblings.length < 2) return;
                restoreOrder(parent, (state.order || {})[groupKey(parent)]);
                siblings.forEach((card) => {
                    const header = card.querySelector(':scope > .card-header');
                    if (header.querySelector(':scope > .xl-card-handle')) return;
                    const handle = document.createElement('button');
                    handle.type = 'button';
                    handle.className = 'btn btn-ghost-secondary btn-sm xl-card-handle';
                    handle.title = 'Drag to reorder (or Alt + ↑ / ↓)';
                    handle.setAttribute('aria-label', 'Move card');
                    handle.innerHTML = '<i class="la la-grip-vertical"></i>';
                    header.prepend(handle);
                    wireDrag(card, handle);
                });
            });
        }
        // content added inside an existing card (repeatable rows, AJAX) → recount it
        const host = root.closest && root.closest('.xl-card');
        if (host) refreshCount(host);
    }

    // one listener for every card: recount on edits; open a collapsed card when the browser flags an invalid field
    // in it (a hidden invalid field would otherwise block the submit silently)
    let recount = null;
    const queueRecount = (e) => {
        const card = e.target.closest && e.target.closest('.xl-card');
        if (!card) return;
        recount = recount || new Set();
        recount.add(card);
        requestAnimationFrame(() => { if (recount) { recount.forEach(refreshCount); recount = null; } });
    };
    document.addEventListener('input', queueRecount, true);
    document.addEventListener('change', queueRecount, true);
    document.addEventListener('invalid', (e) => {
        let card = e.target.closest && e.target.closest('.xl-collapsed');
        while (card) { setCollapsed(card, false, false); card = card.parentElement && card.parentElement.closest('.xl-collapsed'); }
    }, true);

    // ── Labels (Q6, accessibility): legacy forms put a <label> next to its control without `for`, so screen readers
    // announce nothing. Link each such label to the first unlabelled control after it in the same field container;
    // a control that still has no label gets an aria-label from its placeholder (or a select's first option). ─────────
    const CONTROL = 'input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=reset]), select, textarea';
    let labelSeq = 0;
    function hasLabel(el) {
        return (el.id && document.querySelector(`label[for="${CSS.escape(el.id)}"]`)) || el.closest('label')
            || el.hasAttribute('aria-label') || el.hasAttribute('aria-labelledby');
    }
    function enhanceLabels(root) {
        root.querySelectorAll('label:not([for])').forEach((label) => {
            if (label.querySelector(CONTROL)) return;   // wraps its control already
            const box = label.closest('.form-group, .mb-3, .mb-2, [class*="col-"], td, .input-group') || label.parentElement;
            if (!box) return;
            const control = [...box.querySelectorAll(CONTROL)].find((el) => !hasLabel(el)
                && (label.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING));
            if (!control) return;
            if (!control.id) control.id = 'xl-l-' + (++labelSeq);
            label.setAttribute('for', control.id);
        });
        root.querySelectorAll(CONTROL).forEach((el) => {
            if (hasLabel(el) || inGrid(el) || el.closest('.select2-container, .flatpickr-calendar')) return;
            const text = el.getAttribute('placeholder') || el.getAttribute('title')
                || (el.tagName === 'SELECT' && el.options.length ? el.options[0].text : '');
            if (text && text.trim()) el.setAttribute('aria-label', text.trim());
        });
        // icon-only buttons / links (×, trash, cart …) get a spoken name: their title, else one from the icon (DEC-106)
        root.querySelectorAll('button, a.btn, [role="button"]').forEach((el) => {
            if (el.hasAttribute('aria-label') || el.hasAttribute('aria-labelledby') || el.textContent.trim() !== ''
                || el.querySelector('img[alt]:not([alt=""])')) return;
            const icon = (el.querySelector('i, .la, .fa, .ti') || {}).className || '';
            const name = el.getAttribute('title') || (el.classList.contains('btn-close') ? 'Close'
                : (ICON_NAMES.find(([re]) => re.test(icon)) || [null, ''])[1]);
            if (name) el.setAttribute('aria-label', name);
        });
    }
    const ICON_NAMES = [[/trash|delete/, 'Delete'], [/times|close|xmark/, 'Close'], [/pen|edit|pencil/, 'Edit'],
        [/eye/, 'View'], [/cart-plus/, 'Add to cart'], [/plus/, 'Add'], [/download/, 'Download'], [/upload/, 'Upload'],
        [/print/, 'Print'], [/search/, 'Search'], [/copy/, 'Copy'], [/sync|redo|refresh/, 'Refresh'], [/angle-down|chevron-down/, 'Expand']];

    // ── Images (to-do U4): lazy + async decode unless the markup says otherwise ────────────────────
    function enhanceImages(root) {
        root.querySelectorAll('img:not([loading])').forEach((img) => {
            img.loading = 'lazy';
            if (!img.hasAttribute('decoding')) img.decoding = 'async';
        });
        // an image without alt: its title, a logo is "Logo", anything else decorative (alt="") — never read the file name
        root.querySelectorAll('img:not([alt])').forEach((img) => {
            img.alt = img.getAttribute('title') || (/logo/i.test(img.className + ' ' + img.getAttribute('src')) ? 'Logo' : '');
        });
    }

    // ── Colour swatches (DEC-205) ───────────────────────────────────────────────────────────────────
    const HEX = /^#[0-9A-Fa-f]{6}$/;
    /** Paint one swatch from its data-xl-swatch / data-xl-swatch-roof codes (a data value, so a CSS variable, not a style rule). */
    function paintSwatch(el) {
        const hex = el.getAttribute('data-xl-swatch');
        const roof = el.getAttribute('data-xl-swatch-roof');
        if (hex && HEX.test(hex)) el.style.setProperty('--xl-swatch', hex);
        if (roof && HEX.test(roof)) { el.style.setProperty('--xl-swatch-roof', roof); el.classList.add('xl-colour-swatch-roof'); }
    }
    function enhanceSwatches(root) {
        root.querySelectorAll('[data-xl-swatch]').forEach(paintSwatch);
    }
    /**
     * Colour swatches for JS-drawn cells (AG Grid): XL.colourSwatches([{ name, hex, roof }, …]) returns the same element
     * as the price lists use — a square per colour, the name on hover / focus and for screen readers; { count: true }
     * adds the bold number of colours after them ([7]).
     */
    // <x-ui.colour-picker>: the picker and the "#RRGGBB" text box stay in step (delegated, so late-drawn forms work too)
    document.addEventListener('input', (e) => {
        const box = e.target.closest && e.target.closest('[data-xl-colour-picker]');
        if (!box) return;
        const pick = box.querySelector('[data-xl-colour-pick]');
        const text = box.querySelector('[data-xl-colour-text]');
        if (e.target === pick) {
            text.value = pick.value.toUpperCase();
        } else if (e.target === text) {
            let v = text.value.trim().replace(/^#/, '');
            if (/^[0-9A-Fa-f]{3}$/.test(v)) v = v.replace(/./g, '$&$&');
            if (/^[0-9A-Fa-f]{6}$/.test(v)) pick.value = '#' + v.toLowerCase();
        }
    });
    XL.colourSwatches = function (list, opts) {
        opts = opts || {};
        const wrap = document.createElement('span');
        wrap.className = 'xl-colour-swatches';
        (list || []).forEach((s) => {
            const el = document.createElement('span');
            el.className = 'xl-colour-swatch';
            el.setAttribute('role', 'img');
            el.setAttribute('tabindex', '0');
            el.setAttribute('aria-label', s.name || '');
            el.setAttribute('data-xl-tip', s.name || '');
            el.setAttribute('data-xl-swatch', s.hex || '');
            if (s.roof) el.setAttribute('data-xl-swatch-roof', s.roof);
            paintSwatch(el);
            wrap.appendChild(el);
        });
        if (opts.count) {   // the number of colours after the squares, bold: [7]
            const n = document.createElement('strong');
            n.className = 'xl-colour-count';
            n.textContent = '[' + (list || []).length + ']';
            wrap.appendChild(n);
        }
        return wrap;
    };

    /**
     * Non-blocking user message (the rules forbid alert()): a Backpack Noty toast, or alert() when Noty is missing.
     * XL.notify('Max 2 MB');  XL.notify('Failed to save', 'error');  types: warning (default) | error | success | info
     */
    XL.notify = function (text, type) {
        const message = String(text === undefined || text === null ? '' : text);
        if (window.Noty) {
            new window.Noty({ type: type || (/fail|error|unable/i.test(message) ? 'error' : 'warning'), text: message, timeout: 5000 }).show();
            return;
        }
        window.alert(message);
    };

    XL.enhance = function (root) {
        root = root || document;
        [enhanceLabels, enhanceDates, enhanceSelects, enhanceUploads, wrapTables, alignTableNumbers, enhanceCards, enhanceImages, enhanceSwatches].forEach((fn) => {
            try { fn(root); } catch (e) { /* one broken widget must not stop the others */ }
        });
    };

    // reporting org chart (My account): keep the box the user opened / closed in view as the chart grows sideways
    document.addEventListener('toggle', (e) => {
        const details = e.target;
        if (!(details instanceof HTMLDetailsElement) || !details.closest('.xl-people-scroll')) return;
        const box = details.querySelector(':scope > summary');
        if (box && box.scrollIntoView) box.scrollIntoView({ block: 'nearest', inline: 'center' });
    }, true);

    // ── Row actions + tooltips (DEC-118) ────────────────────────────────────────────────────────────
    // Row actions are icon buttons whose `data-xl-tip` explains them. Tabler does not expose its Tooltip class and only
    // wires tooltips present at load, while AG Grid draws rows later — so one delegated tooltip serves every
    // [data-xl-tip] (hover and keyboard focus), styled with Tabler's own .tooltip classes.
    let tipEl = null;
    let tipFor = null;
    let actionRegistry = null;
    /** The row-action registry (icon, tone, label, tip per action) from the `xl-row-actions` meta tag. */
    function registry() {
        if (!actionRegistry) {
            const meta = document.querySelector('meta[name="xl-row-actions"]');
            try { actionRegistry = meta ? JSON.parse(meta.content) : {}; } catch (e) { actionRegistry = {}; }
        }
        return actionRegistry;
    }
    function hideTip() {
        if (tipEl) tipEl.remove();
        tipEl = null;
        tipFor = null;
    }
    function tipText(target) {
        const own = target.getAttribute('data-xl-tip');
        if (own) return own;
        const action = target.getAttribute('data-xl-action');
        const def = action && registry()[action];
        return def ? def.tip : '';
    }
    function showTip(target) {
        const text = tipText(target);
        if (!text || tipFor === target) return;
        hideTip();
        tipFor = target;
        tipEl = document.createElement('div');
        tipEl.className = 'tooltip bs-tooltip-top show xl-tip';
        tipEl.setAttribute('role', 'tooltip');
        tipEl.innerHTML = '<div class="tooltip-arrow"></div><div class="tooltip-inner"></div>';
        tipEl.querySelector('.tooltip-inner').textContent = text;
        // Bootstrap's .tooltip has no position of its own (Popper sets it): absolute + content width BEFORE measuring,
        // or the box measures the whole page width and lands at the far left (owner 24-11)
        tipEl.style.position = 'absolute';
        tipEl.style.top = '0';
        tipEl.style.left = '0';
        tipEl.style.width = 'max-content';
        document.body.appendChild(tipEl);
        const r = target.getBoundingClientRect();
        const t = tipEl.getBoundingClientRect();
        // DEC-301 (owner 21-11 / 24-11): inside [data-xl-tip-place="right"] the tip sits just right of the button, vertically
        // centred; when the right has no room it goes just below the button, starting at it — never outside the screen
        if (target.closest('[data-xl-tip-place="right"]')) {
            const viewport = document.documentElement.clientWidth;
            const arrowSide = tipEl.querySelector('.tooltip-arrow');
            arrowSide.style.position = 'absolute';
            tipEl.style.position = 'absolute';
            if (viewport - r.right - 8 >= t.width + 6) {
                tipEl.classList.replace('bs-tooltip-top', 'bs-tooltip-end');
                tipEl.style.top = (r.top + window.scrollY + r.height / 2 - t.height / 2) + 'px';
                tipEl.style.left = (r.right + window.scrollX + 6) + 'px';
                arrowSide.style.top = (t.height / 2 - 6) + 'px';   // the side comes from .bs-tooltip-end
            } else {
                tipEl.classList.replace('bs-tooltip-top', 'bs-tooltip-bottom');
                const below = Math.min(Math.max(window.scrollX + 8, r.left + window.scrollX), window.scrollX + viewport - t.width - 8);
                tipEl.style.top = (r.bottom + window.scrollY + 6) + 'px';
                tipEl.style.left = below + 'px';
                arrowSide.style.left = Math.max(6, Math.min(t.width - 18, r.left + window.scrollX + r.width / 2 - below - 6)) + 'px';
            }

            return;
        }
        let top = r.top + window.scrollY - t.height - 6;
        if (r.top - t.height - 6 < 0) {   // no room above: show below
            tipEl.classList.replace('bs-tooltip-top', 'bs-tooltip-bottom');
            top = r.bottom + window.scrollY + 6;
        }
        const left = Math.min(Math.max(8, r.left + window.scrollX + r.width / 2 - t.width / 2), window.scrollX + document.documentElement.clientWidth - t.width - 8);
        tipEl.style.position = 'absolute';
        tipEl.style.top = top + 'px';
        tipEl.style.left = left + 'px';
        const arrow = tipEl.querySelector('.tooltip-arrow');
        arrow.style.position = 'absolute';
        arrow.style.left = Math.max(6, r.left + window.scrollX + r.width / 2 - left - 6) + 'px';
    }
    document.addEventListener('mouseover', (e) => {
        const target = e.target.closest && e.target.closest('[data-xl-tip], [data-xl-action]');
        if (target) showTip(target);
        else if (tipFor && !tipFor.contains(e.target)) hideTip();
    });
    document.addEventListener('focusin', (e) => {
        const target = e.target.closest && e.target.closest('[data-xl-tip], [data-xl-action]');
        if (target) showTip(target);
    });
    document.addEventListener('focusout', hideTip);
    document.addEventListener('click', hideTip, true);
    window.addEventListener('scroll', hideTip, true);

    /**
     * The HTML of one row action for JS-built cells, same icon / colour / tooltip as the server (registry in the
     * `xl-row-actions` meta tag): XL.rowAction('edit', { href: url }) or XL.rowAction('delete', { attrs: { 'data-id': 5 } }).
     */
    XL.rowAction = function (action, opts) {
        opts = opts || {};
        const def = registry()[action];
        if (!def) { console.warn('XL.rowAction: unknown action ' + action); return ''; }
        const esc = (v) => String(v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        const attrs = Object.assign({}, opts.attrs || {});
        // DEC-290: icon + label, outlined in the action's colour; opts.text = false keeps an icon-only button
        const text = opts.text === false ? '' : (typeof opts.text === 'string' ? opts.text : def.label);
        const cls = 'btn btn-sm xl-btn xl-tone-' + def.tone + (text ? '' : ' btn-icon') + ' xl-row-action ' + (attrs.class || '');
        delete attrs.class;
        delete attrs.title;
        const tag = opts.href ? 'a' : 'button';
        let html = '<' + tag + (opts.href ? ' href="' + esc(opts.href) + '"' : ' type="button"') + ' class="' + esc(cls.trim()) + '"'
            + ' aria-label="' + esc(def.label) + '"' + (opts.tip ? ' data-xl-tip="' + esc(opts.tip) + '"' : '') + ' data-xl-action="' + esc(action) + '"';
        Object.keys(attrs).forEach((k) => { html += ' ' + k + '="' + esc(attrs[k]) + '"'; });
        // DEC-282: downloads show the round, filled download icon (colour = kind of download)
        const glyph = def.round
            ? '<span class="xl-dl bg-' + def.tone + ' text-white" aria-hidden="true"><i class="la ' + def.icon + '"></i></span>'
            : '<i class="la ' + def.icon + '" aria-hidden="true"></i>';
        return html + '>' + glyph + (text ? '<span>' + esc(text) + '</span>' : '') + '</' + tag + '>';
    };
    /** Several row actions side by side (the standard strip). */
    XL.rowActions = function (htmlList) {
        return '<div class="xl-row-actions">' + htmlList.filter(Boolean).join('') + '</div>';
    };

    function start() {
        // grids created before this file loaded: wrap late AG-Grid loads and re-render date cells
        if (window.agGrid && XL.wrapAgGrid && !window.agGrid.__xl) window.agGrid = XL.wrapAgGrid(window.agGrid);
        // Select2 announces changes through jQuery only, which native listeners never see
        if (window.jQuery) window.jQuery(document).on('change', 'select', queueRecount);
        (XL.grids || []).forEach((api) => { try { api && api.refreshCells && api.refreshCells({ force: true }); } catch (e) { /* destroyed grid */ } });
        XL.enhance(document);
        let queued = [];
        let timer = null;
        new MutationObserver((mutations) => {
            mutations.forEach((m) => m.addedNodes.forEach((n) => {
                if (n.nodeType === 1 && !inGrid(n) && !n.closest('.select2-container, .flatpickr-calendar, .xl-dropzone')) queued.push(n);
            }));
            if (queued.length && !timer) {
                timer = setTimeout(() => {
                    const nodes = queued; queued = []; timer = null;
                    nodes.forEach((n) => n.isConnected && XL.enhance(n.parentNode || n));
                }, 150);
            }
        }).observe(document.body, { childList: true, subtree: true });
    }

    /**
     * DEC-192: the top-bar "clear browser cache" button ([data-xl-clear-cache] = the endpoint). The endpoint answers with
     * Clear-Site-Data: "cache"; this then drops Cache Storage, service workers, sessionStorage and localStorage except the
     * appearance key, and reloads. Cookies (the login, the xl_layout appearance cookie) are not touched.
     */
    const KEEP_LOCAL = ['colorMode'];
    document.addEventListener('click', function (e) {
        const btn = e.target.closest && e.target.closest('[data-xl-clear-cache]');
        if (!btn) return;
        e.preventDefault();
        btn.disabled = true;
        const done = btn.dataset.xlDone || 'Browser cache cleared — reloading…';
        const failed = btn.dataset.xlFailed || 'The cache could not be cleared — try again.';
        fetch(btn.dataset.xlClearCache, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': meta('csrf-token', ''), 'Accept': 'application/json' },
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const jobs = [];
            if (window.caches && caches.keys) {
                jobs.push(caches.keys().then((keys) => Promise.all(keys.map((k) => caches.delete(k)))));
            }
            if (navigator.serviceWorker && navigator.serviceWorker.getRegistrations) {
                jobs.push(navigator.serviceWorker.getRegistrations().then((regs) => Promise.all(regs.map((reg) => reg.unregister()))));
            }
            try { sessionStorage.clear(); } catch (err) { /* storage blocked */ }
            try {
                Object.keys(localStorage).forEach((k) => { if (KEEP_LOCAL.indexOf(k) === -1) localStorage.removeItem(k); });
            } catch (err) { /* storage blocked */ }
            return Promise.all(jobs).catch(() => null);
        }).then(function () {
            XL.notify(done, 'success');
            setTimeout(() => window.location.reload(), 600);
        }).catch(function () {
            btn.disabled = false;
            XL.notify(failed, 'error');
        });
    });

    // run after page scripts (which usually initialise on DOMContentLoaded / jQuery ready) so we skip
    // anything they already enhanced
    if (document.readyState === 'complete') start();
    else window.addEventListener('load', start);
})();
