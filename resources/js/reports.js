import ApexCharts from 'apexcharts';

const data = JSON.parse(document.getElementById('report-data').textContent);

const volumeMax = Math.max(1, ...data.volume.created, ...data.volume.resolved);

const baseOptions = {
    chart: { fontFamily: 'inherit', toolbar: { show: false }, parentHeightOffset: 0 },
    dataLabels: { enabled: false },
    grid: { strokeDashArray: 4 },
    legend: { position: 'bottom' },
};

new ApexCharts(document.getElementById('chart-volume'), {
    ...baseOptions,
    chart: { ...baseOptions.chart, type: 'area', height: 280 },
    series: [
        { name: data.labels.created, data: data.volume.created },
        { name: data.labels.resolved, data: data.volume.resolved },
    ],
    xaxis: { categories: data.volume.labels, tickAmount: Math.min(data.volume.labels.length, 10), labels: { rotate: 0 } },
    yaxis: { min: 0, tickAmount: Math.min(volumeMax, 5), labels: { formatter: (value) => Math.round(value) } },
    stroke: { width: 2, curve: 'smooth' },
    fill: { opacity: 0.16, type: 'solid' },
    colors: ['#066fd1', '#2fb344'],
}).render();

new ApexCharts(document.getElementById('chart-priority'), {
    ...baseOptions,
    chart: { ...baseOptions.chart, type: 'donut', height: 260 },
    series: Object.values(data.priority),
    labels: Object.keys(data.priority),
    colors: ['#9ba9be', '#4299e1', '#f76707', '#d63939'],
}).render();

new ApexCharts(document.getElementById('chart-category'), {
    ...baseOptions,
    chart: { ...baseOptions.chart, type: 'bar', height: 260 },
    series: [{ name: data.labels.tickets, data: data.category.map((row) => row.total) }],
    xaxis: { categories: data.category.map((row) => row.name) },
    plotOptions: { bar: { horizontal: true, borderRadius: 3, barHeight: '60%' } },
    colors: ['#066fd1'],
}).render();

new ApexCharts(document.getElementById('chart-backlog'), {
    ...baseOptions,
    chart: { ...baseOptions.chart, type: 'line', height: 260 },
    series: [{ name: data.labels.open, data: data.backlog.open }],
    xaxis: { categories: data.backlog.labels, tickAmount: Math.min(data.backlog.labels.length, 6), labels: { rotate: 0 } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => Math.round(value) } },
    stroke: { width: 2, curve: 'straight' },
    markers: { size: 0, hover: { size: 5 } },
    legend: { show: false },
    colors: ['#f59f00'],
}).render();

// Apex draws heatmap rows bottom-up, so reverse to put Monday at the top. A single blue hue, light to dark.
const hoursMax = Math.max(1, ...data.hours.flatMap((row) => row.data));
const isDark = document.documentElement.dataset.bsTheme === 'dark';
const surface = getComputedStyle(document.body).getPropertyValue('--tblr-bg-surface').trim() || (isDark ? '#182433' : '#ffffff');
new ApexCharts(document.getElementById('chart-hours'), {
    ...baseOptions,
    chart: { ...baseOptions.chart, type: 'heatmap', height: 260 },
    series: [...data.hours].reverse().map((row) => ({
        name: row.name,
        data: row.data.map((count, hour) => ({ x: String(hour).padStart(2, '0'), y: count })),
    })),
    stroke: { width: 2, colors: [surface] },
    legend: { show: false },
    xaxis: { labels: { rotate: 0, formatter: (value) => (Number(value) % 3 === 0 ? value : '') }, tooltip: { enabled: false } },
    tooltip: { y: { formatter: (value) => `${value} ${data.labels.tickets.toLowerCase()}` } },
    plotOptions: {
        heatmap: {
            radius: 2,
            enableShades: false,
            colorScale: {
                ranges: [
                    { from: 0, to: 0, color: isDark ? '#22324a' : '#eef3f9' },
                    { from: 1, to: Math.ceil(hoursMax * 0.25), color: '#b9d3f0' },
                    { from: Math.ceil(hoursMax * 0.25) + 1, to: Math.ceil(hoursMax * 0.5), color: '#6fa6e3' },
                    { from: Math.ceil(hoursMax * 0.5) + 1, to: Math.ceil(hoursMax * 0.75), color: '#2f7fd8' },
                    { from: Math.ceil(hoursMax * 0.75) + 1, to: hoursMax, color: '#0a4f9c' },
                ],
            },
        },
    },
}).render();
