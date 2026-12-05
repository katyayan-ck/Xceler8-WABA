/**
 * PermMenu (DEC-176) — the permissions arranged by the menu (permission-menu-grid.blade.php), kept in step with the module
 * grid (RbacTree, public/js/xl-permission-tree.js), which stays the one that is saved.
 *
 *  - A permission box mirrors the grid; ticking / unticking it goes through RbacTree.setPermission (view <-> action rule).
 *  - A row's box covers every permission on the row and on every row below it (any depth): ticked / partial / clear;
 *    ticking it ticks them all, unticking clears them all.
 *  - Heads collapse / expand (+/−); "Expand all" / "Collapse all"; the filter shows matching rows with their parents.
 *
 *   PermMenu.init(document.getElementById('permMenu'), rbacTree);
 */
(function (window, document) {
    'use strict';

    function PermMenuController(root, rbac) {
        var self = this;
        this.root = root;
        this.rbac = rbac;
        this.rows = Array.prototype.slice.call(root.querySelectorAll('.xl-pm-row'));
        // a row's subtree: the permission boxes of the rows whose path is the row's path or starts with it + '-'
        this.subtree = {};
        this.rows.forEach(function (row) {
            var path = row.dataset.path;
            self.subtree[path] = [];
            self.rows.forEach(function (other) {
                var p = other.dataset.path;
                if (p === path || p.indexOf(path + '-') === 0) {
                    Array.prototype.push.apply(self.subtree[path], other.querySelectorAll('.xl-pm-check'));
                }
            });
        });
        this.rows.forEach(function (row) { if (Number(row.dataset.depth) >= 1 && row.classList.contains('xl-pm-head')) row.classList.add('collapsed'); });
        this.visibility();
        this.bind();
        this.refresh();
    }

    PermMenuController.prototype.refresh = function () {
        var self = this;
        var held = new Set(this.rbac.getCheckedCodes());
        this.root.querySelectorAll('.xl-pm-check').forEach(function (cb) { cb.checked = held.has(cb.dataset.code); });
        this.rows.forEach(function (row) {
            var boxes = self.subtree[row.dataset.path];
            var on = boxes.filter(function (cb) { return cb.checked; }).length;
            var box = row.querySelector('.xl-pm-check-row');
            box.checked = boxes.length > 0 && on === boxes.length;
            box.indeterminate = on > 0 && on < boxes.length;
            box.disabled = boxes.length === 0;
            var count = row.querySelector('[data-pm-count]');
            if (count) count.textContent = on + '/' + boxes.length;
        });
    };

    /** A row is shown unless one of its parents is collapsed (or the filter hides it). */
    PermMenuController.prototype.visibility = function () {
        var collapsed = this.rows.filter(function (r) { return r.classList.contains('collapsed'); }).map(function (r) { return r.dataset.path + '-'; });
        this.rows.forEach(function (row) {
            var path = row.dataset.path;
            var hidden = collapsed.some(function (prefix) { return path.indexOf(prefix) === 0; });
            row.classList.toggle('xl-pm-hidden', hidden);
        });
    };

    PermMenuController.prototype.filter = function (text) {
        var q = String(text || '').trim().toLowerCase();
        var rows = this.rows;
        if (q === '') {
            rows.forEach(function (r) { r.classList.remove('rbac-hidden'); });
            this.visibility();
            return;
        }
        var keep = {};
        rows.forEach(function (row) {
            if ((row.dataset.search || '').indexOf(q) === -1) return;
            var parts = row.dataset.path.split('-');
            for (var i = 1; i <= parts.length; i++) keep[parts.slice(0, i).join('-')] = true;   // the row and its parents
        });
        rows.forEach(function (row) {
            row.classList.toggle('rbac-hidden', !keep[row.dataset.path]);
            row.classList.remove('xl-pm-hidden');
            if (keep[row.dataset.path]) row.classList.remove('collapsed');
        });
    };

    PermMenuController.prototype.bind = function () {
        var self = this;

        this.root.addEventListener('change', function (e) {
            var cb = e.target;
            if (cb.classList.contains('xl-pm-check')) {
                self.rbac.setPermission(cb.dataset.code, cb.checked);
            } else if (cb.classList.contains('xl-pm-check-row')) {
                var row = cb.closest('.xl-pm-row');
                self.subtree[row.dataset.path].forEach(function (box) { self.rbac.setPermission(box.dataset.code, cb.checked); });
            } else {
                return;
            }
            self.rbac.refresh();   // its rbac:updated refreshes this grid
        });

        this.root.addEventListener('click', function (e) {
            var caret = e.target.closest('.rbac-caret');
            if (caret) {
                caret.closest('.xl-pm-row').classList.toggle('collapsed');
                self.visibility();
                return;
            }
            var expand = e.target.closest('[data-pm-expand]');
            if (expand) {
                var open = expand.dataset.pmExpand === '1';
                self.rows.forEach(function (r) { if (r.querySelector('.rbac-caret')) r.classList.toggle('collapsed', !open); });
                self.visibility();
            }
        });

        var filter = this.root.querySelector('#pmFilter');
        if (filter) {
            filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
            filter.addEventListener('input', function () { self.filter(filter.value); });
        }

        this.rbac.root.addEventListener('rbac:updated', function () { self.refresh(); });
    };

    window.PermMenu = {
        init: function (root, rbac) {
            return root && rbac ? new PermMenuController(root, rbac) : null;
        }
    };
})(window, document);
