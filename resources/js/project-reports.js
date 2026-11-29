import ApexCharts from 'apexcharts';

/**
 * Project reports: the burndown (with ideal and scope lines) and weekly velocity.
 * Both charts can switch between counting tasks and story points.
 */
const data = JSON.parse(document.getElementById('project-report-data').textContent);
const { labels } = data;

const colors = { remaining: '#066fd1', ideal: '#9ba9be', scope: '#f76707' };

const baseOptions = {
    chart: { fontFamily: 'inherit', toolbar: { show: false }, parentHeightOffset: 0, animations: { enabled: false } },
    dataLabels: { enabled: false },
    grid: { strokeDashArray: 4 },
    legend: { position: 'bottom' },
};

const integerAxis = (max) => ({
    min: 0,
    forceNiceScale: true,
    tickAmount: Math.max(1, Math.min(Math.ceil(max), 5)),
    labels: { formatter: (value) => Math.round(value * 10) / 10 },
});

const burndownSeries = (unit) => {
    const series = [
        { name: labels.remaining, type: 'area', data: data.burndown[unit].remaining },
        { name: labels.scope, type: 'line', data: data.burndown[unit].scope },
    ];

    if (data.burndown[unit].ideal) {
        series.splice(1, 0, { name: labels.ideal, type: 'line', data: data.burndown[unit].ideal });
    }

    return series;
};

const burndownMax = (unit) => Math.max(1, ...data.burndown[unit].scope.filter((value) => value !== null), ...(data.burndown[unit].ideal ?? []));

const velocitySeries = (unit) => [{ name: labels[unit], data: data.velocity[unit] }];

let burndown = null;

if (data.burndown) {
    const hasIdeal = data.burndown.tasks.ideal !== null;

    burndown = new ApexCharts(document.getElementById('chart-burndown'), {
        ...baseOptions,
        chart: { ...baseOptions.chart, type: 'line', height: 320 },
        series: burndownSeries('tasks'),
        colors: hasIdeal ? [colors.remaining, colors.ideal, colors.scope] : [colors.remaining, colors.scope],
        stroke: { width: 2, curve: 'straight', dashArray: hasIdeal ? [0, 6, 2] : [0, 2] },
        fill: { type: 'solid', opacity: hasIdeal ? [0.14, 1, 1] : [0.14, 1] },
        markers: { size: 0, hover: { size: 5 } },
        xaxis: {
            categories: data.burndown.labels,
            tickAmount: Math.min(data.burndown.labels.length, 10),
            labels: { rotate: 0, hideOverlappingLabels: true },
            tooltip: { enabled: false },
        },
        yaxis: integerAxis(burndownMax('tasks')),
        tooltip: { shared: true, intersect: false },
        annotations: data.burndown.labels.includes(data.burndown.today)
            ? { xaxis: [{ x: data.burndown.today, borderColor: '#667382', strokeDashArray: 0, label: { text: labels.today, orientation: 'horizontal', style: { background: '#667382', color: '#fff' } } }] }
            : {},
    });
    burndown.render();
}

const velocity = new ApexCharts(document.getElementById('chart-velocity'), {
    ...baseOptions,
    chart: { ...baseOptions.chart, type: 'bar', height: 260 },
    series: velocitySeries('tasks'),
    colors: [colors.remaining],
    plotOptions: { bar: { borderRadius: 4, borderRadiusApplication: 'end', columnWidth: '55%' } },
    legend: { show: false },
    xaxis: { categories: data.velocity.labels, labels: { rotate: 0, hideOverlappingLabels: true } },
    yaxis: integerAxis(Math.max(1, ...data.velocity.tasks)),
    tooltip: { x: { formatter: (value) => `${labels.weekOf} ${value}` } },
});
velocity.render();

document.querySelectorAll('[data-unit-toggle] input').forEach((input) => {
    input.addEventListener('change', () => {
        const unit = input.value;

        burndown?.updateOptions({ series: burndownSeries(unit), yaxis: integerAxis(burndownMax(unit)) });
        velocity.updateOptions({ series: velocitySeries(unit), yaxis: integerAxis(Math.max(1, ...data.velocity[unit])) });
    });
});
