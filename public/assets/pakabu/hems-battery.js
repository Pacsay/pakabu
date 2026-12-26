(() => {
    const battery = document.querySelector('.hems-battery');
    const meter = battery.querySelector('.battery-case');
    const soc = battery.querySelector('.battery-soc');
    const power = battery.querySelector('.battery-power');
    const remaining = battery.querySelector('.battery-remaining');

    /** Nur abgeschlossene 5-%-Schritte füllen, den Sollwert unabhängig davon positionieren. */
    function showCharge(percent, target) {
        soc.textContent = percent == null ? '– %' : percent.toLocaleString('de-DE') + ' %';
        const label = percent == null ? 'Ladestand unbekannt' : 'Ladestand ' + soc.textContent;
        const description = target == null ? label : label + ', Soll ' + target + ' %';
        meter.title = description;
        meter.setAttribute('aria-label', description);
        battery.dataset.level = percent == null ? 'unknown' : percent < 10 ? 'red' : percent < 25 ? 'orange' : percent < 80 ? 'blue' : 'green';
        const filled = Math.floor(percent / 5);
        for (let i = 0; i < meter.children.length; i++) {
            meter.children[i].classList.toggle('filled', i >= meter.children.length - filled);
        }
        meter.toggleAttribute('data-target', target != null);
        if (target != null) meter.style.setProperty('--target', target / 100);
    }

    /** Fehlende oder alte Messwerte dürfen keinen Stillstand oder eine Ladeplanung vortäuschen. */
    function showBattery({ detail: { snapshot, maxAge } }) {
        const data = snapshot?.widgets.battery;
        const current = data && snapshot.timestamp - data.timestamp <= maxAge;
        showCharge(current ? data.soc : null, current ? data.targetSoc : null);
        const watts = current ? data.watts : null;
        power.dataset.flow = watts == null ? 'unknown' : watts > 0 ? 'charge' : watts < 0 ? 'discharge' : 'idle';
        power.querySelector('strong').textContent = watts == null ? '– W' : watts.toLocaleString('de-DE') + ' W';

        const minutes = current ? data.remainingMinutes : null;
        remaining.hidden = minutes == null;
        remaining.textContent = minutes == null ? '' : 'min. ' + Math.floor(minutes / 60) + ':' + String(minutes % 60).padStart(2, '0') + ' h';
    }

    document.querySelector('.hems-main').addEventListener('hems:update', showBattery);
})();
