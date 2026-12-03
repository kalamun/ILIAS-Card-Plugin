/* Custom dropdown for the card object select: type pills, search, indented tree.
   The native <select> stays in the page (hidden) and holds the value. Text is always set with textContent. */
(function () {
    'use strict';

    function el(tag, className, text) {
        var e = document.createElement(tag);
        if (className) e.className = className;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    function init(root) {
        var select = document.getElementById(root.getAttribute('data-card-picker'));
        var dataNode = root.querySelector('script.card-picker_data');
        if (!select || !dataNode || root.getAttribute('data-ready')) return;

        var config;
        try { config = JSON.parse(dataNode.textContent); } catch (e) { return; }
        var items = config.items || [], labels = config.labels || {};
        if (!items.length) return;
        root.setAttribute('data-ready', '1');

        var byId = {};
        items.forEach(function (it) { byId[String(it.ref_id)] = it; });

        var types = {};
        items.forEach(function (it) {
            if (!types[it.type]) types[it.type] = { label: it.type_label, icon: it.icon, count: 0 };
            types[it.type].count++;
        });
        var typeKeys = Object.keys(types).sort(function (a, b) {
            return types[a].label.localeCompare(types[b].label);
        });

        var activeTypes = {}, query = '', isOpen = false;

        // DOM
        var field = el('button', 'card-picker_field');
        field.type = 'button';
        field.setAttribute('aria-haspopup', 'listbox');
        field.setAttribute('aria-expanded', 'false');
        if (select.getAttribute('aria-label')) field.setAttribute('aria-label', select.getAttribute('aria-label'));

        var panel = el('div', 'card-picker_panel');
        panel.hidden = true;
        var search = el('input', 'card-picker_search');
        search.type = 'search';
        search.placeholder = labels.search || '';
        search.setAttribute('aria-label', labels.search || 'Search');
        var pills = el('div', 'card-picker_pills');
        pills.setAttribute('role', 'group');
        pills.setAttribute('aria-label', labels.filter_by_type || 'Type');
        var list = el('ul', 'card-picker_list');
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', select.getAttribute('aria-label') || '');
        var status = el('div', 'card-picker_status');
        status.setAttribute('role', 'status');
        panel.appendChild(search);
        panel.appendChild(pills);
        panel.appendChild(list);
        panel.appendChild(status);
        root.appendChild(field);
        root.appendChild(panel);

        function icon(src) {
            var img = el('img', 'card-picker_icon');
            img.alt = '';
            if (src) img.src = src;
            return img;
        }

        function pathOf(it) {
            var parts = [], p = byId[String(it.parent)];
            while (p) { parts.unshift(p.title); p = byId[String(p.parent)]; }
            return parts.join(' › ');
        }

        function renderField() {
            var it = byId[select.value];
            field.textContent = '';
            if (!it) { field.appendChild(el('span', 'card-picker_field-text', '—')); return; }
            field.appendChild(icon(it.icon));
            var text = el('span', 'card-picker_field-text', it.title);
            var path = pathOf(it);
            if (path) text.appendChild(el('span', 'card-picker_path', path));
            field.appendChild(text);
        }

        function renderPills() {
            pills.textContent = '';
            var all = el('button', 'card-picker_pill', labels.all_types || 'All');
            all.type = 'button';
            all.setAttribute('aria-pressed', Object.keys(activeTypes).length ? 'false' : 'true');
            all.addEventListener('click', function () { activeTypes = {}; renderPills(); renderList(); });
            pills.appendChild(all);
            typeKeys.forEach(function (t) {
                var b = el('button', 'card-picker_pill', types[t].label);
                b.type = 'button';
                b.appendChild(el('span', 'card-picker_pill-count', String(types[t].count)));
                b.setAttribute('aria-pressed', activeTypes[t] ? 'true' : 'false');
                b.addEventListener('click', function () {
                    if (activeTypes[t]) delete activeTypes[t]; else activeTypes[t] = true;
                    renderPills(); renderList();
                });
                pills.appendChild(b);
            });
        }

        function renderList() {
            var filtered = Object.keys(activeTypes).length > 0 || query !== '';
            var q = query.toLowerCase(), hasTypes = Object.keys(activeTypes).length > 0;
            var match = {}, show = {}, matches = 0;

            items.forEach(function (it) {
                var ok = (!hasTypes || activeTypes[it.type]) && (q === '' || it.title.toLowerCase().indexOf(q) !== -1);
                if (!filtered) ok = true;
                if (ok) {
                    match[it.ref_id] = true; matches++;
                    show[it.ref_id] = true;
                    var p = byId[String(it.parent)];
                    while (p) { show[p.ref_id] = true; p = byId[String(p.parent)]; }
                }
            });
            // the current selection never disappears from the list
            var cur = byId[select.value];
            if (cur) show[cur.ref_id] = true;

            list.textContent = '';
            items.forEach(function (it) {
                if (!show[it.ref_id]) return;
                var selectable = !!match[it.ref_id] || (cur && cur.ref_id === it.ref_id);
                var li = el('li', 'card-picker_row');
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', cur && cur.ref_id === it.ref_id ? 'true' : 'false');
                li.style.paddingLeft = (8 + it.depth * 18) + 'px';
                li.appendChild(icon(it.icon));
                li.appendChild(el('span', 'card-picker_row-title', it.title));
                if (it.date) li.appendChild(el('span', 'card-picker_row-date', it.date));
                if (selectable) {
                    li.tabIndex = -1;
                    li.setAttribute('data-id', String(it.ref_id));
                } else {
                    li.setAttribute('aria-disabled', 'true');
                }
                list.appendChild(li);
            });
            if (!matches) list.appendChild(el('li', 'card-picker_empty', labels.no_matching_objects || ''));
            status.textContent = (labels.objects_shown || '%s').replace('%s', String(matches));
        }

        function selectable() { return Array.prototype.slice.call(list.querySelectorAll('[data-id]')); }

        function open() {
            if (isOpen) return;
            isOpen = true;
            panel.hidden = false;
            field.setAttribute('aria-expanded', 'true');
            renderList();
            var s = list.querySelector('[aria-selected="true"]');
            if (s) s.scrollIntoView({ block: 'nearest' });
            search.focus();
        }

        function close(refocus) {
            if (!isOpen) return;
            isOpen = false;
            panel.hidden = true;
            field.setAttribute('aria-expanded', 'false');
            if (refocus) field.focus();
        }

        function pick(id) {
            if (select.value !== id) {
                select.value = id;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            renderField();
            close(true);
        }

        field.addEventListener('click', function () { isOpen ? close(false) : open(); });
        field.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); open(); }
        });
        search.addEventListener('input', function () { query = search.value.trim(); renderList(); });
        list.addEventListener('click', function (e) {
            var row = e.target.closest('[data-id]');
            if (row) pick(row.getAttribute('data-id'));
        });

        panel.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
            var rows = selectable(), i = rows.indexOf(document.activeElement);
            if (e.key === 'Enter' && i !== -1) { e.preventDefault(); pick(rows[i].getAttribute('data-id')); return; }
            if (e.key === ' ' && i !== -1) { e.preventDefault(); pick(rows[i].getAttribute('data-id')); return; }
            if (!rows.length) return;
            var inList = i !== -1, target = null;
            if (e.key === 'ArrowDown') target = rows[inList ? Math.min(i + 1, rows.length - 1) : 0];
            else if (e.key === 'ArrowUp') {
                if (inList && i === 0) { search.focus(); e.preventDefault(); return; }
                target = inList ? rows[i - 1] : null;
            }
            else if (e.key === 'Home' && inList) target = rows[0];
            else if (e.key === 'End' && inList) target = rows[rows.length - 1];
            if (target) { e.preventDefault(); target.focus(); }
        });

        document.addEventListener('pointerdown', function (e) {
            if (isOpen && !root.contains(e.target)) close(false);
        });
        // the value may be changed from outside
        select.addEventListener('change', renderField);

        select.hidden = true;
        select.style.setProperty('display', 'none', 'important');
        renderField();
        renderPills();
    }

    function initAll() {
        document.querySelectorAll('[data-card-picker]').forEach(init);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAll);
    else initAll();
})();
