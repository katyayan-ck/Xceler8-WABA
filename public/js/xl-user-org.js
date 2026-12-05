/**
 * User create / edit — the org and vehicle placement pickers (DEC-119). One script for both forms, so the rules are
 * identical:
 *   - a primary (single) is REMOVED from its add-on list (multi), not just greyed out;
 *   - child primary  = children of the primary parent;
 *   - child add-ons  = children of the primary + add-on parents, minus the chosen child primary;
 *   - picks that are still valid survive any rebuild (BUG-237); invalid ones are dropped.
 * Pairs: branch → location, department → division, segment → sub-segment.
 *
 * Saved / old() values are read once from `data-initial` on each select (single value, or a JSON list for multi).
 * Rebuilt selects get `change.select2` only (a redraw), never a real `change`, so cascades cannot loop.
 *   XL.userOrg.init({ locations, divisions, subSegments });
 *   XL.userOrg.snapshot();   // JSON of every org field — the edit form compares it to spot a change
 *   XL.userOrg.dropped();    // saved values the rules no longer allow (legacy data) — the edit form lists them
 */
(function () {
    'use strict';
    const XL = (window.XL = window.XL || {});
    const $ = () => window.jQuery;
    const byId = (id) => document.getElementById(id);

    /** Listen to user changes (Select2 announces them through jQuery only — BUG-236). */
    function onChange(el, fn) {
        if (!el) return;
        if ($()) $()(el).on('change', fn);
        else el.addEventListener('change', fn);
    }
    function redraw(el) {
        if ($() && $()(el).data('select2')) $()(el).trigger('change.select2');
    }
    const values = (el) => (el ? Array.from(el.selectedOptions).map((o) => o.value).filter(Boolean) : []);
    /** Saved values (data-initial) that the rules no longer allow, per field label — shown on the edit form. */
    const dropped = [];
    function noteDropped(el, wanted) {
        if (!el || !wanted) return;
        const kept = new Set(el.multiple ? values(el) : [el.value]);
        const lost = [].concat(wanted).filter((v) => v && !kept.has(String(v)));
        if (lost.length) {
            const label = document.querySelector(`label[for="${el.id}"]`);
            dropped.push({ field: label ? label.textContent.replace('*', '').trim() : el.id, values: lost });
        }
    }

    /** Initial value(s) from data-initial, consumed once. */
    function takeInitial(el) {
        if (!el || el.dataset.initial === undefined) return null;
        const raw = el.dataset.initial;
        delete el.dataset.initial;
        if (el.multiple) {
            try { return JSON.parse(raw || '[]').map(String); } catch (e) { return []; }
        }
        return raw;
    }

    /** Rebuild a select's options from [{value, label}], keeping the still-valid selection. */
    function setOptions(el, items, keep, placeholder) {
        const wanted = new Set(keep);
        el.innerHTML = '';
        if (!el.multiple) {
            const blank = document.createElement('option');
            blank.value = '';
            blank.textContent = placeholder || '';
            el.appendChild(blank);
        }
        items.forEach((it) => {
            const opt = document.createElement('option');
            opt.value = it.value;
            opt.textContent = it.label;
            if (wanted.has(String(it.value))) opt.selected = true;
            el.appendChild(opt);
        });
        redraw(el);
    }

    /**
     * One parent / child pair. `parents` = [{value, label}] (all parent options); `children` = [{value, label, parent}].
     */
    function cascade(cfg) {
        const pPrimary = byId(cfg.parentPrimary);
        const pAddon = byId(cfg.parentAddon);
        const cPrimary = byId(cfg.childPrimary);
        const cAddon = byId(cfg.childAddon);
        if (!pPrimary || !cPrimary) return;
        const parents = cfg.parents || Array.from(pPrimary.options).filter((o) => o.value).map((o) => ({ value: o.value, label: o.textContent }));

        // first pass: apply data-initial values (edit form / old() after a validation error)
        const init = {
            pAddon: takeInitial(pAddon),
            cPrimary: takeInitial(cPrimary),
            cAddon: takeInitial(cAddon),
        };

        function refresh(first) {
            const parent = pPrimary.value;
            // parent add-ons: every parent except the primary
            if (pAddon) {
                const keep = first && init.pAddon ? init.pAddon : values(pAddon);
                setOptions(pAddon, parents.filter((p) => p.value !== parent), keep.filter((v) => v !== parent));
            }
            const parentsChosen = [parent, ...values(pAddon)].filter(Boolean);

            // child primary: children of the primary parent
            const cKeep = first && init.cPrimary !== null ? init.cPrimary : cPrimary.value;
            const cItems = cfg.children.filter((c) => parent && c.parent === parent);
            setOptions(cPrimary, cItems, [cKeep], parent ? 'Select' : cfg.noParentText);

            // child add-ons: children of every chosen parent, minus the child primary
            if (cAddon) {
                const childPrimary = cPrimary.value;
                const keep = first && init.cAddon ? init.cAddon : values(cAddon);
                const items = cfg.children.filter((c) => parentsChosen.includes(c.parent) && c.value !== childPrimary);
                setOptions(cAddon, items, keep.filter((v) => v !== childPrimary));
            }
        }

        onChange(pPrimary, () => refresh(false));
        onChange(pAddon, () => refresh(false));
        onChange(cPrimary, () => refresh(false));
        refresh(true);
        noteDropped(pAddon, init.pAddon);
        noteDropped(cPrimary, init.cPrimary);
        noteDropped(cAddon, init.cAddon);
    }

    XL.userOrg = {
        /** @param {{locations: Array, divisions: Array, subSegments: Array}} data rows with code / name / parent code */
        init(data) {
            cascade({
                parentPrimary: 'primary_branch_code', parentAddon: 'addon_branch_codes',
                childPrimary: 'primary_loc_code', childAddon: 'addon_loc_codes', noParentText: 'Select a branch first',
                children: (data.locations || []).map((l) => ({ value: l.code, label: l.name, parent: l.branch_code })),
            });
            cascade({
                parentPrimary: 'primary_dept_code', parentAddon: 'addon_dept_codes',
                childPrimary: 'primary_div_code', childAddon: 'addon_div_codes', noParentText: 'Select a department first',
                children: (data.divisions || []).map((d) => ({ value: d.code, label: d.name, parent: d.dept_code })),
            });
            cascade({
                parentPrimary: 'primary_segment_code', parentAddon: 'addon_segment_codes',
                childPrimary: 'primary_sub_segment_code', childAddon: 'addon_sub_segment_codes', noParentText: 'Select a segment first',
                children: (data.subSegments || []).map((s) => ({ value: s.code, label: s.name, parent: s.segment_code })),
            });
            // vertical: one multi-select (no primary, DEC-119)
            const vertical = byId('vertical_codes');
            const vInit = takeInitial(vertical);
            if (vertical && vInit) {
                Array.from(vertical.options).forEach((o) => { o.selected = vInit.includes(o.value); });
                redraw(vertical);
            }
        },

        /** Saved values that did not fit the rules and will be removed on save: [{field, values}]. */
        dropped() {
            return dropped.slice();
        },

        /** Every org / vehicle field's current value(s), as a comparable string. */
        snapshot() {
            const ids = ['designation_code', 'vertical_codes', 'reporting_manager_code', 'primary_branch_code', 'addon_branch_codes',
                'primary_loc_code', 'addon_loc_codes', 'primary_dept_code', 'addon_dept_codes', 'primary_div_code', 'addon_div_codes',
                'primary_segment_code', 'addon_segment_codes', 'primary_sub_segment_code', 'addon_sub_segment_codes'];
            return JSON.stringify(ids.map((id) => {
                const el = byId(id);
                return el ? (el.multiple ? values(el).sort() : el.value) : null;
            }));
        },

        onChange,
    };
})();
