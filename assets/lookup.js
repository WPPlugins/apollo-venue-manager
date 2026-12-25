(() => {
    'use strict';
    function init() {
    const input = document.getElementById('apolvema_lookup_query');
    if (!input || input.dataset.avmBound || !window.apolvemaLookup) return;
    input.dataset.avmBound = '1';
    const results = document.getElementById('apolvema_lookup_results');
    const status = document.getElementById('apolvema_lookup_status');
    let timer, controller, generation = 0, lastRequest = 0;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        if (controller) controller.abort();
        const current = ++generation;
        results.replaceChildren();
        status.textContent = '';
        const query = input.value.trim();
        if (query.length < 3) return;
        timer = setTimeout(async () => {
            controller = new AbortController();
            lastRequest = Date.now();
            status.textContent = apolvemaLookup.searching;
            try {
                const body = new URLSearchParams({action: 'apolvema_lookup', venue_id: apolvemaLookup.id, nonce: apolvemaLookup.nonce, query});
                const response = await fetch(apolvemaLookup.url, {method: 'POST', credentials: 'same-origin', body, signal: controller.signal});
                const payload = await response.json();
                if (current !== generation) return;
                if (!response.ok || !payload.success || !Array.isArray(payload.data)) {
                    status.textContent = apolvemaLookup.errors?.[payload.data?.code] || apolvemaLookup.error;
                    return;
                }
                status.textContent = payload.data.length ? apolvemaLookup.choose : apolvemaLookup.empty;
                payload.data.forEach(item => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'button';
                    button.textContent = item.address;
                    button.addEventListener('click', () => {
                        ['apolvema_address', 'apolvema_map_lat', 'apolvema_map_lng'].forEach((id, index) => {
                            const field = document.getElementById(id);
                            if (field) {
                                field.value = [item.address, item.lat, item.lng][index];
                                field.dispatchEvent(new Event('change', {bubbles: true}));
                            }
                        });
                        input.value = item.address;
                        results.replaceChildren();
                        status.textContent = apolvemaLookup.selected;
                        input.focus();
                    });
                    const li = document.createElement('li');
                    li.append(button);
                    results.append(li);
                });
            } catch (error) {
                if (current === generation && error.name !== 'AbortError') status.textContent = apolvemaLookup.error;
            }
        }, Math.max(400, 1100 - (Date.now() - lastRequest)));
    });
    }
    init();
    const observer = new MutationObserver(init);
    observer.observe(document.body, {childList: true, subtree: true});
})();
