(() => {
    'use strict';
    const select = document.getElementById('avm-shortcode-venue');
    if (!select) return;
    const groups = document.querySelectorAll('[data-avm-shortcode]');
    const layout = document.getElementById('avm-shortcode-layout');
    const map = document.getElementById('avm-shortcode-map');
    const row = document.getElementById('avm-shortcode-map-row');
    const refresh = () => {
        const mode = layout && ['four'].includes(layout.value) ? layout.value : 'default';
        if (row) row.hidden = mode === 'default';
        if (map) map.disabled = mode === 'default';
        const preview = document.getElementById('avm-generator-preview');
        if (preview && /^[1-9][0-9]*$/.test(select.value)) {
            const url = new URL(preview.dataset.base, window.location.href);
            url.searchParams.set('venue',select.value);
            url.searchParams.set('layout',mode);
            url.searchParams.set('map',map && map.value === 'left' ? 'left' : 'right');
            if (preview.src !== url.href) preview.src = url.href;
        }
        if (!/^[1-9][0-9]*$/.test(select.value)) return;
        groups.forEach(group => {
            const code = group.querySelector('code');
            const button = group.querySelector('button');
            const status = group.querySelector('[role="status"]');
            if (code) {
                const extra = group.dataset.avmShortcode === 'apollo_venue' && mode !== 'default' ? ' layout="' + mode + '" map="' + (map && map.value === 'left' ? 'left' : 'right') + '"' : '';
                code.textContent = '[' + group.dataset.avmShortcode + ' id="' + select.value + '"' + extra + ']';
            }
            if (button) {
                if (!button.dataset.originalLabel) button.dataset.originalLabel = button.textContent;
                button.textContent = button.dataset.originalLabel;
            }
            if (status) status.textContent = '';
        });
    };
    [select, layout, map].filter(Boolean).forEach(control => control.addEventListener('change', refresh));
    groups.forEach(group => {
        const button = group.querySelector('button');
        if (button) button.dataset.originalLabel = button.textContent;
    });
    document.querySelectorAll('[data-avm-device]').forEach(button => button.addEventListener('click', () => {
        const preview = document.getElementById('avm-generator-preview');
        if (!preview) return;
        const widths = {desktop:'1280px',tablet:'768px',mobile:'375px'};
        preview.style.width = widths[button.dataset.avmDevice] || widths.desktop;
        document.querySelectorAll('[data-avm-device]').forEach(b => b.setAttribute('aria-pressed',String(b === button)));
    }));
    refresh();
})();
