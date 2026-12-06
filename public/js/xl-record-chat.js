/*
 * DEC-319 / DEC-357: floating chat of the sales record pages (enquiry, OTF, quotation, booking), laid out like WhatsApp.
 * Markup: resources/views/admin/partials/record-chat.blade.php (bubble + window shell); the window body comes from
 * sales.chat.panel (resources/views/admin/sales/chat/_panel.blade.php).
 * - The bubble and the window are draggable (pointer events); positions and the last tab are remembered (localStorage).
 * - Forms marked data-rchat-form are posted with fetch (JSON answers) and the body is reloaded.
 * - The Chat composer sends plain text to WhatsApp; a text with an @mention, the Team-note switch or a closed window
 *   makes it a team note on the WhatsApp chat (WA_CHAT) — mentions never reach the customer (DEC-357).
 * - Typing @ opens a picker of the record's team (upline, downline, owners); the name shows in the text and
 *   @username is what is sent (ChatService notifies the mentioned user).
 * - While the window is open, new WhatsApp messages are polled every few seconds; while it is closed the bubble's unread
 *   count is refreshed every 45 s (paused when the browser tab is hidden).
 */
(function () {
    'use strict';

    const root = document.querySelector('[data-xl-rchat]');
    if (!root) {
        return;
    }

    const bubble = root.querySelector('[data-rchat-toggle]');
    const win = root.querySelector('[data-rchat-window]');
    const head = root.querySelector('[data-rchat-drag]');
    const body = root.querySelector('[data-rchat-body]');
    const title = root.querySelector('[data-rchat-title]');
    const sub = root.querySelector('[data-rchat-sub]');
    const avatar = root.querySelector('[data-rchat-avatar]');
    const url = root.dataset.url;
    const unreadUrl = root.dataset.unreadUrl;
    const seenUrl = root.dataset.seenUrl;   // DEC-360: this user's read marker per tab
    const POLL_MS = 6000;
    const UNREAD_MS = 45000;
    let loaded = false;
    let pollTimer = null;
    let tab = store('xl-rchat-tab') || 'whatsapp';
    let team = [];

    /** localStorage that never throws (private windows, blocked storage). */
    function store(key, value) {
        try {
            if (value === undefined) {
                return window.localStorage.getItem(key);
            }
            window.localStorage.setItem(key, value);
        } catch (e) {
            /* storage unavailable: positions are simply not remembered */
        }
        return null;
    }

    /** Keep an element fully inside the viewport. */
    function clamp(el, left, top) {
        const w = el.offsetWidth || 56;
        const h = el.offsetHeight || 56;
        const maxL = Math.max(0, window.innerWidth - w - 4);
        const maxT = Math.max(0, window.innerHeight - h - 4);
        el.style.left = Math.min(Math.max(4, left), maxL) + 'px';
        el.style.top = Math.min(Math.max(4, top), maxT) + 'px';
        el.style.right = 'auto';
        el.style.bottom = 'auto';
    }

    function restore(el, key) {
        const saved = store(key);
        if (!saved) {
            return;
        }
        try {
            const pos = JSON.parse(saved);
            if (typeof pos.left === 'number' && typeof pos.top === 'number') {
                clamp(el, pos.left, pos.top);
            }
        } catch (e) {
            /* ignore a damaged value */
        }
    }

    /** Make `el` draggable by `handle`; `onClick` runs when the pointer did not move. Positions are saved under `key`. */
    function draggable(el, handle, key, onClick) {
        let start = null;
        handle.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || e.target.closest('button.btn-close, a, input, select, textarea')) {
                return;
            }
            const rect = el.getBoundingClientRect();
            start = { x: e.clientX, y: e.clientY, left: rect.left, top: rect.top, moved: false };
            handle.setPointerCapture(e.pointerId);
        });
        handle.addEventListener('pointermove', (e) => {
            if (!start) {
                return;
            }
            const dx = e.clientX - start.x;
            const dy = e.clientY - start.y;
            if (!start.moved && Math.abs(dx) + Math.abs(dy) < 5) {
                return;
            }
            start.moved = true;
            el.classList.add('is-dragging');
            clamp(el, start.left + dx, start.top + dy);
        });
        const end = (e) => {
            if (!start) {
                return;
            }
            const moved = start.moved;
            start = null;
            el.classList.remove('is-dragging');
            if (handle.hasPointerCapture(e.pointerId)) {
                handle.releasePointerCapture(e.pointerId);
            }
            if (moved) {
                const rect = el.getBoundingClientRect();
                store(key, JSON.stringify({ left: rect.left, top: rect.top }));
            } else if (onClick) {
                onClick();
            }
        };
        handle.addEventListener('pointerup', end);
        handle.addEventListener('pointercancel', end);
    }

    function isOpen() {
        return !win.classList.contains('d-none');
    }

    function open() {
        win.classList.remove('d-none');
        setBadge(0);   // the window is open: the count shows again on close for anything still unseen (DEC-360)
        bubble.setAttribute('aria-expanded', 'true');
        restore(win, 'xl-rchat-window');
        if (!loaded) {
            load();
        } else {
            startPolling();
            markSeen(tab);
        }
    }

    function close() {
        const wasLoaded = loaded;
        win.classList.add('d-none');
        bubble.setAttribute('aria-expanded', 'false');
        stopPolling();
        hideMentions();
        // DEC-360: what arrived while the user was looking is seen; the other tab's unseen count returns to the bubble
        (wasLoaded ? markSeen(tab) : Promise.resolve()).then(() => pollUnread());
    }

    /** DEC-360: tell the server this user has seen a tab (whatsapp → WA, internal → TEAM). */
    function markSeen(name) {
        if (!seenUrl) {
            return Promise.resolve();
        }
        const data = new FormData();
        data.set('tab', name === 'internal' ? 'TEAM' : 'WA');
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        return fetch(seenUrl, { method: 'POST', body: data, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token } })
            .then(() => {
                if (name === 'internal') {
                    body.querySelector('[data-rchat-tab="internal"] [data-rchat-tab-unread]')?.remove();
                }
            })
            .catch(() => { /* the next open marks it again */ });
    }

    function toggle() {
        if (isOpen()) {
            close();
        } else {
            open();
        }
    }

    /** The bubble's unread badge (0 removes it). */
    function setBadge(n, mentions) {
        let badge = bubble.querySelector('[data-rchat-unread]');
        if (!n) {
            badge?.remove();
            return;
        }
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'xl-rchat-badge';
            badge.setAttribute('data-rchat-unread', '');
            bubble.append(badge);
        }
        // DEC-360: '@' when someone mentioned this user in a note they have not seen
        badge.classList.toggle('xl-rchat-badge-mention', mentions > 0);
        badge.textContent = (mentions > 0 ? '@' : '') + (n > 99 ? '99+' : String(n));
        const hidden = document.createElement('span');
        hidden.className = 'visually-hidden';
        hidden.textContent = mentions > 0 ? ' unseen messages, you are mentioned' : ' unseen messages';
        badge.append(hidden);
    }

    /** DEC-357 (1.127): refresh the bubble's count while the window is closed. */
    function pollUnread() {
        if (!unreadUrl || document.hidden || isOpen()) {
            return;
        }
        fetch(unreadUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .then((json) => {
                if (json && typeof json.unread === 'number' && !isOpen()) {
                    setBadge(json.unread, json.mentions || 0);
                }
            })
            .catch(() => { /* next tick retries */ });
    }

    /** Load (or reload) the window body. */
    function load() {
        stopPolling();
        hideMentions();
        return fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.text() : Promise.reject(r.status)))
            .then((html) => {
                body.innerHTML = html;
                loaded = true;
                const panel = body.querySelector('[data-rchat-panel]');
                if (panel) {
                    title.textContent = panel.dataset.title || 'Chat';
                    sub.textContent = [panel.dataset.subtitle, panel.dataset.window].filter(Boolean).join(' · ');
                    avatar.textContent = panel.dataset.initials || '#';
                    try {
                        team = JSON.parse(panel.dataset.mentions || '[]');
                    } catch (e) {
                        team = [];
                    }
                }
                bind();
                showTab(tab);
                body.querySelectorAll('.xl-rchat-thread').forEach(dayChips);
                startPolling();
            })
            .catch(() => {
                body.innerHTML = '<div class="m-auto small text-danger p-3">The chat could not be loaded. Close and open it again.</div>';
            });
    }

    function showTab(name) {
        if (!body.querySelector('[data-rchat-pane="' + name + '"]')) {
            name = 'whatsapp';
        }
        tab = name;
        store('xl-rchat-tab', name);
        body.querySelectorAll('[data-rchat-tab]').forEach((b) => {
            const on = b.dataset.rchatTab === name;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        body.querySelectorAll('[data-rchat-pane]').forEach((p) => p.classList.toggle('d-none', p.dataset.rchatPane !== name));
        hideMentions();
        scrollDown(name);
        if (isOpen()) {
            markSeen(name);
        }
    }

    function scrollDown(name) {
        body.querySelectorAll('[data-rchat-pane="' + name + '"] .xl-rchat-thread').forEach((t) => { t.scrollTop = t.scrollHeight; });
    }

    function showError(message) {
        const box = body.querySelector('[data-rchat-error]');
        if (box) {
            box.textContent = message || '';
        }
    }

    // ── date chips (Today / Yesterday / date), as WhatsApp ─────────────────────────────────────────

    function dayLabel(day) {
        const d = new Date(day + 'T00:00:00');
        if (Number.isNaN(d.getTime())) {
            return day;
        }
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const diff = Math.round((today - d) / 86400000);
        if (diff === 0) {
            return 'Today';
        }
        if (diff === 1) {
            return 'Yesterday';
        }
        return window.XL && typeof window.XL.formatDate === 'function' ? window.XL.formatDate(day, false) : day;
    }

    function dayChips(thread) {
        thread.querySelectorAll(':scope > .xl-rchat-day').forEach((c) => c.remove());
        let last = null;
        thread.querySelectorAll(':scope > [data-day]').forEach((el) => {
            const day = el.dataset.day;
            if (day && day !== last) {
                const chip = document.createElement('div');
                chip.className = 'xl-rchat-day';
                chip.textContent = dayLabel(day);
                el.before(chip);
                last = day;
            }
        });
    }

    // ── templates (text bubble, variables, header file) ─────────────────────────────────────────────

    function readJson(text, fallback) {
        try {
            return JSON.parse(text || '');
        } catch (e) {
            return fallback;
        }
    }

    /** One template's text and an input per variable (names as the inbox form: values[body:1]); its file when it has a media header. */
    function renderTemplate(box) {
        const pick = box.querySelector('[data-rchat-tpl]');
        const textBox = box.querySelector('[data-rchat-tpl-text]');
        const vars = box.querySelector('[data-rchat-tpl-vars]');
        const fileRow = box.querySelector('[data-rchat-tpl-file]');
        const list = readJson(box.dataset.rchatTemplates, []);
        const t = list.find((x) => String(x.code) === String(pick.value));
        textBox.textContent = t ? (t.body || '') : 'No approved template on this number yet.';
        vars.innerHTML = '';
        (t ? t.variables : []).forEach((v, i) => {
            const id = pick.id + 'Var' + i;
            const col = document.createElement('div');
            col.className = 'col-6';
            const label = document.createElement('label');
            label.className = 'form-label small mb-0';
            label.setAttribute('for', id);
            label.textContent = v.label || v.key;
            const input = document.createElement('input');
            input.type = 'text';
            input.id = id;
            input.className = 'form-control form-control-sm';
            input.name = 'values[' + String(v.key).replace('.', ':') + ']';
            input.placeholder = v.example || '';
            input.required = true;
            col.append(label, input);
            vars.append(col);
        });
        if (fileRow) {
            const media = t && ['IMAGE', 'VIDEO', 'DOCUMENT'].includes(t.header_type);
            fileRow.classList.toggle('d-none', !media);
            fileRow.querySelectorAll('input[type="file"]').forEach((f) => { f.required = !!media; f.disabled = !media; });
        }
    }

    /** Start form: the template list follows the chosen WhatsApp number. */
    function bindAccount(form) {
        const account = form.querySelector('[data-rchat-account]');
        const box = form.querySelector('[data-rchat-tpl-box]');
        if (!account || !box) {
            return;
        }
        const byAccount = readJson(form.dataset.rchatTemplatesByAccount, {});
        account.addEventListener('change', () => {
            const list = byAccount[account.value] || [];
            box.dataset.rchatTemplates = JSON.stringify(list);
            const pick = box.querySelector('[data-rchat-tpl]');
            pick.innerHTML = '';
            list.forEach((t) => {
                const o = document.createElement('option');
                o.value = t.code;
                o.textContent = t.name + ' · ' + t.language + (t.default ? ' · default' : '');
                pick.append(o);
            });
            renderTemplate(box);
        });
    }

    // ── sending ─────────────────────────────────────────────────────────────────────────────────────

    /** POST a FormData and reload the window; errors are shown under the composer. */
    function send(action, data, button) {
        if (button) {
            button.disabled = true;
        }
        showError('');
        return fetch(action, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json().catch(() => ({})).then((json) => ({ ok: r.ok, json })))
            .then(({ ok, json }) => {
                if (!ok) {
                    const errors = json.errors ? Object.values(json.errors).flat().join(' ') : '';
                    showError(errors || json.message || 'Not sent.');
                    if (button) {
                        button.disabled = false;
                    }
                    return null;
                }
                return load();
            })
            .catch(() => {
                showError('Not sent: the connection failed.');
                if (button) {
                    button.disabled = false;
                }
            });
    }

    /** The text with each picked "@Name" turned into "@username" (what ChatService reads). */
    function withUsernames(area) {
        let text = area.value;
        const picked = readJson(area.dataset.mentions, []);
        picked.sort((a, b) => b.name.length - a.name.length).forEach((m) => {
            text = text.split('@' + m.name).join('@' + m.username);
        });
        return { text, mentioned: picked.some((m) => area.value.includes('@' + m.name)) || /(^|\s)@[A-Za-z0-9._-]+/.test(area.value) };
    }

    /** Chat composer: WhatsApp reply, or a team note on the WhatsApp chat (mention / switch / closed window). */
    function bindCompose(form) {
        const area = form.querySelector('textarea');
        const toggleBtn = form.querySelector('[data-rchat-note-toggle]');
        const chip = form.querySelector('[data-rchat-mode]');
        const noteOnly = area.hasAttribute('data-rchat-note-only');
        let forced = noteOnly;
        const refresh = () => {
            const note = forced || withUsernames(area).mentioned;
            chip?.classList.toggle('d-none', !note);
            form.classList.toggle('is-note', note);
            toggleBtn?.classList.toggle('active', forced);
            toggleBtn?.setAttribute('aria-pressed', forced ? 'true' : 'false');
            return note;
        };
        toggleBtn?.addEventListener('click', () => {
            if (!noteOnly) {
                forced = !forced;
                refresh();
                area.focus();
            }
        });
        area.addEventListener('input', refresh);
        refresh();
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const { text } = withUsernames(area);
            if (!text.trim()) {
                return;
            }
            const note = refresh();
            const data = new FormData();
            data.append('_token', form.querySelector('input[name="_token"]').value);
            if (note) {
                data.append('ref_type', form.dataset.noteType);
                data.append('ref_id', form.dataset.noteId);
                data.append('body', text);
                data.append('internal', '0');
                send(form.dataset.noteUrl, data, form.querySelector('[type="submit"]'));
            } else {
                data.append('text', text);
                send(form.dataset.replyUrl, data, form.querySelector('[type="submit"]'));
            }
        });
    }

    function bind() {
        body.querySelectorAll('[data-rchat-tab]').forEach((b) => b.addEventListener('click', () => showTab(b.dataset.rchatTab)));
        body.querySelectorAll('[data-rchat-tpl-box]').forEach((box) => {
            box.querySelector('[data-rchat-tpl]')?.addEventListener('change', () => renderTemplate(box));
            renderTemplate(box);
        });
        // sheets (template, attach, team file) slide over the composer
        body.querySelectorAll('[data-rchat-open-sheet]').forEach((b) => b.addEventListener('click', () => {
            const pane = b.closest('[data-rchat-pane]');
            const sheet = pane?.querySelector('[data-rchat-sheet="' + b.dataset.rchatOpenSheet + '"]');
            pane?.querySelectorAll('[data-rchat-sheet]').forEach((s) => { if (s !== sheet) { s.classList.add('d-none'); } });
            sheet?.classList.toggle('d-none');
        }));
        body.querySelectorAll('[data-rchat-sheet-close]').forEach((b) => b.addEventListener('click', () => b.closest('[data-rchat-sheet]')?.classList.add('d-none')));
        // Team tab: the Internal switch (lock)
        body.querySelectorAll('[data-rchat-internal-toggle]').forEach((b) => b.addEventListener('click', () => {
            const value = b.closest('form').querySelector('[data-rchat-internal-value]');
            const on = value.value !== '1';
            value.value = on ? '1' : '0';
            b.classList.toggle('active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            b.querySelector('i').className = on ? 'la la-lock' : 'la la-lock-open';
        }));
        body.querySelectorAll('form[data-rchat-form]').forEach((form) => {
            bindAccount(form);
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                const data = new FormData(form);
                const area = form.querySelector('textarea[data-rchat-mention]');
                if (area) {
                    data.set(area.name, withUsernames(area).text);
                }
                send(form.action, data, form.querySelector('[type="submit"]'));
            });
        });
        body.querySelectorAll('form[data-rchat-compose]').forEach(bindCompose);
        body.querySelectorAll('textarea[data-rchat-mention]').forEach(bindMentions);
        // grow with the text (up to five lines), as WhatsApp
        body.querySelectorAll('textarea[data-rchat-autosize]').forEach((area) => area.addEventListener('input', () => {
            area.style.height = 'auto';
            area.style.height = Math.min(area.scrollHeight, 120) + 'px';
        }));
        // Enter sends, Shift+Enter adds a line (unless the mention picker is open)
        body.querySelectorAll('textarea[data-rchat-enter]').forEach((area) => area.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && !mentionsOpen()) {
                e.preventDefault();
                area.form.requestSubmit();
            }
        }));
    }

    // ── @mentions ───────────────────────────────────────────────────────────────────────────────────

    let mentionArea = null;
    let mentionItems = [];
    let mentionIndex = 0;

    function mentionBox() {
        return body.querySelector('[data-rchat-mention-list]');
    }

    function mentionsOpen() {
        const box = mentionBox();
        return !!box && !box.classList.contains('d-none');
    }

    function hideMentions() {
        mentionBox()?.classList.add('d-none');
        mentionArea = null;
    }

    /** The "@query" being typed just before the caret, or null. */
    function mentionQuery(area) {
        const before = area.value.slice(0, area.selectionStart);
        const m = before.match(/(^|\s)@([^\s@]{0,30})$/);
        return m ? { query: m[2], start: before.length - m[2].length - 1 } : null;
    }

    function drawMentions() {
        const box = mentionBox();
        box.innerHTML = '';
        mentionItems.forEach((p, i) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'xl-rchat-mention' + (i === mentionIndex ? ' active' : '');
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', i === mentionIndex ? 'true' : 'false');
            const av = document.createElement('span');
            av.className = 'xl-rchat-avatar xl-rchat-avatar-sm';
            av.textContent = p.initials;
            const text = document.createElement('span');
            text.className = 'd-flex flex-column text-start';
            const name = document.createElement('strong');
            name.textContent = p.name;
            const meta = document.createElement('small');
            meta.className = 'text-body-secondary';
            meta.textContent = [p.designation, p.username].filter(Boolean).join(' · ');
            text.append(name, meta);
            item.append(av, text);
            item.addEventListener('mousedown', (e) => {
                e.preventDefault();
                pickMention(i);
            });
            box.append(item);
        });
        if (mentionItems.length === 0) {
            const none = document.createElement('div');
            none.className = 'small text-body-secondary px-2 py-1';
            none.textContent = team.length ? 'No one by that name in this record\'s team.' : 'No upline, downline or record owner to mention.';
            box.append(none);
        }
        // above the composer of the active pane
        const composer = mentionArea.closest('form');
        const panel = body.querySelector('[data-rchat-panel]');
        box.style.bottom = (panel.getBoundingClientRect().bottom - composer.getBoundingClientRect().top + 4) + 'px';
        box.classList.remove('d-none');
    }

    function updateMentions(area) {
        const q = mentionQuery(area);
        if (!q) {
            hideMentions();
            return;
        }
        mentionArea = area;
        const needle = q.query.toLowerCase();
        mentionItems = team.filter((p) => p.name.toLowerCase().includes(needle) || p.username.toLowerCase().includes(needle)).slice(0, 8);
        mentionIndex = 0;
        drawMentions();
    }

    function pickMention(i) {
        const p = mentionItems[i];
        const area = mentionArea;
        const q = area ? mentionQuery(area) : null;
        if (!p || !q) {
            hideMentions();
            return;
        }
        const after = area.value.slice(area.selectionStart);
        area.value = area.value.slice(0, q.start) + '@' + p.name + ' ' + after;
        const caret = q.start + p.name.length + 2;
        area.setSelectionRange(caret, caret);
        const picked = readJson(area.dataset.mentions, []).filter((m) => m.username !== p.username);
        picked.push({ name: p.name, username: p.username });
        area.dataset.mentions = JSON.stringify(picked);
        hideMentions();
        area.dispatchEvent(new Event('input', { bubbles: true }));
        area.focus();
    }

    function bindMentions(area) {
        area.addEventListener('input', () => updateMentions(area));
        area.addEventListener('click', () => updateMentions(area));
        area.addEventListener('blur', () => window.setTimeout(hideMentions, 150));
        area.addEventListener('keydown', (e) => {
            if (!mentionsOpen() || mentionArea !== area || mentionItems.length === 0) {
                if (e.key === 'Escape' && mentionsOpen()) {
                    e.stopPropagation();
                    hideMentions();
                }
                return;
            }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                mentionIndex = (mentionIndex + (e.key === 'ArrowDown' ? 1 : -1) + mentionItems.length) % mentionItems.length;
                drawMentions();
            } else if (e.key === 'Enter' || e.key === 'Tab') {
                e.preventDefault();
                pickMention(mentionIndex);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                hideMentions();
            }
        });
    }

    // ── polling ─────────────────────────────────────────────────────────────────────────────────────

    function startPolling() {
        stopPolling();
        const thread = body.querySelector('[data-rchat-thread]');
        if (!thread || !thread.dataset.messagesUrl) {
            return;
        }
        pollTimer = window.setInterval(() => {
            if (document.hidden || !isOpen()) {
                return;
            }
            const ids = [...thread.querySelectorAll('[data-msg-id]')].map((el) => Number(el.dataset.msgId));
            const after = ids.length ? Math.max(...ids) : 0;
            fetch(thread.dataset.messagesUrl + '?after=' + after, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => (r.ok ? r.json() : null))
                .then((json) => {
                    if (!json || !json.html || !json.html.trim()) {
                        return;
                    }
                    const stick = thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80;
                    thread.querySelector('[data-rchat-empty]')?.remove();
                    thread.insertAdjacentHTML('beforeend', json.html);
                    dayChips(thread);
                    if (stick) {
                        thread.scrollTop = thread.scrollHeight;
                    }
                })
                .catch(() => { /* next tick retries */ });
        }, POLL_MS);
    }

    function stopPolling() {
        if (pollTimer) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    restore(root, 'xl-rchat-bubble');
    draggable(root, bubble, 'xl-rchat-bubble', toggle);
    draggable(win, head, 'xl-rchat-window', null);
    root.querySelector('[data-rchat-close]').addEventListener('click', close);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isOpen() && !mentionsOpen()) {
            close();
        }
    });
    window.addEventListener('resize', () => {
        [root, win].forEach((el) => {
            if (el.style.left) {
                clamp(el, parseFloat(el.style.left), parseFloat(el.style.top));
            }
        });
    });
    window.setInterval(pollUnread, UNREAD_MS);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            pollUnread();
        }
    });
}());
