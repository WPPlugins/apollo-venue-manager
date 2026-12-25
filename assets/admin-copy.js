(() => {
    'use strict';
    if (!navigator.clipboard || !navigator.clipboard.writeText) return;
    document.querySelectorAll('.apollo-admin-copy').forEach(group => {
        const button = group.querySelector('button');
        const code = group.querySelector('code');
        const status = group.querySelector('[role="status"]');
        if (!button || !code || !status) return;
        button.hidden = false;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(code.textContent);
                status.textContent = window.apolvemaCopy.copied;
                button.textContent = window.apolvemaCopy.copied;
            } catch (_) {
                status.textContent = window.apolvemaCopy.failed;
            }
        });
    });
})();
