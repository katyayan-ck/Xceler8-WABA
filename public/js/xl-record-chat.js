/*
 * DEC-319: floating chat of the sales record pages (enquiry, OTF, quotation, booking).
 * Markup: resources/views/admin/partials/record-chat.blade.php (bubble + window shell); the window body comes from
 * sales.chat.panel (resources/views/admin/sales/chat/_panel.blade.php).
 * - The WhatsApp bubble and the window are draggable (mouse, pen and touch: pointer events); their positions and the
 *   last tab are remembered per browser (localStorage, optional).
 * - Forms marked data-rchat-form are posted with fetch (JSON answers) and the body is reloaded.
 * - While the window is open, new WhatsApp messages are polled every few seconds (the inbox's messages endpoint).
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
    const url = root.dataset.url;
    const POLL_MS = 6000;
    let loaded = false;
    let pollTimer = null;
    let tab = store('xl-rchat-tab') || 'whatsapp';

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

    /**
     * Make `el` draggable by `handle`; `onClick` runs when the pointer did not move (a tap / click).
     * Positions are saved under `key`.
     */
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
        bubble.querySelector('[data-rchat-unread]')?.remove();   // DEC-333: loading the window marks the chat read
        bubble.setAttribute('aria-expanded', 'true');
        restore(win, 'xl-rchat-window');
        if (!loaded) {
            load();
        } else {
            startPolling();
        }
    }

    function close() {
        win.classList.add('d-none');
        bubble.setAttribute('aria-expanded', 'false');
        stopPolling();
    }

    function toggle() {
        if (isOpen()) {
            close();
        } else {
            open();
        }
    }

    /** Load (or reload) the window body. */
    function load() {
        stopPolling();
        return fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.text() : Promise.reject(r.status)))
            .then((html) => {
                body.innerHTML = html;
                loaded = true;
                const panel = body.querySelector('[data-rchat-panel]');
                if (panel && title) {
                    title.textContent = panel.dataset.title || 'Chat';
                }
                bind();
                showTab(tab);
                startPolling();
            })
            .catch(() => {
                body.innerHTML = '<div class="m-auto small text-danger p-3">The chat could not be loaded. Close and open it again.</div>';
            });
    }

    function showTab(name) {
        const tabs = body.querySelectorAll('[data-rchat-tab]');
        if (!body.querySelector('[data-rchat-pane="' + name + '"]')) {
            name = 'whatsapp';
        }
        tab = name;
        store('xl-rchat-tab', name);
        tabs.forEach((b) => {
            const on = b.dataset.rchatTab === name;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        body.querySelectorAll('[data-rchat-pane]').forEach((p) => p.classList.toggle('d-none', p.dataset.rchatPane !== name));
        body.querySelectorAll('[data-rchat-pane="' + name + '"] .xl-rchat-thread').forEach((t) => { t.scrollTop = t.scrollHeight; });
    }

    function showError(message) {
        const box = body.querySelector('[data-rchat-error]');
        if (box) {
            box.textContent = message || '';
        }
    }

    /** One template's text and an input per variable (names as the inbox form: values[body:1]). */
    function renderTemplate(form) {
        const pick = form.querySelector('[data-rchat-tpl]');
        const textBox = form.querySelector('[data-rchat-tpl-text]');
        const vars = form.querySelector('[data-rchat-tpl-vars]');
        let list = [];
        try {
            list = JSON.parse(form.dataset.rchatTemplates || '[]');
        } catch (e) {
            list = [];
        }
        const t = list.find((x) => String(x.code) === String(pick.value));
        textBox.textContent = t ? (t.body || '') : '';
        vars.innerHTML = '';
        (t ? t.variables : []).forEach((v, i) => {
            const id = 'xlRchatVar' + i;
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
    }

    function bind() {
        body.querySelectorAll('[data-rchat-tab]').forEach((b) => b.addEventListener('click', () => showTab(b.dataset.rchatTab)));
        body.querySelectorAll('form[data-rchat-form]').forEach((form) => {
            const pick = form.querySelector('[data-rchat-tpl]');
            if (pick) {
                pick.addEventListener('change', () => renderTemplate(form));
                renderTemplate(form);
            }
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                const button = form.querySelector('[type="submit"]');
                if (button) {
                    button.disabled = true;
                }
                showError('');
                fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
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
            });
        });
        // Enter sends, Shift+Enter adds a line
        body.querySelectorAll('textarea[data-rchat-enter]').forEach((area) => area.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                area.form.requestSubmit();
            }
        }));
    }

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
        if (e.key === 'Escape' && isOpen()) {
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
}());
