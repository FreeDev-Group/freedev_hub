import {
    BarController, BarElement, CategoryScale, Chart, Filler, Legend, LinearScale,
    LineController, LineElement, PointElement, Tooltip,
} from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, Filler, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip);

const PALETTE = ['#2563EB', '#10B981', '#F59E0B', '#8B5CF6', '#EF4444'];

function themeColors() {
    const dark = document.documentElement.classList.contains('dark');

    return {
        text: dark ? '#a1a1aa' : '#71717a',
        grid: dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)',
    };
}

/**
 * Alpine component: <div x-data="hubChart(@js($config))"><canvas x-ref="canvas"></canvas></div>
 * config: { type: 'line'|'bar', labels: [], datasets: [{ label, data }], max?: number, suffix?: string, stacked?: bool }
 */
window.hubChart = (config) => ({
    instance: null,
    observer: null,

    init() {
        this.render();
        // Re-render when the light/dark appearance changes.
        this.observer = new MutationObserver(() => this.render());
        this.observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    },

    destroy() {
        this.observer?.disconnect();
        this.instance?.destroy();
    },

    render() {
        this.instance?.destroy();
        const colors = themeColors();
        const suffix = config.suffix ?? '';
        const line = config.type === 'line';

        this.instance = new Chart(this.$refs.canvas, {
            type: config.type,
            data: {
                labels: config.labels,
                datasets: config.datasets.map((dataset, i) => ({
                    ...dataset,
                    borderColor: PALETTE[i % PALETTE.length],
                    backgroundColor: line ? PALETTE[i % PALETTE.length] + '1a' : PALETTE[i % PALETTE.length],
                    borderWidth: line ? 2 : 0,
                    borderRadius: line ? 0 : 4,
                    pointRadius: line ? 3 : 0,
                    tension: 0.3,
                    fill: line && config.datasets.length === 1,
                    spanGaps: true,
                })),
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: config.datasets.length > 1, labels: { color: colors.text, boxWidth: 10, boxHeight: 10 } },
                    tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${ctx.formattedValue}${suffix}` } },
                },
                scales: {
                    x: { stacked: !! config.stacked, ticks: { color: colors.text }, grid: { display: false } },
                    y: {
                        stacked: !! config.stacked,
                        beginAtZero: true,
                        max: config.max,
                        ticks: { color: colors.text, precision: 0 },
                        grid: { color: colors.grid },
                    },
                },
            },
        });
    },
});
