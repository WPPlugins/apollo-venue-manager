(() => {
  const nodes = [...document.querySelectorAll('.avm-live-status[data-avm-url]')];
  let busy = false;
  async function refresh() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      const groups = new Map();
      for (const node of nodes) {
        const url = node.dataset.avmUrl;
        if (!groups.has(url)) groups.set(url, []);
        groups.get(url).push(node);
      }
      await Promise.all([...groups].map(async ([url, targets]) => {
        try {
          const response = await fetch(url, {cache: 'no-store', credentials: 'same-origin'});
          if (!response.ok) throw new Error('Status unavailable');
          const data = await response.json();
          if (typeof data.html !== 'string' || !data.html) throw new Error('Status unavailable');
          for (const node of targets) {
            if (node.innerHTML !== data.html) node.innerHTML = data.html;
          }
        } catch {
          for (const node of targets) node.textContent = node.dataset.avmUnavailable;
        }
      }));
    } finally { busy = false; }
  }
  if (!nodes.length) return;
  refresh();
  window.setInterval(refresh, 60000);
  document.addEventListener('visibilitychange', refresh);
})();
