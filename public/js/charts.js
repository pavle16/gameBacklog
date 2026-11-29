// Draws every <canvas data-chart="..."> on the page with Chart.js (loaded from the CDN before this file).
// PHP puts the data into the attribute with json_encode – no extra request, no fetch().
// Format: {"type": "bar" | "line", "label": "...", "labels": ["nov 2026", ...], "values": [3, 0, ...]}
(function () {
    if (typeof Chart === 'undefined') return;    // CDN not reachable -> the tables still show the numbers

    // Colors and font from the CSS variables in style.css, so the chart matches the site
    const css    = getComputedStyle(document.documentElement);
    const accent = css.getPropertyValue('--mustard').trim();
    const grid   = css.getPropertyValue('--ink-3').trim();
    Chart.defaults.color       = css.getPropertyValue('--paper-dim').trim();
    Chart.defaults.font.family = css.getPropertyValue('--font-mono').trim();

    document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
        const data = JSON.parse(canvas.dataset.chart);

        new Chart(canvas, {
            type: data.type,
            data: {
                labels: data.labels,
                datasets: [{
                    label: data.label,
                    data: data.values,
                    backgroundColor: accent,
                    borderColor: accent,
                    tension: 0.3                          // slightly rounded line (ignored by bar charts)
                }]
            },
            options: {
                maintainAspectRatio: false,               // height comes from .chart-box in CSS
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: grid } },   // whole numbers only
                    x: { grid: { display: false } }
                }
            }
        });
    });
})();
