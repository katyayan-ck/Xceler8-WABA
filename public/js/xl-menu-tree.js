/**
 * MenuTree (DEC-174) — the working copy of the top-bar menu in the designation / user forms, kept in step with the
 * permission grid (RbacTree, public/js/xl-permission-tree.js) on the same page. The grid stays the only thing posted.
 *
 *  - An item is ticked when every gate on its path is met by the ticked permissions (a gate = "any of" a list).
 *  - Ticking an item ticks the first permission of every gate not yet met.
 *  - Unticking an item unticks the permissions of its own gate; when one is a screen's view, RbacTree's rule removes
 *    the screen's actions too.
 *  - A head is ticked when all its (unlocked) items are, partial when some are; ticking / unticking it does so for
 *    every item below it, at every level.
 *  - Items open to everyone, "instead of" items and items whose permission does not exist yet are locked; they show
 *    their current state.
 *
 *   MenuTree.init(document.getElementById('menuTree'), rbacTree);
 */
(function (window, document) {
    'use strict';

    function MenuTreeController(root, rbac) {
        this.root = root;
        this.rbac = rbac;
        this.bind();
        this.refresh();
    }

    MenuTreeController.prototype.items = function (scope) {
        return Array.prototype.slice.call((scope || this.root).querySelectorAll('.xl-menu-check-item'));
    };

    MenuTreeController.prototype.parse = function (cb, key) {
        try { return JSON.parse(cb.dataset[key] || '[]'); } catch (e) { return []; }
    };

    /** Is every gate of the item met by the ticked permissions? */
    MenuTreeController.prototype.met = function (cb, held) {
        var gatesMet = this.parse(cb, 'gates').every(function (anyOf) {
            return anyOf.some(function (code) { return held.has(code); });
        });
        var unless = cb.dataset.unless;
        return gatesMet && !(unless && held.has(unless));
    };

    MenuTreeController.prototype.refresh = function () {
        var self = this;
        var held = new Set(this.rbac.getCheckedCodes());
        this.items().forEach(function (cb) {
            cb.checked = cb.dataset.locked === 'always' ? true : self.met(cb, held);
        });
        this.root.querySelectorAll('.xl-menu-head').forEach(function (head) {
            var box = head.querySelector('.xl-menu-check-head[data-head="' + head.dataset.id + '"]');
            var items = self.items(head);
            var on = items.filter(function (cb) { return cb.checked; }).length;
            box.checked = items.length > 0 && on === items.length;
            box.indeterminate = on > 0 && on < items.length;
            box.disabled = items.every(function (cb) { return cb.disabled; });
        });
        var all = this.items();
        var badge = this.root.querySelector('#menuCountBadge');
        if (badge) {
            badge.textContent = all.filter(function (cb) { return cb.checked; }).length + ' / ' + all.length + ' menu items';
        }
    };

    /** Grant (tick) or revoke (untick) one item through the permission grid. */
    MenuTreeController.prototype.apply = function (cb, on) {
        var self = this;
        if (cb.disabled) return;
        if (on) {
            var held = new Set(this.rbac.getCheckedCodes());
            this.parse(cb, 'gates').forEach(function (anyOf) {
                if (!anyOf.some(function (code) { return held.has(code); })) {
                    self.rbac.setPermission(anyOf[0], true);
                    held.add(anyOf[0]);
                }
            });
        } else {
            this.parse(cb, 'own').forEach(function (code) { self.rbac.setPermission(code, false); });
        }
    };

    MenuTreeController.prototype.bind = function () {
        var self = this;

        this.root.addEventListener('change', function (e) {
            var cb = e.target;
            if (cb.classList.contains('xl-menu-check-item')) {
                self.apply(cb, cb.checked);
            } else if (cb.classList.contains('xl-menu-check-head')) {
                var head = cb.closest('.xl-menu-head');
                self.items(head).forEach(function (item) { self.apply(item, cb.checked); });
            } else {
                return;
            }
            self.rbac.refresh();   // parents, counts, override colours, onChange; its rbac:updated refreshes this copy
        });

        // the grid changed (a tick there, a designation switch, reset …): follow it
        this.rbac.root.addEventListener('rbac:updated', function () { self.refresh(); });

        // owner 17-10: opening a menu closes every other open one except its own parents; the pane grows to fit
        this.root.addEventListener('show.bs.dropdown', function (e) { self.closeOthers(e.target); });
        this.root.addEventListener('shown.bs.dropdown', function () { self.fitHeight(); });
        this.root.addEventListener('hidden.bs.dropdown', function (e) {
            // a closed menu closes what was open inside it, so it reopens tidy
            var menu = e.target.nextElementSibling;
            if (menu) {
                menu.querySelectorAll('.dropdown-toggle').forEach(function (t) { t.classList.remove('show'); t.setAttribute('aria-expanded', 'false'); });
                menu.querySelectorAll('.dropdown-menu.show').forEach(function (m) { m.classList.remove('show'); });
            }
            self.fitHeight();
        });
        window.addEventListener('resize', function () { self.fitHeight(); });
    };

    /** Close every open dropdown of the copy that is not the one opening or one of its parents. */
    MenuTreeController.prototype.closeOthers = function (opening) {
        this.root.querySelectorAll('.dropdown-toggle.show, .dropdown-toggle[aria-expanded="true"]').forEach(function (toggle) {
            if (toggle === opening || toggle.parentElement.contains(opening)) return;   // a parent of the one opening stays
            var head = toggle.parentElement;
            head.querySelectorAll('.dropdown-toggle').forEach(function (t) {
                t.classList.remove('show');
                t.setAttribute('aria-expanded', 'false');
            });
            head.querySelectorAll('.dropdown-menu.show').forEach(function (menu) { menu.classList.remove('show'); });
        });
    };

    /** Make the pane tall enough for the open menus (the menus are positioned over it), or its own size when none is. */
    MenuTreeController.prototype.fitHeight = function () {
        var replica = this.root.querySelector('.xl-menu-replica');
        if (!replica) return;
        replica.style.minHeight = '';
        var top = replica.getBoundingClientRect().top;
        var bottom = 0;
        this.root.querySelectorAll('.dropdown-menu.show').forEach(function (menu) {
            bottom = Math.max(bottom, menu.getBoundingClientRect().bottom);
        });
        if (bottom > 0) replica.style.minHeight = Math.ceil(bottom - top + 8) + 'px';
    };

    window.MenuTree = {
        init: function (root, rbac) {
            return root && rbac ? new MenuTreeController(root, rbac) : null;
        }
    };
})(window, document);
