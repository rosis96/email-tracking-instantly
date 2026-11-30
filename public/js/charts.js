// Chart helpers: each chart loads only its own series over AJAX and has its own empty state.
import { get } from './api.js';

const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
const charts = new Map();

function palette() {
  return { text: css('--text-2'), grid: css('--border'), accent: css('--accent'), green: css('--green'), amber: css('--amber'), red: css('--red'), blue: css('--blue'), gray: css('--gray'), purple: css('--purple') };
}

function baseOptions(p, extra = {}) {
  return {
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    interaction: { mode: 'index', intersect: false },
    plugins: { legend: { labels: { color: p.text, boxWidth: 10, font: { family: 'Inter', size: 11 } } }, tooltip: { titleFont: { family: 'Inter' }, bodyFont: { family: 'Inter' } } },
    scales: {
      x: { ticks: { color: p.text, maxRotation: 0, autoSkip: true, maxTicksLimit: 8, font: { size: 11 } }, grid: { color: p.grid, display: false } },
      y: { ticks: { color: p.text, font: { size: 11 } }, grid: { color: p.grid }, beginAtZero: true },
    },
    ...extra,
  };
}

const shortDate = (d) => { const x = new Date(d + 'T00:00:00'); return isNaN(x) ? d : x.toLocaleDateString(undefined, { day: 'numeric', month: 'short' }); };

export const builders = {
  emails: (d, p) => ({ type: 'line', data: { labels: d.labels.map(shortDate), datasets: [
    { label: 'Planned', data: d.planned, borderColor: p.gray, borderDash: [5, 4], pointRadius: 0, borderWidth: 2 },
    { label: 'Actual', data: d.actual, borderColor: p.accent, pointRadius: 0, borderWidth: 2, spanGaps: false },
  ] }, options: baseOptions(p) }),
  meetings: (d, p) => ({ type: 'line', data: { labels: d.labels.map(shortDate), datasets: [
    { label: 'Planned (cumulative)', data: d.planned, borderColor: p.gray, borderDash: [5, 4], pointRadius: 0, borderWidth: 2 },
    { label: 'Actual booked (cumulative)', data: d.actual, borderColor: p.green, pointRadius: 0, borderWidth: 2 },
  ] }, options: baseOptions(p) }),
  meetings_by_workspace: (d, p) => ({ type: 'bar', data: { labels: d.labels, datasets: [
    { label: 'Eligible delivered', data: d.delivered, backgroundColor: p.accent, barThickness: 12 },
    { label: 'Commitment', data: d.commitment, type: 'line', showLine: false, pointStyle: 'line', pointRadius: 10, pointBorderWidth: 3, borderColor: p.red, backgroundColor: p.red },
  ] }, options: baseOptions(p, { indexAxis: 'y', scales: { x: { ticks: { color: p.text }, grid: { color: p.grid }, beginAtZero: true }, y: { ticks: { color: p.text, font: { size: 11 } }, grid: { display: false } } } }) }),
  reply_trend: (d, p) => ({ type: 'line', data: { labels: d.labels, datasets: [{ label: 'Reply rate %', data: d.values, borderColor: p.accent, pointRadius: 2, borderWidth: 2 }] }, options: baseOptions(p) }),
  positive_trend: (d, p) => ({ type: 'line', data: { labels: d.labels, datasets: [{ label: 'Positive reply rate %', data: d.values, borderColor: p.green, pointRadius: 2, borderWidth: 2 }] }, options: baseOptions(p) }),
  capacity: (d, p) => ({ type: 'bar', data: { labels: d.labels.map(shortDate), datasets: [
    { label: 'Allocated', data: d.allocated, backgroundColor: p.accent, stack: 's' },
    { label: 'Reserved (backup)', data: d.reserved, backgroundColor: p.purple, stack: 's' },
    { label: 'Free', data: d.free, backgroundColor: p.grid, stack: 's' },
    ...(d.usable ? [{ label: 'Usable', data: d.usable, type: 'line', borderColor: p.green, pointRadius: 0, borderWidth: 2 }] : []),
    ...(d.planned ? [{ label: 'Planned', data: d.planned, type: 'line', borderColor: p.gray, borderDash: [5, 4], pointRadius: 0, borderWidth: 2 }] : []),
  ] }, options: baseOptions(p, { scales: { x: { stacked: true, ticks: { color: p.text, maxTicksLimit: 10 }, grid: { display: false } }, y: { stacked: true, ticks: { color: p.text }, grid: { color: p.grid }, beginAtZero: true } } }) }),
  leads: (d, p) => ({ type: 'bar', data: { labels: d.labels, datasets: [
    { label: 'Required', data: d.required, backgroundColor: p.grid },
    { label: 'Approved', data: d.approved, backgroundColor: p.green },
    { label: 'Uploaded', data: d.uploaded, backgroundColor: p.accent },
  ] }, options: baseOptions(p) }),
  health: (d, p) => {
    const colors = { on_track: p.green, needs_attention: p.amber, at_risk: p.red, critical: p.red, insufficient_data: p.gray };
    return { type: 'bar', data: { labels: d.labels, datasets: [{ label: 'Workspaces', data: d.values, backgroundColor: d.keys.map((k) => colors[k] || p.gray) }] }, options: baseOptions(p, { plugins: { legend: { display: false } } }) };
  },
};

export async function renderChart(box, name, endpoint, data = null) {
  if (typeof window.Chart === 'undefined') {
    await new Promise((r) => window.addEventListener('load', r, { once: true }));
  }
  const d = data || (await get(endpoint)).data;
  if (!d || d.empty || d.error) {
    box.classList.add('is-empty');
    return;
  }
  box.classList.remove('is-empty');
  const p = palette();
  const cfg = (builders[name] || (() => null))(d, p);
  if (!cfg) return;
  charts.get(box)?.destroy();
  charts.set(box, new window.Chart(box.querySelector('canvas'), cfg));
  box.dataset.payload = JSON.stringify(d);
}

function initDashboard() {
  const root = document.querySelector('[data-charts]');
  if (!root) return;
  const q = root.dataset.query ? '?' + root.dataset.query : '';
  root.querySelectorAll('[data-chart]').forEach((box) => renderChart(box, box.dataset.chart, '/api/charts/' + box.dataset.chart + q));
}

document.addEventListener('theme:changed', () => {
  charts.forEach((chart, box) => {
    if (box.dataset.payload) renderChart(box, box.dataset.chart || box.dataset.chartName, null, JSON.parse(box.dataset.payload));
  });
});

initDashboard();
