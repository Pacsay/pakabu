/** Ein Abruf versorgt alle Widgets, auch wenn einzelne Messreihen gerade fehlen. */
(() => {
    const main = document.querySelector('.hems-main');
    const status = document.querySelector('.hems-status');
    const maxAge = 135; // Drei Intervalle der langsameren Symcon-Instanz (45 s).
    let timer;
    let pending = false;

    /** Für S9 zählt auch ein leerer Heartbeat. Die Serverzeit vermeidet Abweichungen der Geräteuhr. */
    function showConnections(data) {
        const labels = [];
        for (const item of status.querySelectorAll('[data-source]')) {
            const source = item.dataset.source;
            const received = data?.connections?.[source]?.received;
            const age = data?.timestamp - received;
            const current = age >= 0 && age <= maxAge;
            let message = data ? 'Noch keine Meldung' : 'Abruf fehlgeschlagen';
            item.dataset.state = 'unknown';
            if (received) {
                item.dataset.state = current ? 'current' : 'late';
                message = (current ? 'Aktuell' : 'Überfällig') + ' · ' + new Date(received * 1000).toLocaleString('de-DE');
            }
            const label = item.textContent + ' – ' + message;
            document.getElementById(source + '-info').textContent = label;
            labels.push(label);
        }
        status.setAttribute('aria-label', labels.join(', '));
    }

    /** Erst nach der Antwort weiterplanen, damit ein langsamer Abruf keinen neueren Stand überschreibt. */
    async function refresh() {
        clearTimeout(timer);
        if (document.hidden || pending) return;
        pending = true;
        let snapshot = null;
        try {
            const response = await fetch(main.dataset.url, { cache: 'no-store', signal: AbortSignal.timeout(10000) });
            if (response.status === 401 || response.status === 403) {
                // Vano prüft beim Seitenaufruf die Berechtigung und erhält das Rücksprungziel.
                location.reload();
                return;
            }
            const data = response.ok && await response.json();
            if (data?.success && data.widgets && Number.isInteger(data.timestamp)) snapshot = data;
        } catch {
            // Der letzte Verlauf bleibt bei einem Netzfehler sichtbar.
        } finally {
            pending = false;
        }
        if (!document.hidden) timer = setTimeout(refresh, 10000);
        showConnections(snapshot);
        main.dispatchEvent(new CustomEvent('hems:update', { detail: { snapshot, maxAge } }));
    }

    document.addEventListener('visibilitychange', refresh);
    refresh();
})();
