(() => {
    'use strict';
    const el = id => document.getElementById('apolvema_exception_' + id);
    const raw = document.getElementById('apolvema_exceptions_input');
    const add = document.getElementById('apolvema_add_exception');
    if (!raw || !add || typeof apolvemaExceptions === 'undefined') return;
    const date = el('date'), closed = el('closed'), list = el('list'), status = el('status');
    const fields = ['start', 'end', 'start2', 'end2'].map(el);
    const rows = new Map();
    for (const line of raw.value.split(/\r?\n/)) {
        if (!line.trim()) continue;
        const match = line.match(/^(\d{4}-\d{2}-\d{2}) (closed|\d{2}:\d{2}-\d{2}:\d{2}(?:,\d{2}:\d{2}-\d{2}:\d{2})?)$/);
        if (!match || rows.has(match[1])) return;
        rows.set(match[1], match[2]);
    }
    el('raw').hidden = true;
    function toggle() {
        el('periods').hidden = closed.checked;
        fields.forEach(field => { field.disabled = closed.checked; });
    }
    function render() {
        list.replaceChildren();
        [...rows.entries()].sort((a,b) => a[0].localeCompare(b[0])).forEach(([day, hours]) => {
            const li = document.createElement('li');
            li.append(document.createTextNode(day + ' — ' + (hours === 'closed' ? apolvemaExceptions.closed : hours) + ' '));
            const edit = document.createElement('button');
            edit.type = 'button'; edit.className = 'button'; edit.textContent = apolvemaExceptions.edit;
            edit.setAttribute('aria-label', apolvemaExceptions.edit + ' ' + day);
            edit.addEventListener('click', () => {
                date.value = day;
                closed.checked = hours === 'closed';
                const times = closed.checked ? [] : hours.split(/[-,]/);
                fields.forEach((field,i) => { field.value = times[i] || ''; });
                toggle(); date.focus();
            });
            const remove = document.createElement('button');
            remove.type = 'button'; remove.className = 'button'; remove.textContent = apolvemaExceptions.remove;
            remove.setAttribute('aria-label', apolvemaExceptions.remove + ' ' + day);
            remove.addEventListener('click', () => {
                rows.delete(day); sync(); status.textContent = apolvemaExceptions.removed; date.focus();
            });
            li.append(edit, document.createTextNode(' '), remove);
            list.append(li);
        });
    }
    function sync() {
        raw.value = [...rows.entries()].sort((a,b) => a[0].localeCompare(b[0])).map(([day,hours]) => day + ' ' + hours).join('\n');
        render();
    }
    closed.addEventListener('change', toggle);
    add.addEventListener('click', () => {
        const [a,b,c,d] = fields.map(field => field.value);
        const valid = value => /^([01]\d|2[0-3]):[0-5]\d$/.test(value);
        if (!date.value || !date.checkValidity() || (!closed.checked && (!valid(a) || !valid(b) || a >= b || ((c || d) && (!valid(c) || !valid(d) || c >= d || c < b))))) {
            status.textContent = apolvemaExceptions.invalid; return;
        }
        rows.set(date.value, closed.checked ? 'closed' : a + '-' + b + (c ? ',' + c + '-' + d : ''));
        sync(); status.textContent = apolvemaExceptions.updated;
    });
    toggle(); render();
})();
