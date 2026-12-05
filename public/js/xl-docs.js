/*
 * My Docs — the file manager (DEC-223 / DEC-224 / DEC-225, FRS 23 Open plan phases 1–2).
 * Draws the folder tree (company, mine, shared with me), the smart views, packs, the folder / view / pack contents (grid
 * or list) and the details drawer from the JSON of DocsManagerController; moves files and folders by drag and drop or
 * the Move dialog; selection bar (move, pack, share, zip, delete); share dialog (people, designation, department, org
 * unit; View / Download / Edit / Manage; until a date); Shared by me with Stop. Uploads go through the shared drop-zone
 * (<x-ui.upload>) with the folder, type and expiry entered in the dialog. Config and wording: window.XL_DOCS
 * (resources/lang/en/utils.php → docs / fields). Hash links: #folder=, #pack=, #doc=, #view=.
 */
(function () {
    'use strict';

    const cfg = window.XL_DOCS;
    const root = document.getElementById('xl-docs');
    if (!cfg || !root) return;

    // Dialogs and the details drawer live under <body>: inside the page content they sit below Bootstrap's backdrop
    // (the content is its own stacking context), so the backdrop covered them and the top bar hid their header.
    root.querySelectorAll('.modal, .offcanvas-end').forEach((el) => document.body.appendChild(el));

    const T = cfg.text;
    const F = cfg.fields;
    const $ = (sel, el) => (el || root).querySelector(sel) || (el ? null : document.querySelector(sel));
    const $$ = (sel, el) => Array.from((el || root).querySelectorAll(sel));
    const esc = (v) => String(v === null || v === undefined ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const tr = (text, params) => String(text || '').replace(/:(\w+)/g, (m, k) => (params && params[k] !== undefined ? params[k] : m));
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const notify = (text, type) => (window.XL && XL.notify ? XL.notify(text, type) : null);
    const fmtDate = (iso) => (iso && window.XL && XL.formatDate ? XL.formatDate(iso) : iso || '');
    const rowAction = (action, opts) => (window.XL && XL.rowAction ? XL.rowAction(action, opts) : '');
    const store = {
        get(key, fallback) { try { const v = window.localStorage.getItem('xl-docs-' + key); return v === null ? fallback : JSON.parse(v); } catch (e) { return fallback; } },
        set(key, value) { try { window.localStorage.setItem('xl-docs-' + key, JSON.stringify(value)); } catch (e) { /* private mode */ } },
    };
    const ICONS = { pdf: 'la-file-pdf', doc: 'la-file-word', docx: 'la-file-word', xls: 'la-file-excel', xlsx: 'la-file-excel', csv: 'la-file-csv',
        txt: 'la-file-alt', mp3: 'la-file-audio', wav: 'la-file-audio', mp4: 'la-file-video', zip: 'la-file-archive' };
    const LEVEL_TONE = { VIEW: 'azure', DOWNLOAD: 'green', EDIT: 'blue', MANAGE: 'purple' };
    const DRAG_TYPE = 'application/x-xl-docs';

    const state = {
        view: 'all', folderId: null, packId: null, q: '', docType: '', sort: '', page: 1,
        layout: store.get('layout', 'grid'), items: [], selected: new Set(), anchor: null,
        folders: [], packs: [], open: new Set(store.get('open', [])), hasMore: false, current: null, pack: null,
    };

    // ── server calls ────────────────────────────────────────────────────────────────────────────
    async function api(method, url, body, quiet) {
        const res = await fetch(url, {
            method,
            headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
            credentials: 'same-origin',
        });
        let data = {};
        try { data = await res.json(); } catch (e) { /* not JSON */ }
        if (!res.ok || data.ok === false) {
            const message = data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : res.statusText);
            if (!quiet) notify(tr(T.js.failed, { message }), 'error');
            throw new Error(message);
        }
        return data;
    }
    const docUrl = (id) => cfg.urls.doc + '/' + id;
    const folderUrl = (id, suffix) => cfg.urls.folders + '/' + id + (suffix || '');
    const levelBadge = (level) => (level ? '<span class="badge bg-' + (LEVEL_TONE[level] || 'secondary') + '-lt">' + esc(T.levels[level] || level) + '</span>' : '');

    // ── tree, views, packs ──────────────────────────────────────────────────────────────────────
    async function loadTree() {
        const data = await api('GET', cfg.urls.tree);
        state.folders = data.folders || [];
        state.packs = data.packs || [];
        Object.entries(data.counts || {}).forEach(([view, n]) => {
            const badge = $('[data-count="' + view + '"]');
            if (badge) { badge.textContent = n; badge.hidden = !n; }
        });
        renderTree();
        renderPacks();
    }

    const childrenOf = (id) => state.folders.filter((f) => (f.parent_id || null) === id);
    const folderById = (id) => state.folders.find((f) => f.id === Number(id));
    const isInside = (id, ancestorId) => {
        for (let f = folderById(id); f; f = folderById(f.parent_id)) { if (f.id === ancestorId) return true; }
        return false;
    };
    const canShareFolder = (f) => !!f && (f.can_manage || f.level === 'MANAGE');

    function renderTree() {
        const tree = $('#xl-docs-tree');
        const block = (title, test) => {
            const tops = state.folders.filter((f) => !f.parent_id && test(f));
            if (!tops.length) return '';
            return '<div class="xl-docs-tree-head">' + esc(title) + '</div><ul class="xl-docs-tree-list" role="group">' + tops.map(node).join('') + '</ul>';
        };
        tree.innerHTML = (block(T.company, (f) => f.kind === 'COMPANY') + block(T.personal, (f) => f.kind === 'PERSONAL' && !f.shared)
            + block(T.views.shared, (f) => f.kind === 'PERSONAL' && f.shared)) || '<div class="text-body-secondary small px-3 py-2">—</div>';
        markActive();
    }

    function node(f) {
        const kids = childrenOf(f.id);
        const open = state.open.has(f.id);
        const items = [];
        if (f.can_manage) {
            items.push(['sub', T.js.subfolder], ['rename', T.js.rename], ['move', T.js.move]);
        }
        if (canShareFolder(f)) items.push(['share', T.share]);
        if (f.can_manage) items.push(['delete', T.delete]);
        const menu = items.length
            ? '<div class="dropdown xl-docs-node-menu"><button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" data-bs-toggle="dropdown" aria-expanded="false" aria-label="' + esc(f.name) + '"><i class="la la-ellipsis-h" aria-hidden="true"></i></button>'
                + '<div class="dropdown-menu dropdown-menu-end">' + items.map(([act, label]) => '<button type="button" class="dropdown-item' + (act === 'delete' ? ' text-danger' : '') + '" data-folder-act="' + act + '" data-id="' + f.id + '">' + esc(label) + '</button>').join('')
                + '</div></div>'
            : '';
        return '<li role="treeitem" aria-expanded="' + (kids.length ? String(open) : 'false') + '" data-folder="' + f.id + '">'
            + '<div class="xl-docs-node"' + (f.can_file ? ' data-drop-folder="' + f.id + '"' : '') + (f.can_manage ? ' draggable="true" data-drag-folder="' + f.id + '"' : '') + ' data-node="' + f.id + '">'
            + (kids.length ? '<button type="button" class="xl-docs-caret" data-toggle="' + f.id + '" aria-label="' + esc(f.name) + '"><i class="la ' + (open ? 'la-angle-down' : 'la-angle-right') + '" aria-hidden="true"></i></button>' : '<span class="xl-docs-caret"></span>')
            + '<button type="button" class="xl-docs-node-open" data-open-folder="' + f.id + '">'
            + '<i class="la la-folder' + (open ? '-open' : '') + (f.colour ? ' text-' + esc(f.colour) : '') + '" aria-hidden="true"></i>'
            + '<span class="text-truncate">' + esc(f.name) + '</span>'
            + (f.files ? '<span class="xl-docs-node-count">' + f.files + '</span>' : '')
            + '</button>' + menu + '</div>'
            + (kids.length && open ? '<ul class="xl-docs-tree-list" role="group">' + kids.map(node).join('') + '</ul>' : '')
            + '</li>';
    }

    function renderPacks() {
        const box = $('#xl-docs-packs');
        box.innerHTML = state.packs.length
            ? state.packs.map((p) => '<div class="xl-docs-pack" data-pack-node="' + p.id + '"><button type="button" class="xl-docs-node-open" data-open-pack="' + p.id + '"><i class="la la-box" aria-hidden="true"></i><span class="text-truncate">' + esc(p.name)
                + '</span><span class="xl-docs-node-count">' + p.count + '</span></button>'
                + rowAction('download', { href: cfg.urls.packZip + '/' + p.id + '/zip' }) + '</div>').join('')
            : '<div class="text-body-secondary small px-3 py-1">—</div>';
        markActive();
    }

    function markActive() {
        $$('.xl-docs-view').forEach((b) => b.classList.toggle('active', state.view === b.dataset.view));
        $$('.xl-docs-node').forEach((n) => n.classList.toggle('active', state.view === 'folder' && Number(n.dataset.node) === state.folderId));
        $$('.xl-docs-pack').forEach((n) => n.classList.toggle('active', state.view === 'pack' && Number(n.dataset.packNode) === state.packId));
    }

    // ── contents ────────────────────────────────────────────────────────────────────────────────
    async function loadItems(append) {
        if (state.view === 'sharedby') return loadSharedBy();
        $('#xl-docs-sharedby').hidden = true;
        if (!append) { state.page = 1; state.items = []; state.selected.clear(); }
        const params = new URLSearchParams({ view: state.view, page: String(state.page) });
        if (state.view === 'folder') params.set('folder_id', String(state.folderId));
        if (state.view === 'pack') params.set('group_id', String(state.packId));
        if (state.q) params.set('q', state.q);
        if (state.docType) params.set('doc_type', state.docType);
        if (state.sort) params.set('sort', state.sort);
        const data = await api('GET', cfg.urls.items + '?' + params.toString());
        state.current = data.folder;
        state.pack = data.pack;
        state.hasMore = !!data.has_more;
        state.items = state.items.concat(data.items || []);
        if (!append) {
            renderCrumbs(data.crumbs || []);
            renderSubfolders(data.folders || []);
            renderPackCards(data.packs || []);
            renderContext();
        }
        renderItems();
        markActive();
    }

    function renderCrumbs(crumbs) {
        const ol = $('#xl-docs-crumbs');
        if (state.view === 'pack') {
            ol.innerHTML = '<li class="breadcrumb-item"><i class="la la-box me-1" aria-hidden="true"></i>' + esc(T.packs) + '</li><li class="breadcrumb-item active" aria-current="page">' + esc((state.pack || {}).name || '') + '</li>';
            return;
        }
        if (state.view !== 'folder') {
            ol.innerHTML = '<li class="breadcrumb-item active" aria-current="page">' + esc(T.views[state.view] || '') + '</li>';
            return;
        }
        ol.innerHTML = crumbs.map((c, i) => {
            const f = folderById(c.id);
            const drop = f && f.can_file ? ' data-drop-folder="' + c.id + '"' : '';
            return i === crumbs.length - 1
                ? '<li class="breadcrumb-item active" aria-current="page"' + drop + '>' + esc(c.name) + '</li>'
                : '<li class="breadcrumb-item"' + drop + '><a href="#folder=' + c.id + '">' + esc(c.name) + '</a></li>';
        }).join('');
    }

    /** Buttons for the folder / pack on screen: share it, upload into it, download the pack. */
    function renderContext() {
        const box = $('#xl-docs-context');
        const buttons = [];
        if (state.view === 'folder' && state.current) {
            const f = folderById(state.current.id);
            if (cfg.canUpload && state.current.can_file) buttons.push('<button type="button" class="btn btn-sm btn-outline-primary" data-docs-act="upload"><i class="la la-upload me-1" aria-hidden="true"></i>' + esc(T.upload) + '</button>');
            if (canShareFolder(f) || state.current.can_manage) buttons.push('<button type="button" class="btn btn-sm btn-outline-purple" data-share-target="FOLDER" data-id="' + state.current.id + '"><i class="la la-share-alt me-1" aria-hidden="true"></i>' + esc(T.share) + '</button>');
        }
        if (state.view === 'pack' && state.pack) {
            buttons.push('<a class="btn btn-sm btn-outline-secondary" href="' + esc(cfg.urls.packZip + '/' + state.pack.id + '/zip') + '"><i class="la la-file-archive me-1" aria-hidden="true"></i>' + esc(T.zip) + '</a>');
            if (state.pack.own) buttons.push('<button type="button" class="btn btn-sm btn-outline-purple" data-share-target="GROUP" data-id="' + state.pack.id + '"><i class="la la-share-alt me-1" aria-hidden="true"></i>' + esc(T.share) + '</button>');
        }
        box.innerHTML = buttons.join('');
        box.hidden = !buttons.length;
    }

    function renderSubfolders(folders) {
        $('#xl-docs-folders').innerHTML = folders.map((f) => '<button type="button" class="xl-docs-folder-card" data-open-folder="' + f.id + '"' + (folderById(f.id) && folderById(f.id).can_file ? ' data-drop-folder="' + f.id + '"' : '') + '>'
            + '<i class="la la-folder' + (f.colour ? ' text-' + esc(f.colour) : '') + '" aria-hidden="true"></i><span class="text-truncate">' + esc(f.name) + '</span>'
            + '<span class="xl-docs-node-count">' + (f.files || '') + '</span></button>').join('');
    }

    function renderPackCards(packs) {
        $('#xl-docs-packcards').innerHTML = packs.map((p) => '<button type="button" class="xl-docs-folder-card" data-open-pack="' + p.id + '">'
            + '<i class="la la-box text-purple" aria-hidden="true"></i><span class="text-truncate">' + esc(p.name) + '</span>'
            + '<span class="xl-docs-node-count">' + (p.count || '') + '</span></button>').join('');
    }

    function expiryBadge(d) {
        const e = d.expiry || {};
        if (!e.status || e.status === 'NONE') return '';
        if (e.status === 'EXPIRED') return '<span class="badge bg-red-lt">' + esc(tr(T.expiry.EXPIRED, { days: Math.abs(e.days_left) })) + '</span>';
        if (e.status === 'DUE') return '<span class="badge bg-orange-lt">' + esc(e.days_left === 0 ? T.expiry.TODAY : tr(T.expiry.DUE, { days: e.days_left })) + '</span>';
        return '<span class="badge bg-green-lt">' + esc(T.expiry.VALID) + ' · ' + esc(fmtDate(d.expiry_date)) + '</span>';
    }

    function thumb(d) {
        if (d.is_image && d.view_url) return '<img src="' + esc(d.view_url) + '" alt="" loading="lazy" decoding="async">';
        const icon = d.kind === 'INFORMATION' ? 'la-sticky-note' : ICONS[d.ext] || 'la-file-alt';
        return '<i class="la ' + icon + '" aria-hidden="true"></i>';
    }

    function checkbox(d) {
        const on = state.selected.has(d.id);
        return '<button type="button" class="xl-docs-check" role="checkbox" aria-checked="' + on + '" data-check="' + d.id + '" aria-label="' + esc(d.name) + '"><i class="la la-check" aria-hidden="true"></i></button>';
    }

    function renderItems() {
        const box = $('#xl-docs-items');
        box.className = state.layout === 'list' ? 'xl-docs-listview' : 'xl-docs-grid';
        $$('[data-layout]').forEach((b) => b.classList.toggle('active', b.dataset.layout === state.layout));
        const empty = !state.items.length && !$('#xl-docs-folders').children.length && !$('#xl-docs-packcards').children.length;
        $('#xl-docs-empty').hidden = !empty;
        $('#xl-docs-more').hidden = !state.hasMore;
        if (state.layout === 'list') {
            box.innerHTML = state.items.length ? '<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0"><thead><tr><th class="w-1"></th><th>' + esc(F.title) + '</th><th>' + esc(F.doc_type) + '</th><th>' + esc(F.owner)
                + '</th><th>' + esc(F.folder) + '</th><th>' + esc(F.expiry_date) + '</th><th>' + esc(F.level) + '</th><th>' + esc(F.added) + '</th><th class="w-1"></th></tr></thead><tbody>'
                + state.items.map((d) => '<tr class="xl-docs-item' + (state.selected.has(d.id) ? ' is-selected' : '') + '" data-id="' + d.id + '" tabindex="0" draggable="true">'
                    + '<td>' + checkbox(d) + '</td><td><span class="xl-docs-row-name"><span class="xl-docs-row-icon">' + thumb(d) + '</span><span class="text-truncate">' + esc(d.name) + '</span></span></td>'
                    + '<td>' + esc(d.doc_type || '') + '</td><td>' + esc(d.owner_name || '') + '</td><td>' + esc(d.folder_name || '') + '</td>'
                    + '<td>' + expiryBadge(d) + '</td><td>' + (d.level === 'MANAGE' ? '' : levelBadge(d.level)) + '</td><td>' + esc(fmtDate(d.created_at)) + '</td><td>' + rowActions(d) + '</td></tr>').join('')
                + '</tbody></table></div>' : '';
        } else {
            box.innerHTML = state.items.map((d) => '<div class="xl-docs-item xl-docs-card' + (state.selected.has(d.id) ? ' is-selected' : '') + '" data-id="' + d.id + '" tabindex="0" draggable="true">'
                + checkbox(d) + '<div class="xl-docs-thumb">' + thumb(d) + '</div>'
                + '<div class="xl-docs-card-name text-truncate">' + esc(d.name) + '</div>'
                + '<div class="xl-docs-card-meta">' + (d.doc_type ? '<span class="text-truncate">' + esc(d.doc_type) + '</span>' : '') + expiryBadge(d)
                + (d.level && d.level !== 'MANAGE' ? levelBadge(d.level) : '') + '</div></div>').join('');
        }
        renderSelection();
    }

    function rowActions(d) {
        if (!window.XL || !XL.rowActions) return '';
        return XL.rowActions([
            rowAction('preview', { attrs: { 'data-details': d.id } }),
            d.download_url ? rowAction('download', { href: d.download_url }) : '',
            d.can_manage ? rowAction('send', { attrs: { 'data-share-target': 'DOCUMENT', 'data-id': d.id }, tip: T.share }) : '',
            d.can_manage ? rowAction('delete', { attrs: { 'data-delete': d.id } }) : '',
        ]);
    }

    // ── Shared by me ────────────────────────────────────────────────────────────────────────────
    async function loadSharedBy() {
        state.items = []; state.selected.clear(); state.current = null; state.pack = null;
        ['#xl-docs-folders', '#xl-docs-packcards', '#xl-docs-items'].forEach((s) => { $(s).innerHTML = ''; });
        renderCrumbs([]);
        renderContext();
        $('#xl-docs-more').hidden = true;
        const data = await api('GET', cfg.urls.sharesMine);
        const shares = data.shares || [];
        const box = $('#xl-docs-sharedby');
        box.hidden = false;
        $('#xl-docs-empty').hidden = true;
        const icon = { DOCUMENT: 'la-file-alt', FOLDER: 'la-folder', GROUP: 'la-box' };
        const link = { DOCUMENT: 'doc', FOLDER: 'folder', GROUP: 'pack' };
        box.innerHTML = shares.length
            ? '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' + esc(F.target) + '</th><th>' + esc(F.grantee_type) + '</th><th>' + esc(F.level)
                + '</th><th>' + esc(F.until) + '</th><th class="w-1"></th></tr></thead><tbody>'
                + shares.map((s) => '<tr><td><a href="#' + link[s.target.type] + '=' + s.target.id + '"><i class="la ' + icon[s.target.type] + ' me-1" aria-hidden="true"></i>' + esc(s.target.name) + '</a></td>'
                    + '<td>' + esc(s.grantee) + '</td><td>' + levelBadge(s.level) + '</td><td>' + (s.until ? esc(fmtDate(s.until)) + (s.lapsed ? ' <span class="badge bg-secondary-lt">' + esc(T.lapsed) + '</span>' : '') : '—') + '</td>'
                    + '<td>' + XL.rowActions([rowAction('revoke', { attrs: { 'data-revoke': s.id, 'data-name': s.grantee } })]) + '</td></tr>').join('')
                + '</tbody></table></div>'
            : '<div class="xl-docs-empty"><i class="la la-paper-plane" aria-hidden="true"></i><div>' + esc(T.by_me_empty) + '</div></div>';
        markActive();
    }

    // ── selection ───────────────────────────────────────────────────────────────────────────────
    function renderSelection() {
        const n = state.selected.size;
        $('#xl-docs-selbar').hidden = n === 0;
        $('#xl-docs-selcount').textContent = tr(T.selected, { count: n });
        $$('.xl-docs-item').forEach((el) => {
            const on = state.selected.has(Number(el.dataset.id));
            el.classList.toggle('is-selected', on);
            const box = el.querySelector('[data-check]');
            if (box) box.setAttribute('aria-checked', String(on));
        });
    }

    function select(id, mode) {
        const ids = state.items.map((d) => d.id);
        if (mode === 'range' && state.anchor !== null) {
            const [a, b] = [ids.indexOf(state.anchor), ids.indexOf(id)].sort((x, y) => x - y);
            ids.slice(a, b + 1).forEach((x) => state.selected.add(x));
        } else if (mode === 'toggle') {
            state.selected.has(id) ? state.selected.delete(id) : state.selected.add(id);
            state.anchor = id;
        } else {
            state.selected.clear();
            state.selected.add(id);
            state.anchor = id;
        }
        renderSelection();
    }

    const selectedIds = () => Array.from(state.selected);
    const selectedItems = () => state.items.filter((d) => state.selected.has(d.id));

    // ── navigation (hash keeps the place on reload) ─────────────────────────────────────────────
    function go(view, id) {
        const hash = view === 'folder' ? '#folder=' + id : view === 'pack' ? '#pack=' + id : '#view=' + view;
        if (window.location.hash !== hash) window.location.hash = hash; else fromHash();
    }

    function fromHash() {
        const m = /^#(folder|pack|view|doc)=(\w+)$/.exec(window.location.hash || '');
        const nav = document.getElementById('xl-docs-nav');
        if (nav && window.bootstrap && nav.classList.contains('show')) window.bootstrap.Offcanvas.getOrCreateInstance(nav).hide();
        if (m && m[1] === 'doc') { // a notification's link: open the file's details over the current list
            if (!state.items.length) { state.view = 'all'; loadItems(false).catch(() => {}); }
            api('GET', docUrl(m[2]) + '/info').then((data) => { upsertItem(data.item); openDetails(data.item.id); }).catch(() => {});
            return;
        }
        state.folderId = null; state.packId = null;
        if (m && m[1] === 'folder') { state.view = 'folder'; state.folderId = Number(m[2]); }
        else if (m && m[1] === 'pack') { state.view = 'pack'; state.packId = Number(m[2]); }
        else state.view = m ? m[2] : 'all';
        if (state.view === 'folder') { // open the branch down to the folder
            for (let f = folderById(state.folderId); f && f.parent_id; f = folderById(f.parent_id)) state.open.add(f.parent_id);
            renderTree();
        }
        loadItems(false).catch(() => {});
    }

    function upsertItem(item) {
        const i = state.items.findIndex((d) => d.id === item.id);
        if (i >= 0) state.items[i] = item; else state.items.unshift(item);
    }

    // ── details drawer ──────────────────────────────────────────────────────────────────────────
    function setField(form, name, value) {
        const el = form.elements[name];
        if (!el) return;
        if (el._flatpickr) { value ? el._flatpickr.setDate(value, false) : el._flatpickr.clear(); } else { el.value = value || ''; }
    }

    function openDetails(id) {
        const d = state.items.find((x) => x.id === Number(id));
        if (!d) return;
        const form = document.getElementById('xl-docs-detail-form');
        $('#xl-docs-details-title').textContent = d.name;
        const preview = $('#xl-docs-preview');
        if (d.is_image && d.view_url) preview.innerHTML = '<img src="' + esc(d.view_url) + '" alt="' + esc(d.name) + '">';
        else if (d.ext === 'pdf' && d.view_url) preview.innerHTML = '<iframe src="' + esc(d.view_url) + '" title="' + esc(d.name) + '"></iframe>';
        else if (/^video\//.test(d.mime || '') && d.view_url) preview.innerHTML = '<video src="' + esc(d.view_url) + '" controls preload="metadata"' + (d.download_url ? '' : ' controlslist="nodownload"') + '></video>';
        else if (/^audio\//.test(d.mime || '') && d.view_url) preview.innerHTML = '<audio src="' + esc(d.view_url) + '" controls preload="metadata"' + (d.download_url ? '' : ' controlslist="nodownload"') + '></audio>';
        else if (d.kind === 'INFORMATION') preview.innerHTML = '<div class="xl-docs-info">' + (d.info || '') + '</div>';   // sanitised by DocsService::card()
        else preview.innerHTML = '<div class="xl-docs-nopreview">' + thumb(d) + '<div>' + esc(T.no_preview) + '</div></div>';
        const open = $('#xl-docs-open');
        const dl = $('#xl-docs-download');
        open.hidden = !d.view_url; open.href = d.view_url || '#';
        dl.hidden = !d.download_url; dl.href = d.download_url || '#';
        $('#xl-docs-share-doc').hidden = !d.can_manage;
        $('#xl-docs-share-doc').dataset.id = d.id;
        const badge = $('#xl-docs-d-level');
        badge.innerHTML = d.level && d.level !== 'MANAGE' ? esc(T.levels[d.level] || d.level) : '';
        badge.hidden = !badge.innerHTML;
        form.elements.id.value = d.id;
        ['title', 'doc_type', 'reference_no', 'issuer', 'description'].forEach((k) => setField(form, k, k === 'title' ? d.name : d[k]));
        setField(form, 'issue_date', d.issue_date);
        setField(form, 'expiry_date', d.expiry_date);
        Array.from(form.elements).forEach((el) => { if (el.name !== 'id') el.disabled = !d.can_edit; });
        $('#xl-docs-d-save').hidden = !d.can_edit;
        $('#xl-docs-d-delete').hidden = !d.can_manage;
        $('#xl-docs-d-meta').innerHTML = [d.owner_name ? esc(F.owner) + ': ' + esc(d.owner_name) : '', d.size ? esc(F.size) + ': ' + esc(human(d.size)) : '',
            esc(F.added) + ': ' + esc(fmtDate(d.created_at)), expiryBadge(d)].filter(Boolean).join(' · ');
        window.bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('xl-docs-details')).show();
    }

    const human = (bytes) => (bytes > 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB');

    // ── dialogs ─────────────────────────────────────────────────────────────────────────────────
    const modal = (id) => window.bootstrap.Modal.getOrCreateInstance(document.getElementById(id));

    /** Folder options, indented; `allow(f)` decides which can be picked. */
    function folderOptions(select, opts) {
        const list = [];
        const walk = (parentId, depth) => childrenOf(parentId).forEach((f) => {
            const allowed = opts.allow(f) && !(opts.exclude && (f.id === opts.exclude || isInside(f.id, opts.exclude)));
            list.push('<option value="' + f.id + '"' + (allowed ? '' : ' disabled') + (opts.selected === f.id ? ' selected' : '') + '>' + '  '.repeat(depth) + esc(f.name) + '</option>');
            walk(f.id, depth + 1);
        });
        walk(null, 0);
        select.innerHTML = '<option value="">' + esc(opts.blank) + '</option>' + list.join('');
    }

    function openFolderDialog(mode, folder) {
        const form = document.getElementById('xl-docs-folder-form');
        form.reset();
        form.elements.id.value = mode === 'rename' ? folder.id : '';
        form.elements.parent_id.value = mode === 'sub' ? folder.id : (mode === 'new' && state.current && state.current.can_manage ? state.current.id : '');
        form.elements.name.value = mode === 'rename' ? folder.name : '';
        form.elements.colour.value = mode === 'rename' ? folder.colour || '' : '';
        $('#xl-docs-f-kind-wrap').hidden = mode !== 'new' || !!form.elements.parent_id.value || !cfg.canCompany;
        $('#xl-docs-folder-title').textContent = mode === 'rename' ? T.js.rename : mode === 'sub' ? T.js.subfolder : T.new_folder;
        modal('xl-docs-folder').show();
        setTimeout(() => form.elements.name.focus(), 300);
    }

    let moving = null; // { type: 'docs', ids } or { type: 'folder', id }
    function openMoveDialog(what) {
        moving = what;
        const select = $('#xl-docs-m-target');
        if (what.type === 'folder') {
            const f = folderById(what.id);
            folderOptions(select, { blank: T.top_level, allow: (x) => x.can_manage && x.kind === f.kind && x.shared === f.shared, exclude: f.id, selected: f.parent_id });
        } else {
            folderOptions(select, { blank: T.unfiled_target, allow: (x) => x.can_file, selected: state.folderId });
        }
        modal('xl-docs-move').show();
    }

    async function moveDocs(ids, folderId) {
        const data = await api('POST', cfg.urls.move, { ids, folder_id: folderId });
        notify(tr(T.js.moved, { count: (data.data || {}).moved || ids.length }), 'success');
        await Promise.all([loadTree(), loadItems(false)]);
    }

    async function moveFolder(id, parentId) {
        await api('PUT', folderUrl(id, '/move'), { parent_id: parentId });
        notify(T.js.folder_saved, 'success');
        if (parentId) state.open.add(parentId);
        await Promise.all([loadTree(), loadItems(false)]);
    }

    async function deleteDocs(ids) {
        if (!window.confirm(tr(T.js.confirm_delete_files, { count: ids.length }))) return;
        let done = 0;
        for (const id of ids) {
            try { await api('DELETE', docUrl(id)); done++; } catch (e) { /* message shown */ }
        }
        if (done) notify(tr(T.js.deleted, { count: done }), 'success');
        const drawer = document.getElementById('xl-docs-details');
        if (drawer.classList.contains('show')) window.bootstrap.Offcanvas.getOrCreateInstance(drawer).hide();
        await Promise.all([loadTree(), loadItems(false)]);
    }

    function zip(ids) {
        const form = document.getElementById('xl-docs-zip-form');
        $$('input[name="ids[]"]', form).forEach((el) => el.remove());
        ids.forEach((id) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = id; form.appendChild(i); });
        form.submit();
    }

    function openPackDialog() {
        const select = $('#xl-docs-p-group');
        select.innerHTML = '<option value="">' + esc(T.new_pack) + '</option>' + state.packs.filter((p) => p.own !== false).map((p) => '<option value="' + p.id + '">' + esc(p.name) + '</option>').join('');
        $('#xl-docs-p-name').value = '';
        $('#xl-docs-p-name-wrap').hidden = false;
        modal('xl-docs-pack').show();
    }

    // ── share dialog (DEC-225) ──────────────────────────────────────────────────────────────────
    let sharing = null; // { type, ids, choices }
    const shareForm = document.getElementById('xl-docs-share-form');
    const peopleSelect = document.getElementById('xl-docs-s-people');
    const fillSelect = (select, map) => { select.innerHTML = Object.entries(map || {}).map(([code, name]) => '<option value="' + esc(code) + '">' + esc(name) + ' (' + esc(code) + ')</option>').join(''); };

    function showGrantee() {
        const type = $('#xl-docs-s-type').value;
        $$('[data-grantee]', shareForm).forEach((el) => { el.hidden = el.dataset.grantee !== type; });
    }

    function fillScopeCodes() {
        fillSelect($('#xl-docs-s-scope-code'), ((sharing && sharing.choices && sharing.choices.scopes) || {})[$('#xl-docs-s-scope-type').value]);
    }

    function renderShares(shares) {
        const box = $('#xl-docs-s-current');
        box.innerHTML = shares.length
            ? '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><tbody>' + shares.map((s) => '<tr><td>' + esc(s.grantee) + '</td><td>' + levelBadge(s.level) + '</td><td class="text-body-secondary small">'
                + (s.until ? esc(F.until) + ' ' + esc(fmtDate(s.until)) + (s.lapsed ? ' · ' + esc(T.lapsed) : '') : '') + '</td><td class="w-1">'
                + XL.rowActions([rowAction('revoke', { attrs: { 'data-revoke': s.id, 'data-name': s.grantee } })]) + '</td></tr>').join('') + '</tbody></table></div>'
            : '<div class="text-body-secondary small">' + esc(T.no_shares) + '</div>';
    }

    async function openShare(type, ids, name) {
        if (!ids.length) return;
        const data = await api('GET', cfg.urls.shares + '?' + new URLSearchParams({ type, id: String(ids[0]) }).toString());
        sharing = { type, ids, choices: (data.data || {}).choices || {} };
        shareForm.reset();
        if (window.jQuery) window.jQuery(peopleSelect).val(null).trigger('change'); else peopleSelect.value = '';
        const untilInput = document.getElementById('xl-docs-s-until');
        if (untilInput && untilInput._flatpickr) untilInput._flatpickr.clear();
        fillSelect($('#xl-docs-s-desig'), sharing.choices.designations);
        fillSelect($('#xl-docs-s-dept'), sharing.choices.departments);
        fillScopeCodes();
        $('#xl-docs-s-level').value = 'DOWNLOAD';
        showGrantee();
        $('#xl-docs-share-title').textContent = ids.length > 1 ? tr(T.share_many, { count: ids.length }) : tr(T.share_title, { name: name || ((data.data || {}).target || {}).name || '' });
        $('#xl-docs-s-current-wrap').hidden = ids.length > 1;
        renderShares((data.data || {}).shares || []);
        modal('xl-docs-share').show();
    }

    async function refreshShares() {
        if (!sharing || sharing.ids.length !== 1) return;
        const data = await api('GET', cfg.urls.shares + '?' + new URLSearchParams({ type: sharing.type, id: String(sharing.ids[0]) }).toString());
        renderShares((data.data || {}).shares || []);
    }

    $('#xl-docs-s-type').addEventListener('change', showGrantee);
    $('#xl-docs-s-scope-type').addEventListener('change', fillScopeCodes);
    shareForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!sharing) return;
        const type = $('#xl-docs-s-type').value;
        const body = { type: sharing.type, grantee_type: type, level: $('#xl-docs-s-level').value, until: (document.getElementById('xl-docs-s-until') || {}).value || null,
            message: $('#xl-docs-s-message').value || null };
        if (type === 'USER') body.user_ids = Array.from(peopleSelect.selectedOptions).map((o) => Number(o.value));
        if (type === 'DESIGNATION') body.code = $('#xl-docs-s-desig').value;
        if (type === 'DEPARTMENT') body.code = $('#xl-docs-s-dept').value;
        if (type === 'SCOPE') { body.scope_type = $('#xl-docs-s-scope-type').value; body.code = $('#xl-docs-s-scope-code').value; }
        let added = 0;
        let updated = 0;
        for (const id of sharing.ids) {
            try {
                const data = await api('POST', cfg.urls.shares, Object.assign({ id }, body));
                added += (data.data || {}).added || 0;
                updated += (data.data || {}).updated || 0;
            } catch (err) { /* message shown */ }
        }
        if (added || updated) notify(tr(T.js.shared, { added, updated }), 'success');
        if (window.jQuery) window.jQuery(peopleSelect).val(null).trigger('change');
        if (sharing.ids.length === 1) refreshShares().catch(() => {}); else modal('xl-docs-share').hide();
    });

    function revokeShare(id, name, after) {
        if (!window.confirm(tr(T.js.confirm_revoke, { name }))) return;
        api('DELETE', cfg.urls.shares + '/' + id).then(() => { notify(T.js.share_revoked, 'success'); return after(); }).catch(() => {});
    }
    document.getElementById('xl-docs-share').addEventListener('click', (e) => {
        const btn = e.target.closest('[data-revoke]');
        if (btn) revokeShare(btn.dataset.revoke, btn.dataset.name, refreshShares);
    });

    // ── upload ──────────────────────────────────────────────────────────────────────────────────
    function openUpload(files) {
        if (!cfg.canUpload) return;
        folderOptions($('#xl-docs-u-folder'), { blank: T.unfiled_target, allow: (x) => x.can_file, selected: state.view === 'folder' && state.current && state.current.can_file ? state.folderId : null });
        modal('xl-docs-upload').show();
        if (files && files.length) {
            const input = document.getElementById('xl-docs-u-file');
            try {
                const dt = new DataTransfer();
                Array.from(files).forEach((f) => dt.items.add(f));
                input.files = dt.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) { /* older browsers: the user picks the files again */ }
        }
    }

    function uploadFields() {
        const input = document.getElementById('xl-docs-u-file');
        const fields = { collection: 'docs' };
        const folder = $('#xl-docs-u-folder').value;
        const type = $('#xl-docs-u-type').value.trim();
        const expiry = (document.getElementById('xl-docs-u-expiry') || {}).value || '';
        const ref = $('#xl-docs-u-ref').value.trim();
        if (folder) fields.folder_id = folder;
        if (type) fields.doc_type = type;
        if (expiry) fields.expiry_date = expiry;
        if (ref) fields.reference_no = ref;
        input.dataset.xlUploadFields = JSON.stringify(fields);
    }

    // ── drag and drop ───────────────────────────────────────────────────────────────────────────
    function dragPayload(e) {
        try { return JSON.parse(e.dataTransfer.getData(DRAG_TYPE) || 'null'); } catch (err) { return null; }
    }
    const hasFiles = (e) => Array.from((e.dataTransfer && e.dataTransfer.types) || []).includes('Files');
    const isInternal = (e) => Array.from((e.dataTransfer && e.dataTransfer.types) || []).includes(DRAG_TYPE);

    root.addEventListener('dragstart', (e) => {
        const folder = e.target.closest && e.target.closest('[data-drag-folder]');
        const item = e.target.closest && e.target.closest('.xl-docs-item');
        if (folder) {
            e.dataTransfer.setData(DRAG_TYPE, JSON.stringify({ type: 'folder', id: Number(folder.dataset.dragFolder) }));
        } else if (item) {
            const id = Number(item.dataset.id);
            if (!state.selected.has(id)) select(id, 'single');
            e.dataTransfer.setData(DRAG_TYPE, JSON.stringify({ type: 'docs', ids: selectedIds() }));
        } else {
            return;
        }
        e.dataTransfer.effectAllowed = 'move';
    });

    root.addEventListener('dragover', (e) => {
        const target = e.target.closest && e.target.closest('[data-drop-folder], [data-view="unfiled"]');
        if (isInternal(e) && target) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; $$('.is-drop').forEach((x) => x !== target && x.classList.remove('is-drop')); target.classList.add('is-drop'); return; }
        if (hasFiles(e) && cfg.canUpload && !e.target.closest('.modal')) { e.preventDefault(); $('#xl-docs-dropmask').hidden = false; }
    });
    root.addEventListener('dragleave', (e) => {
        if (!root.contains(e.relatedTarget)) { $$('.is-drop').forEach((x) => x.classList.remove('is-drop')); const mask = $('#xl-docs-dropmask'); if (mask) mask.hidden = true; }
    });
    root.addEventListener('drop', (e) => {
        $$('.is-drop').forEach((x) => x.classList.remove('is-drop'));
        const mask = $('#xl-docs-dropmask');
        if (mask) mask.hidden = true;
        if (e.target.closest('.modal')) return; // the drop-zone in the dialog handles its own drops
        if (hasFiles(e) && !isInternal(e)) { e.preventDefault(); openUpload(e.dataTransfer.files); return; }
        const payload = dragPayload(e);
        const target = e.target.closest && e.target.closest('[data-drop-folder], [data-view="unfiled"]');
        if (!payload || !target) return;
        e.preventDefault();
        const folderId = target.dataset.view === 'unfiled' ? null : Number(target.dataset.dropFolder);
        if (payload.type === 'docs') moveDocs(payload.ids, folderId).catch(() => {});
        else if (payload.type === 'folder' && payload.id !== folderId) moveFolder(payload.id, folderId).catch(() => {});
    });

    // ── clicks and keys ─────────────────────────────────────────────────────────────────────────
    root.addEventListener('click', (e) => {
        const t = e.target;
        if (t.closest('.modal')) return; // dialogs handle their own clicks
        const toggle = t.closest('[data-toggle]');
        if (toggle) { const id = Number(toggle.dataset.toggle); state.open.has(id) ? state.open.delete(id) : state.open.add(id); store.set('open', Array.from(state.open)); renderTree(); return; }
        const openFolder = t.closest('[data-open-folder]');
        if (openFolder) { go('folder', Number(openFolder.dataset.openFolder)); return; }
        const openPack = t.closest('[data-open-pack]');
        if (openPack) { go('pack', Number(openPack.dataset.openPack)); return; }
        const view = t.closest('[data-view]');
        if (view) { go(view.dataset.view); return; }
        const folderAct = t.closest('[data-folder-act]');
        if (folderAct) { folderAction(folderAct.dataset.folderAct, folderById(folderAct.dataset.id)); return; }
        const shareTarget = t.closest('[data-share-target]');
        if (shareTarget) { openShare(shareTarget.dataset.shareTarget, [Number(shareTarget.dataset.id)]).catch(() => {}); return; }
        const revoke = t.closest('[data-revoke]');
        if (revoke) { revokeShare(revoke.dataset.revoke, revoke.dataset.name, () => Promise.all([loadTree(), loadItems(false)])); return; }
        const layout = t.closest('[data-layout]');
        if (layout) { state.layout = layout.dataset.layout; store.set('layout', state.layout); renderItems(); return; }
        const check = t.closest('[data-check]');
        if (check) { select(Number(check.dataset.check), e.shiftKey ? 'range' : 'toggle'); return; }
        const details = t.closest('[data-details]');
        if (details) { openDetails(details.dataset.details); return; }
        const del = t.closest('[data-delete]');
        if (del) { deleteDocs([Number(del.dataset.delete)]).catch(() => {}); return; }
        if (t.closest('a[href], .xl-row-action')) return;
        const item = t.closest('.xl-docs-item');
        if (item) {
            const id = Number(item.dataset.id);
            if (e.ctrlKey || e.metaKey) select(id, 'toggle');
            else if (e.shiftKey) select(id, 'range');
            else if (state.selected.size > 1) select(id, 'single');
            else { select(id, 'single'); openDetails(id); }
            return;
        }
        const act = t.closest('[data-docs-act]');
        if (act) pageAction(act.dataset.docsAct);
    });

    $('#xl-docs-share-doc').addEventListener('click', (e) => {
        const d = state.items.find((x) => x.id === Number(e.currentTarget.dataset.id));
        if (d) openShare('DOCUMENT', [d.id], d.name).catch(() => {});
    });

    root.addEventListener('dblclick', (e) => {
        const item = e.target.closest('.xl-docs-item');
        if (item) { const d = state.items.find((x) => x.id === Number(item.dataset.id)); if (d && d.view_url) window.open(d.view_url, '_blank', 'noopener'); }
    });

    root.addEventListener('keydown', (e) => {
        if (e.target.closest('input, textarea, select, .modal, .offcanvas-end')) return;
        const items = $$('.xl-docs-item');
        const current = e.target.closest('.xl-docs-item');
        const index = current ? items.indexOf(current) : -1;
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a' && items.length) { e.preventDefault(); state.items.forEach((d) => state.selected.add(d.id)); renderSelection(); return; }
        if (e.key === 'Escape') { state.selected.clear(); renderSelection(); return; }
        if (e.key === 'Delete' && state.selected.size) { deleteDocs(selectedIds()).catch(() => {}); return; }
        if (!current) return;
        const id = Number(current.dataset.id);
        if (e.key === 'Enter' || e.key === 'F2') { e.preventDefault(); openDetails(id); if (e.key === 'F2') setTimeout(() => $('#xl-docs-d-title').focus(), 300); return; }
        if (e.key === ' ') { e.preventDefault(); select(id, 'toggle'); return; }
        const step = { ArrowRight: 1, ArrowDown: state.layout === 'list' ? 1 : columns(), ArrowLeft: -1, ArrowUp: state.layout === 'list' ? -1 : -columns() }[e.key];
        if (step) { e.preventDefault(); const next = items[Math.min(items.length - 1, Math.max(0, index + step))]; if (next) next.focus(); }
    });

    function columns() {
        const cards = $$('.xl-docs-card');
        if (cards.length < 2) return 1;
        const top = cards[0].offsetTop;
        const n = cards.findIndex((c) => c.offsetTop !== top);
        return n === -1 ? cards.length : n;
    }

    function folderAction(action, folder) {
        if (!folder) return;
        if (action === 'sub' || action === 'rename') openFolderDialog(action, folder);
        else if (action === 'move') openMoveDialog({ type: 'folder', id: folder.id });
        else if (action === 'share') openShare('FOLDER', [folder.id], folder.name).catch(() => {});
        else if (action === 'delete' && window.confirm(tr(T.js.confirm_delete_folder, { name: folder.name }))) {
            api('DELETE', folderUrl(folder.id)).then(() => {
                notify(T.js.folder_deleted, 'success');
                if (state.view === 'folder' && state.folderId === folder.id) go(folder.parent_id ? 'folder' : 'all', folder.parent_id);
                return loadTree();
            }).catch(() => {});
        }
    }

    function pageAction(action) {
        const ids = selectedIds();
        if (action === 'new-folder') openFolderDialog('new');
        else if (action === 'upload') openUpload();
        else if (action === 'select-all') { state.items.forEach((d) => state.selected.add(d.id)); renderSelection(); }
        else if (action === 'clear') { state.selected.clear(); renderSelection(); }
        else if (action === 'move' && ids.length) openMoveDialog({ type: 'docs', ids });
        else if (action === 'pack' && ids.length) openPackDialog();
        else if (action === 'share' && ids.length) {
            const own = selectedItems().filter((d) => d.can_manage);
            if (own.length) openShare('DOCUMENT', own.map((d) => d.id), own.length === 1 ? own[0].name : '').catch(() => {});
        }
        else if (action === 'zip' && ids.length) zip(ids);
        else if (action === 'delete' && ids.length) deleteDocs(ids).catch(() => {});
    }

    // ── forms ───────────────────────────────────────────────────────────────────────────────────
    document.getElementById('xl-docs-folder-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const form = e.target;
        const id = form.elements.id.value;
        const body = { name: form.elements.name.value, colour: form.elements.colour.value || null };
        let call;
        if (id) call = api('PUT', folderUrl(id), body);
        else {
            body.parent_id = form.elements.parent_id.value ? Number(form.elements.parent_id.value) : null;
            body.kind = form.elements.kind.value || 'PERSONAL';
            call = api('POST', cfg.urls.folders, body);
            if (body.parent_id) state.open.add(body.parent_id);
        }
        call.then(() => { modal('xl-docs-folder').hide(); notify(T.js.folder_saved, 'success'); return Promise.all([loadTree(), loadItems(false)]); }).catch(() => {});
    });

    document.getElementById('xl-docs-move-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const value = $('#xl-docs-m-target').value;
        const target = value ? Number(value) : null;
        const what = moving;
        modal('xl-docs-move').hide();
        if (!what) return;
        (what.type === 'folder' ? moveFolder(what.id, target) : moveDocs(what.ids, target)).catch(() => {});
    });

    $('#xl-docs-p-group').addEventListener('change', (e) => { $('#xl-docs-p-name-wrap').hidden = !!e.target.value; });
    document.getElementById('xl-docs-pack-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const group = $('#xl-docs-p-group').value;
        const body = { ids: selectedIds(), group_id: group ? Number(group) : null, name: $('#xl-docs-p-name').value || null };
        api('POST', cfg.urls.pack, body).then((data) => {
            modal('xl-docs-pack').hide();
            notify(tr(T.js.packed, { count: (data.data || {}).added || body.ids.length }), 'success');
            return loadTree();
        }).catch(() => {});
    });

    document.getElementById('xl-docs-detail-form').addEventListener('submit', (e) => {
        e.preventDefault();
        const form = e.target;
        const body = {};
        ['title', 'doc_type', 'reference_no', 'issuer', 'issue_date', 'expiry_date', 'description'].forEach((k) => { body[k] = form.elements[k].value; });
        api('PUT', docUrl(form.elements.id.value), body).then((data) => {
            notify(T.js.saved, 'success');
            const i = state.items.findIndex((d) => d.id === Number(form.elements.id.value));
            if (i >= 0 && data.data) { state.items[i] = Object.assign({}, state.items[i], data.data, { download_url: state.items[i].download_url }); renderItems(); }
            $('#xl-docs-details-title').textContent = body.title;
            return loadTree();
        }).catch(() => {});
    });
    $('#xl-docs-d-delete').addEventListener('click', () => deleteDocs([Number(document.getElementById('xl-docs-detail-form').elements.id.value)]).catch(() => {}));

    // upload dialog: the dialog's fields ride along with every file; refresh when the batch is done
    const uploadModal = document.getElementById('xl-docs-upload');
    if (uploadModal) {
        uploadModal.addEventListener('click', (e) => { if (e.target.closest('.xl-dropzone-send')) uploadFields(); }, true);
        uploadModal.addEventListener('xl:uploaded', (e) => {
            loadTree().then(() => loadItems(false)).catch(() => {});
            if (!e.detail || !e.detail.failed) setTimeout(() => modal('xl-docs-upload').hide(), 900);
        });
    }

    // filters
    let typing = null;
    $('#xl-docs-q').addEventListener('input', (e) => { clearTimeout(typing); typing = setTimeout(() => { state.q = e.target.value.trim(); loadItems(false).catch(() => {}); }, 300); });
    $('#xl-docs-type').addEventListener('change', (e) => { state.docType = e.target.value; loadItems(false).catch(() => {}); });
    $('#xl-docs-sort').addEventListener('change', (e) => { state.sort = e.target.value; loadItems(false).catch(() => {}); });
    $('#xl-docs-more').addEventListener('click', () => { state.page++; loadItems(true).catch(() => {}); });

    window.addEventListener('hashchange', fromHash);
    loadTree().then(fromHash).catch(() => {});
})();
