(() => {
    const status = document.getElementById('status');
    let busy = false;
    async function refresh() {
        if (busy) return;
        busy = true;
        try {
            const r = await fetch('/mobile-admin/summary', {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!r.ok || r.redirected) throw Error();
            const d = await r.json();
            const values = {
                ...d.counts,
                quotations: d.quotations,
                orders: d.orders,
                tickets: d.tickets,
            };
            document.querySelectorAll('[data-metric]').forEach((e) => {
                const n = values[e.dataset.metric];
                e.textContent =
                    Number.isSafeInteger(n) && n >= 0 ? String(n) : '—';
            });
            status.textContent =
                'Updated ' + new Date(d.as_of).toLocaleString();
        } catch {
            document
                .querySelectorAll('[data-metric]')
                .forEach((e) => (e.textContent = '—'));
            status.textContent =
                'Live data unavailable. Check connection or sign in again.';
        } finally {
            busy = false;
        }
    }
    document.getElementById('refresh').addEventListener('click', refresh);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });
    window.addEventListener('pageshow', refresh);
    setInterval(() => {
        if (!document.hidden) refresh();
    }, 60000);
    refresh();
})();
