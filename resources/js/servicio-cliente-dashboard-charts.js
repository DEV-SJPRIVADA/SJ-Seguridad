import ApexCharts from 'apexcharts';
import { BRAND_BLUE, DONUT_COLORS, sharedChart } from './charts/apex-defaults';

const chartInstances = {};

function destroyChart(key) {
    if (chartInstances[key]) {
        chartInstances[key].destroy();
        chartInstances[key] = null;
    }
}

function numericLabels(enabled) {
    return {
        enabled,
        offsetY: -8,
        style: {
            fontSize: '11px',
            fontWeight: 700,
            colors: ['#0f172a'],
        },
        background: { enabled: false },
        formatter(value) {
            const n = Number(value);

            return Number.isFinite(n) ? n.toLocaleString('es-CO') : '';
        },
    };
}

/**
 * Alto real (px) del contenedor del gráfico.
 * Apex interpreta `height: '100%'` contra el padre; en el panel de recurrencia ese
 * padre también contiene la lista de clientes, así que el SVG crecía demás y la
 * tabla se dibujaba sobre las barras. Con píxeles, el canvas mide exactamente su caja.
 */
function resolveChartHeight(el, fallback) {
    const measured = Math.round(el.clientHeight);

    return measured > 0 ? measured : fallback;
}

function renderBars(key, elementId, payload, color) {
    const el = document.querySelector(elementId);
    if (!el) {
        return;
    }

    const height = resolveChartHeight(el, 260);

    destroyChart(key);
    const labels = payload?.labels?.length ? payload.labels : ['Sin datos'];
    const series = payload?.labels?.length ? payload.data.map(Number) : [0];
    const hasValues = series.some((value) => Number(value) > 0);

    chartInstances[key] = new ApexCharts(el, {
        ...sharedChart,
        chart: { ...sharedChart.chart, type: 'bar', height, parentHeightOffset: 0 },
        series: [{ name: 'Casos', data: series }],
        plotOptions: {
            bar: {
                horizontal: false,
                borderRadius: 6,
                columnWidth: '48%',
                dataLabels: { position: 'top' },
            },
        },
        colors: [color],
        dataLabels: numericLabels(hasValues),
        grid: { ...sharedChart.grid, padding: { top: 18, right: 8, left: 4, bottom: 0 } },
        xaxis: { categories: labels, labels: { style: { fontSize: '11px' } } },
        yaxis: { min: 0, forceNiceScale: true, labels: { style: { fontSize: '11px' } } },
        legend: { show: false },
    });
    chartInstances[key].render();
}

/**
 * Recurrencia: barras por periodo (mes, trimestre, semestre o año) con los periodos
 * inclinados solo cuando hay muchos, para que las etiquetas no se encimen.
 */
function renderRecurrencia(elementId, payload) {
    const el = document.querySelector(elementId);
    if (!el) {
        return;
    }

    destroyChart('recurrencia');

    const labels = payload?.labels?.length ? payload.labels : ['Sin datos'];
    const series = payload?.labels?.length ? payload.data.map(Number) : [0];
    const hasValues = series.some((value) => Number(value) > 0);
    const maxValue = series.reduce((max, value) => Math.max(max, Number(value) || 0), 0);
    const manyBuckets = labels.length > 6;
    const crowdedBuckets = labels.length > 12;

    // Con etiquetas inclinadas hace falta más alto: el eje de periodos se come el área de barras.
    if (manyBuckets) {
        el.style.height = crowdedBuckets ? '260px' : '240px';
    } else {
        el.style.height = '';
    }

    // Alto en píxeles: la caja del gráfico se mide ya con el estilo aplicado y así
    // Apex no hereda el alto del panel completo (que también contiene la lista).
    const height = resolveChartHeight(el, manyBuckets ? 240 : 210);

    // Conteo de clientes: con pocos casos el eje se fija en enteros para no repetir marcas con decimales.
    const yaxisBase = {
        min: 0,
        labels: { style: { fontSize: '11px' }, formatter: (value) => Math.round(Number(value) || 0).toString() },
    };

    chartInstances.recurrencia = new ApexCharts(el, {
        ...sharedChart,
        chart: { ...sharedChart.chart, type: 'bar', height, parentHeightOffset: 0 },
        series: [{ name: 'Clientes recurrentes', data: series }],
        plotOptions: {
            bar: {
                horizontal: false,
                borderRadius: 6,
                columnWidth: '55%',
                dataLabels: { position: 'top' },
            },
        },
        colors: ['#be123c'],
        dataLabels: numericLabels(hasValues),
        grid: { ...sharedChart.grid, padding: { top: 18, right: 8, left: 4, bottom: manyBuckets ? 8 : 0 } },
        xaxis: {
            categories: labels,
            labels: {
                rotate: manyBuckets ? -35 : 0,
                rotateAlways: manyBuckets,
                hideOverlappingLabels: true,
                trim: true,
                style: { fontSize: crowdedBuckets ? '9px' : '11px' },
            },
        },
        yaxis: maxValue > 0 && maxValue <= 5
            ? { ...yaxisBase, max: maxValue, tickAmount: maxValue }
            : { ...yaxisBase, forceNiceScale: true },
        legend: { show: false },
    });
    chartInstances.recurrencia.render();
}

function boot() {
    const node = document.getElementById('servicio-cliente-dashboard-data');
    if (!node) {
        return;
    }

    const data = JSON.parse(node.textContent || '{}');
    renderBars('tipologia', '#servicio-cliente-chart-tipologia', data.tipologia, BRAND_BLUE);
    renderBars('categoria', '#servicio-cliente-chart-categoria', data.categoria, '#0d9488');
    renderBars('eficacia', '#servicio-cliente-chart-eficacia', data.eficacia, '#ca8a04');
    renderBars('fuente', '#servicio-cliente-chart-fuente', data.fuente, DONUT_COLORS[0]);
    renderRecurrencia('#servicio-cliente-chart-recurrencia', data.recurrencia);
}

document.addEventListener('DOMContentLoaded', boot);
