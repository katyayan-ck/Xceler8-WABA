/**
 * RbacTree — Module -> Process -> Permission checkboxes, laid out as the grid (permission-grid.blade.php: one row per
 * process, P1 … Pn) or the folder tree (permission-tree.blade.php). Checkboxes are found by their data attributes
 * (data-code / data-module / data-process), so both layouts behave the same.
 *
 * Rules (owner 05-10, 17-10, DEC-174):
 *  - Ticking a module ticks every process and permission under it; unticking it clears them all. Same for a process.
 *  - A parent is ticked when all its permissions are, partial (indeterminate) while only some are, clear when none are.
 *    Nothing is ever disabled: a single permission can be ticked under a clear parent (the parent turns partial).
 *  - View is the minimum (`*.vw`): ticking any action of a process ticks its view; unticking the view clears the process.
 *  - In "override" mode (user screen) each permission shows its state against the user's designation:
 *      checked && inRole -> inherited · checked && !inRole -> added (+) · !checked && inRole -> removed (−)
 *  - Every change (and every apply / reset) fires `rbac:updated` on the root, so the menu tab (xl-menu-tree.js) follows;
 *    `setPermission(code, on)` + `refresh()` let it drive this tree.
 */
(function (window, document) {
    'use strict';

    function RbacTreeController(root, opts) {
        this.root = root;
        this.mode = (opts && opts.mode) || 'role'; // 'role' | 'override'
        this.bind();
    }

    function cssEscape(value) {
        return String(value).replace(/["\\]/g, '\\$&');
    }

    function toArray(list) {
        return Array.prototype.slice.call(list);
    }

    // ---- Lookups by code ----

    RbacTreeController.prototype.moduleEl = function (code) {
        return this.root.querySelector('.rbac-module[data-code="' + cssEscape(code) + '"]');
    };

    RbacTreeController.prototype.processEl = function (moduleCode, processCode) {
        return this.root.querySelector('.rbac-process[data-module="' + cssEscape(moduleCode) + '"][data-code="' + cssEscape(processCode) + '"]');
    };

    RbacTreeController.prototype.perms = function (moduleCode, processCode) {
        var sel = '.rbac-check-perm[data-module="' + cssEscape(moduleCode) + '"]';
        if (processCode !== undefined) sel += '[data-process="' + cssEscape(processCode) + '"]';
        return toArray(this.root.querySelectorAll(sel));
    };

    RbacTreeController.prototype.permEl = function (code) {
        return this.root.querySelector('.rbac-check-perm[data-code="' + cssEscape(code) + '"]');
    };

    // ---- Events ----

    RbacTreeController.prototype.bind = function () {
        var self = this;

        this.root.addEventListener('change', function (e) {
            var cb = e.target;
            if (!cb.classList || !cb.classList.contains('rbac-check')) return;

            if (cb.classList.contains('rbac-check-module')) {
                self.cascadeModule(cb.dataset.code, cb.checked);
            } else if (cb.classList.contains('rbac-check-process')) {
                self.cascadeProcess(cb.dataset.module, cb.dataset.code, cb.checked);
            } else if (cb.classList.contains('rbac-check-perm')) {
                self.applyViewRule(cb);
            }
            self.refresh();
        });

        this.root.addEventListener('click', function (e) {
            var caret = e.target.closest('.rbac-caret');
            if (caret) {
                caret.closest('.rbac-module, .rbac-process').classList.toggle('collapsed');
                return;
            }
            var all = e.target.closest('.rbac-select-all');
            var btn = all || e.target.closest('.rbac-select-none');
            if (btn) {
                if (btn.dataset.scope === 'module') {
                    self.cascadeModule(btn.dataset.code, !!all);
                } else {
                    self.cascadeProcess(btn.dataset.module, btn.dataset.code, !!all);
                }
                self.refresh();
            }
        });

        var filter = this.root.querySelector('.rbac-filter');
        if (filter) {
            filter.addEventListener('input', function () { self.filter(filter.value); });
            // Enter in the filter must not submit the surrounding form
            filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        }
    };

    /**
     * Show only processes whose module / process / permission text contains the filter. The tree also hides the
     * non-matching permission chips; the grid hides whole modules and greys non-matching rows (a module cell spans its
     * rows, so its rows stay in place).
     */
    RbacTreeController.prototype.filter = function (text) {
        var q = String(text || '').trim().toLowerCase();
        var grid = this.root.classList.contains('rbac-grid');
        this.root.querySelectorAll('.rbac-hidden, .rbac-dim').forEach(function (el) { el.classList.remove('rbac-hidden', 'rbac-dim'); });
        if (q === '') return;

        this.root.querySelectorAll('.rbac-module').forEach(function (moduleEl) {
            var moduleHit = false;
            moduleEl.querySelectorAll('.rbac-process').forEach(function (processEl) {
                var processHit = (processEl.dataset.search || '').indexOf(q) !== -1;
                processEl.querySelectorAll('.rbac-row-perm').forEach(function (row) {
                    var hit = (row.dataset.search || '').indexOf(q) !== -1;
                    if (!grid) row.classList.toggle('rbac-hidden', !hit && !processHit);
                    processHit = processHit || hit;
                });
                processEl.classList.toggle(grid ? 'rbac-dim' : 'rbac-hidden', !processHit);
                if (processHit) processEl.classList.remove('collapsed');
                moduleHit = moduleHit || processHit;
            });
            moduleEl.classList.toggle('rbac-hidden', !moduleHit);
            if (moduleHit) moduleEl.classList.remove('collapsed');
        });
    };

    // ---- Cascade (a parent ticked / cleared directly) ----

    RbacTreeController.prototype.cascadeModule = function (moduleCode, checked) {
        this.perms(moduleCode).forEach(function (cb) { cb.checked = checked; });
    };

    RbacTreeController.prototype.cascadeProcess = function (moduleCode, processCode, checked) {
        this.perms(moduleCode, processCode).forEach(function (cb) { cb.checked = checked; });
    };

    // ---- Derived state: a parent mirrors its permissions ----

    function mirror(box, perms) {
        var on = perms.filter(function (cb) { return cb.checked; }).length;
        box.disabled = false;
        box.checked = perms.length > 0 && on === perms.length;
        box.indeterminate = on > 0 && on < perms.length;
    }

    RbacTreeController.prototype.deriveAllParents = function () {
        var self = this;
        this.root.querySelectorAll('.rbac-check-process').forEach(function (box) {
            mirror(box, self.perms(box.dataset.module, box.dataset.code));
        });
        this.root.querySelectorAll('.rbac-check-module').forEach(function (box) {
            mirror(box, self.perms(box.dataset.code));
        });
    };

    // ---- Counts ----

    RbacTreeController.prototype.updateCounts = function () {
        var self = this;
        function count(key, perms) {
            var badge = self.root.querySelector('[data-count-for="' + cssEscape(key) + '"]');
            if (badge) badge.textContent = perms.filter(function (cb) { return cb.checked; }).length + '/' + perms.length;
        }
        this.root.querySelectorAll('.rbac-check-process').forEach(function (box) {
            count(box.dataset.module + '.' + box.dataset.code, self.perms(box.dataset.module, box.dataset.code));
        });
        this.root.querySelectorAll('.rbac-check-module').forEach(function (box) {
            count(box.dataset.code, self.perms(box.dataset.code));
        });
    };

    // ---- View <-> action rule (DEC-174) ----

    /** The view permission of the process a code belongs to (`sls.bkng.payment` -> `sls.bkng.vw`), or null. */
    RbacTreeController.prototype.viewOf = function (code) {
        var parts = String(code).split('.');
        return parts.length === 3 ? parts[0] + '.' + parts[1] + '.vw' : null;
    };

    /** After one permission changed: an action brings its view; losing the view clears the process. */
    RbacTreeController.prototype.applyViewRule = function (cb) {
        var code = cb.dataset.code;
        var view = this.viewOf(code);
        if (cb.checked && view && view !== code) {
            var viewCb = this.permEl(view);
            if (viewCb) viewCb.checked = true;
        } else if (!cb.checked && view === code) {
            this.cascadeProcess(cb.dataset.module, cb.dataset.process, false);
        }
    };

    /** Tick / untick one permission by code with the view rule applied; call refresh() when done. */
    RbacTreeController.prototype.setPermission = function (code, on) {
        var cb = this.permEl(code);
        if (!cb) return false;
        cb.checked = !!on;
        this.applyViewRule(cb);
        return true;
    };

    /** Re-derive parents, counts and override colours, then tell the page (onChange) and the menu tab (rbac:updated). */
    RbacTreeController.prototype.refresh = function () {
        this.deriveAllParents();
        this.updateCounts();
        if (this.mode === 'override') this.refreshOverrideVisuals();
        this.onChange && this.onChange();
        this.notify();
    };

    RbacTreeController.prototype.notify = function () {
        this.root.dispatchEvent(new CustomEvent('rbac:updated', { bubbles: false }));
    };

    // ---- Public: apply a flat permission-code set (role mode) ----

    RbacTreeController.prototype.applyPermissionSet = function (codes) {
        var set = new Set(codes);
        this.root.querySelectorAll('.rbac-check-perm').forEach(function (cb) {
            cb.disabled = false;
            cb.checked = set.has(cb.dataset.code);
        });
        this.deriveAllParents();
        this.updateCounts();
        this.notify();
    };

    // ---- Public: apply role-base + overrides (user-override mode) ----

    RbacTreeController.prototype.applyOverride = function (baseCodes, added, removed) {
        var base = new Set(baseCodes);
        var addedSet = new Set(added || []);
        var removedSet = new Set(removed || []);

        this.root.querySelectorAll('.rbac-check-perm').forEach(function (cb) {
            var code = cb.dataset.code;
            var inRole = base.has(code);
            cb.disabled = false;
            cb.dataset.inRole = inRole ? '1' : '0';
            cb.checked = (inRole && !removedSet.has(code)) || addedSet.has(code);
        });

        this.deriveAllParents();
        this.updateCounts();
        this.refreshOverrideVisuals();
        this.notify();
    };

    RbacTreeController.prototype.resetToBase = function () {
        this.root.querySelectorAll('.rbac-check-perm').forEach(function (cb) {
            cb.checked = cb.dataset.inRole === '1';
        });
        this.refresh();
    };

    RbacTreeController.prototype.refreshOverrideVisuals = function () {
        this.root.querySelectorAll('.rbac-row-perm').forEach(function (row) {
            var cb = row.querySelector('.rbac-check-perm');
            var inRole = cb.dataset.inRole === '1';
            var checked = cb.checked;
            var badge = row.querySelector('.rbac-state-badge');

            row.classList.remove('ov-inherited', 'ov-added', 'ov-removed');

            // compact chips: colour carries the state, the badge is one symbol, the word is in the hover text
            var state = '';
            if (checked && inRole) {
                row.classList.add('ov-inherited');
                state = 'Inherited from the designation';
                if (badge) badge.textContent = '';
            } else if (checked && !inRole) {
                row.classList.add('ov-added');
                state = 'Added for this user';
                if (badge) badge.textContent = '+';
            } else if (!checked && inRole) {
                row.classList.add('ov-removed');
                state = 'Removed for this user';
                if (badge) badge.textContent = '\u2212';
            } else if (badge) {
                badge.textContent = '';
            }
            row.setAttribute('data-state', state);
            if (badge) badge.title = state;
        });
    };

    // ---- Public: read back current state ----

    RbacTreeController.prototype.getCheckedCodes = function () {
        return toArray(this.root.querySelectorAll('.rbac-check-perm:checked')).map(function (cb) { return cb.dataset.code; });
    };

    RbacTreeController.prototype.getOverrideDiff = function () {
        var added = [];
        var removed = [];
        this.root.querySelectorAll('.rbac-check-perm').forEach(function (cb) {
            var inRole = cb.dataset.inRole === '1';
            if (cb.checked && !inRole) added.push(cb.dataset.code);
            if (!cb.checked && inRole) removed.push(cb.dataset.code);
        });
        return { added: added, removed: removed };
    };

    RbacTreeController.prototype.expandAll = function (expand) {
        this.root.querySelectorAll('.rbac-module, .rbac-process').forEach(function (el) {
            el.classList.toggle('collapsed', !expand);
        });
    };

    window.RbacTree = {
        init: function (root, opts) {
            return new RbacTreeController(root, opts);
        }
    };
})(window, document);
