(() => {
    'use strict';
    function init() {
        const ids = ['apolvema_details', 'apolvema_hours', 'apolvema_exceptions', 'apolvema_map'];
        const panels = ids.map(id => document.getElementById(id));
        if (panels.some(panel => !panel)) return;
        const parent = panels[0].parentElement;
        if (!parent || panels.some(panel => panel.parentElement !== parent)) return;
        if (parent.children.length !== panels.length) return;
        const nav = document.createElement('div');
        nav.className = 'apollo-admin-editor-nav';
        nav.setAttribute('role', 'group');
        nav.setAttribute('aria-label', window.apolvemaEditor.sections);
        const buttons = panels.map(panel => {
            const heading = panel.querySelector('.hndle');
            if (!heading) return null;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'button';
            button.textContent = heading.textContent.trim();
            button.setAttribute('aria-controls', panel.id);
            button.addEventListener('click', () => select(panel));
            nav.appendChild(button);
            return button;
        });
        if (buttons.some(button => !button)) return;
        function select(active) {
            panels.forEach((panel, index) => {
                panel.classList.toggle('apollo-admin-section-hidden', panel !== active);
                buttons[index].setAttribute('aria-pressed', String(panel === active));
            });
        }
        parent.insertBefore(nav, parent.firstChild);
        parent.classList.add('apollo-admin-editor-layout');
        select(panels[0]);
        document.addEventListener('invalid', event => {
            const panel = panels.find(item => item.contains(event.target));
            if (panel) select(panel);
        }, true);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
