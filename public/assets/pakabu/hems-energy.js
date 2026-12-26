/** Das Energiewidget verwendet ausschließlich das gemeinsame Minutenfenster von PHP. */
(() => {
    const info = document.getElementById('energy-info');
    const pointCount = 12;
    const lines = [
        ['solar', 'Solarproduktion', 'area'],
        ['consumption', 'Hausverbrauch', 'area'],
        ['grid', 'Netzleistung', 'area'],
        ['battery', 'Hausbatterie', 'line'],
        ['ev', 'EV-Ladeleistung', 'line']
    ];
    let chart;
    let lastEnd = 0;

    const options = {
        chart: {
            type: 'area', height: '100%', parentHeightOffset: 0, fontFamily: 'Poppins, sans-serif',
            toolbar: { show: false }, zoom: { enabled: false },
            animations: { easing: 'linear', dynamicAnimation: { speed: 1000 } }
        },
        colors: ['green', 'red', 'gray', 'orange', 'blue'].map(
            name => getComputedStyle(document.documentElement).getPropertyValue('--hems-' + name).trim()
        ),
        dataLabels: {
            enabled: true,
            avoidOverlap: { hide: true },
            style: {
                fontSize: '10px',
                fontWeight: 400
            },
            background: {
                padding: 5,
                borderWidth: 0,
                opacity: 0.9
            }
        },
        stroke: {
            curve: ['monotoneCubic', 'monotoneCubic', 'monotoneCubic', 'monotoneCubic', 'stepline'],
            width: [1, 1, 3, 2, 1], dashArray: [0, 0, 0, 5, 0]
        },
        fill: {
            type: ['gradient', 'gradient', 'solid', 'solid', 'solid'],
            opacity: [1, 1, 0.15, 1, 1],
            gradient: {
                type: 'vertical',
                shadeIntensity: 0,
                inverseColors: false,
                opacityFrom: [0, 0.5],
                opacityTo: [0.5, 0],
                stops: [0, 100]
            }
        },
        xaxis: {
            type: 'datetime',
            labels: { datetimeUTC: false, format: 'HH:mm' }, tooltip: { enabled: false }
        },
        yaxis: { labels: { formatter: formatWatts } },
        tooltip: { shared: true, intersect: false, x: { format: 'HH:mm' } },
        responsive: [
        {
            breakpoint: 960,
            options: {
                yaxis: { labels: { show: false } }
            }
        },
        {
            breakpoint: 640,
            options: {
                yaxis: { labels: { show: false } },
                dataLabels: {
                    formatter: (value, { dataPointIndex }) =>
                        (pointCount - 1 - dataPointIndex) % 2 === 0
                            ? value : ''
                }
            }
        }
    ],
    };

    /** Die Zeitachse von ApexCharts erwartet Millisekunden. Symcon liefert Sekunden. */
    function chartPoint([seconds, watts]) {
        return [seconds * 1000, watts];
    }

    /** Dieselbe Leistungsangabe für Achse und Tooltip, ohne Datenlücken als 0 W auszugeben. */
    function formatWatts(value) {
        return value == null ? '–' : Math.round(value).toLocaleString('de-DE') + ' W';
    }

    /** Status bei jedem Abruf prüfen. Nachberechnete Werte mit der nächsten Minute übernehmen. */
    function showEnergy({ detail }) {
        const { snapshot, maxAge } = detail;
        const energy = snapshot?.widgets.energy;
        const end = energy?.window?.end;
        const stale = end && snapshot.timestamp - end > maxAge;
        info.toggleAttribute('data-warning', !snapshot || Boolean(stale));
        if (!snapshot) info.textContent = 'Abruf fehlgeschlagen.';
        else if (!end) info.textContent = 'Warte auf Messwerte …';
        else if (stale) info.textContent = 'Veraltete Daten · Stand ' + new Date(end * 1000).toLocaleString('de-DE');
        else info.textContent = '';

        if (!end || end <= lastEnd) return;
        const series = [];
        for (const [key, name, type] of lines) {
            if (!Array.isArray(energy[key]?.data)) return;
            const data = energy[key].data.slice(-pointCount).map(chartPoint);

            // Wallbox nur anzeigen, solange sie im sichtbaren Zeitraum Leistung aufweist.
            if (key === 'ev' && data.every(([, watts]) => watts === 0)) continue;

            series.push({ name, type, data });
        }
        if (chart) {
            chart.updateSeries(series);
        } else {
            options.xaxis.range = (pointCount - 1) * 60000;
            chart = new ApexCharts(document.getElementById('energy-chart'), { ...options, series });
            chart.render();
        }
        lastEnd = end;
    }

    document.querySelector('.hems-main').addEventListener('hems:update', showEnergy);
})();
