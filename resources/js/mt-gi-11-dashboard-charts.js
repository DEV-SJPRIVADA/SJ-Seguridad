import ApexCharts from 'apexcharts';
import {
    BRAND_BLUE,
    BRAND_NAVY,
    STATUS_NEUTRAL,
    sharedChart,
} from './charts/apex-defaults';

/**
 * Gráficos del dashboard MT-GI-11 (Calidad).
 *
 * Seis paneles en tres filas:
 *   1) evolución mensual (línea), distribución por estado (dona) y tipo de solicitud (columnas).
 *   2) proceso y tipo de documento (barras horizontales por nombres largos).
 *   3) cargo responsable (barras horizontales).
 *
 * Apex no conoce el alto del contenedor cuando `height` es '100%': las barras
 * horizontales fijan el alto en píxeles según su número de filas.
 */
const chartInstances = {};

function destroyChart(key) {
    if (chartInstances[key]) {
        chartInstances[key].destroy();
        chartInstances[key] = null;
    }
}

function isMobileChartViewport() {
    return window.matchMedia('(max-width: 639px)').matches;
}

/** Etiquetas numéricas sin caja opaca; la legibilidad la da el halo blanco del CSS. */
function numericLabels(enabled, { offsetY = -8, offsetX = 0, fontSize } = {}) {
    return {
        enabled,
        offsetY,
        offsetX,
        style: {
            fontSize: fontSize || (isMobileChartViewport() ? '10px' : '11px'),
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

function seriesFrom(payload) {
    const hasLabels = Boolean(payload?.labels?.length);
    const labels = hasLabels ? payload.labels : ['Sin datos'];
    const series = hasLabels ? payload.data.map(Number) : [0];

    return { labels, series, hasValues: series.some((value) => Number(value) > 0) };
}

/** Línea: evolución mensual de solicitudes (12 meses, incluidos los que están en cero). */
function renderLine(key, selector, payload, color, seriesName) {
    const el = document.querySelector(selector);
    if (!el) {
        return;
    }

    destroyChart(key);
    const mobile = isMobileChartViewport();
    const { labels, series, hasValues } = seriesFrom(payload);

    chartInstances[key] = new ApexCharts(el, {
        ...sharedChart,
        chart: { ...sharedChart.chart, type: 'line', height: '100%', parentHeightOffset: 0 },
        series: [{ name: seriesName, data: series }],
        colors: [color],
        stroke: { curve: 'smooth', width: 3 },
        markers: { size: hasValues ? (mobile ? 3 : 4) : 0 },
        dataLabels: numericLabels(hasValues, { offsetY: -10 }),
        grid: { ...sharedChart.grid, padding: { top: 18, right: mobile ? 4 : 10, left: 0, bottom: 0 } },
        xaxis: {
            categories: labels,
            labels: {
                style: { fontSize: mobile ? '9px' : '11px' },
                rotate: mobile ? -45 : 0,
                rotateAlways: mobile,
                hideOverlappingLabels: true,
            },
        },
        yaxis: { min: 0, forceNiceScale: true, labels: { style: { fontSize: mobile ? '9px' : '11px' } } },
        legend: { show: false },
        tooltip: { enabled: hasValues },
    });

    chartInstances[key].render();
}

/** Columnas verticales: distribución por tipo de solicitud (series cortas). */
function renderColumns(key, selector, payload, color, seriesName) {
    const el = document.querySelector(selector);
    if (!el) {
        return;
    }

    destroyChart(key);
    const mobile = isMobileChartViewport();
    const { labels, series, hasValues } = seriesFrom(payload);

    chartInstances[key] = new ApexCharts(el, {
        ...sharedChart,
        chart: { ...sharedChart.chart, type: 'bar', height: '100%', parentHeightOffset: 0 },
        series: [{ name: seriesName, data: series }],
        plotOptions: {
            bar: {
                horizontal: false,
                borderRadius: 6,
                columnWidth: mobile ? '62%' : '52%',
                dataLabels: { position: 'top' },
            },
        },
        colors: [color],
        dataLabels: numericLabels(hasValues, { offsetY: -6 }),
        grid: { ...sharedChart.grid, padding: { top: 18, right: 6, left: 0, bottom: 0 } },
        xaxis: {
            categories: labels,
            labels: {
                style: { fontSize: mobile ? '9px' : '10px' },
                rotate: mobile ? -35 : 0,
                rotateAlways: mobile,
                hideOverlappingLabels: false,
            },
        },
        yaxis: { min: 0, forceNiceScale: true, labels: { style: { fontSize: mobile ? '9px' : '11px' } } },
        legend: { show: false },
    });

    chartInstances[key].render();
}

/** Donut: distribución por estado, con total al centro y colores de las pastillas. */
function renderDonut(key, selector, payload) {
    const el = document.querySelector(selector);
    if (!el) {
        return;
    }

    destroyChart(key);
    const mobile = isMobileChartViewport();
    const { labels, series, hasValues } = seriesFrom(payload);
    const colors = payload?.colors?.length ? payload.colors : [STATUS_NEUTRAL];

    chartInstances[key] = new ApexCharts(el, {
        ...sharedChart,
        chart: { ...sharedChart.chart, type: 'donut', height: '100%', parentHeightOffset: 0 },
        series: hasValues ? series : [1],
        labels: hasValues ? labels : ['Sin datos'],
        colors: hasValues ? colors : [STATUS_NEUTRAL],
        stroke: { width: 0 },
        legend: {
            position: 'bottom',
            fontSize: mobile ? '10px' : '11px',
            itemMargin: { horizontal: 6, vertical: 2 },
        },
        dataLabels: {
            enabled: hasValues,
            style: { fontSize: mobile ? '10px' : '12px', fontWeight: 700 },
        },
        plotOptions: {
            pie: {
                donut: {
                    size: mobile ? '55%' : '58%',
                    labels: {
                        show: true,
                        total: {
                            show: true,
                            label: 'Total',
                            formatter(w) {
                                if (!hasValues) {
                                    return '0';
                                }

                                return w.globals.seriesTotals.reduce((a, b) => a + b, 0).toLocaleString('es-CO');
                            },
                        },
                    },
                },
            },
        },
        tooltip: { enabled: hasValues },
    });

    chartInstances[key].render();
}

/**
 * Barras horizontales: nombres de catálogo largos.
 * El alto se calcula por filas para que las etiquetas del eje no se recorten.
 */
function renderHorizontalBars(key, selector, payload, color, seriesName) {
    const el = document.querySelector(selector);
    if (!el) {
        return;
    }

    destroyChart(key);
    const mobile = isMobileChartViewport();
    const { labels, series, hasValues } = seriesFrom(payload);
    const rowCount = Math.max(labels.length, 1);
    const chartHeight = Math.max(mobile ? 240 : 200, rowCount * (mobile ? 30 : 26) + 52);
    el.style.height = `${chartHeight}px`;

    chartInstances[key] = new ApexCharts(el, {
        ...sharedChart,
        chart: { ...sharedChart.chart, type: 'bar', height: chartHeight, parentHeightOffset: 0 },
        series: [{ name: seriesName, data: series }],
        plotOptions: {
            bar: { horizontal: true, borderRadius: 6, barHeight: '58%' },
        },
        colors: [color],
        dataLabels: numericLabels(hasValues, { offsetY: 0, offsetX: 6 }),
        grid: { ...sharedChart.grid, padding: { top: 0, right: mobile ? 18 : 24, left: 0, bottom: 0 } },
        xaxis: {
            categories: labels,
            min: 0,
            forceNiceScale: true,
            labels: { style: { fontSize: '11px' } },
        },
        yaxis: {
            labels: { style: { fontSize: mobile ? '10px' : '11px' }, maxWidth: mobile ? 120 : 190 },
        },
        legend: { show: false },
    });

    chartInstances[key].render();
}

/**
 * Punto de entrada: recibe el objeto `metrics` del backend
 * (mismo payload en la carga inicial y en el refresco AJAX).
 */
window.renderMtGi11DashboardCharts = function renderMtGi11DashboardCharts(metrics) {
    const data = metrics || {};

    renderLine('evolucion', '#mt-gi-11-chart-evolucion', data.evolucion, BRAND_BLUE, 'Solicitudes');
    renderDonut('estado', '#mt-gi-11-chart-estado', data.estado);
    renderColumns('tipoSolicitud', '#mt-gi-11-chart-tipo-solicitud', data.tipo_solicitud, '#0d9488', 'Solicitudes');
    renderHorizontalBars('proceso', '#mt-gi-11-chart-proceso', data.proceso, BRAND_BLUE, 'Solicitudes');
    renderHorizontalBars('tipoDocumento', '#mt-gi-11-chart-tipo-documento', data.tipo_documento, '#7c3aed', 'Solicitudes');
    renderHorizontalBars('cargo', '#mt-gi-11-chart-cargo', data.cargo_responsable, BRAND_NAVY, 'Solicitudes');
};

// Avisa a Alpine que el chunk de Vite ya está listo (evita el primer paint vacío).
window.dispatchEvent(new CustomEvent('mt-gi-11-dashboard-charts-ready'));
