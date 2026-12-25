(() => {
    'use strict';
    if (!navigator.clipboard || !navigator.clipboard.writeText) return;
    document.querySelectorAll('.apollo-admin-copy').forEach(group => {
        const button = group.querySelector('button');
        const code = group.querySelector('code');
        const status = group.querySelector('[role="status"]');
        if (!button || !code || !status || !group.dataset.copied || !group.dataset.failed || group.dataset.apolloBound) return;
        group.dataset.apolloBound = '1';
        button.hidden = false;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(code.textContent);
                status.textContent = group.dataset.copied;
                button.textContent = group.dataset.copied;
            } catch (_) {
                status.textContent = group.dataset.failed;
            }
        });
    });
})();
