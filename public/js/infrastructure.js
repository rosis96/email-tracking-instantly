// Sending infrastructure: 60-day capacity chart and live over-allocation check in the allocation editor.
import { get, post } from './api.js';
import { renderChart } from './charts.js';

const box = document.querySelector('[data-capacity-chart]');
if (box) {
  const q = box.dataset.query ? '?' + box.dataset.query : '';
  box.dataset.chartName = 'capacity';
  if (box.dataset.series) {
    renderChart(box, 'capacity', null, JSON.parse(box.dataset.series));
  } else {
    renderChart(box, 'capacity', '/api/capacity' + q);
  }
}

let timer = null;
async function check(form) {
  const out = form.querySelector('[data-check-result]');
  if (!out) return;
  const fd = new FormData(form);
  const body = {
    id: fd.get('id') || 0,
    batch_id: fd.get('batch_id'),
    start_date: fd.get('start_date'),
    end_date: fd.get('end_date'),
    daily_slots: fd.get('daily_slots'),
    is_backup_reservation: fd.getAll('is_backup_reservation').includes('1') ? 1 : 0,
  };
  if (!body.batch_id || !body.daily_slots) return;
  const res = await post('/api/allocations/check', body);
  const text = out.querySelector('div');
  if (!res.ok) { text.textContent = res.data.error || 'Could not check capacity.'; return; }
  out.className = 'banner ' + (res.data.conflict ? 'red' : 'blue');
  text.textContent = res.data.message;
}

document.addEventListener('input', (e) => {
  const form = e.target.closest('[data-allocation-form]');
  if (!form) return;
  clearTimeout(timer);
  timer = setTimeout(() => check(form), 350);
});
document.addEventListener('change', (e) => {
  const form = e.target.closest('[data-allocation-form]');
  if (form) check(form);
});
document.addEventListener('panel:loaded', (e) => {
  const form = e.detail.body.querySelector('[data-allocation-form]');
  if (form) check(form);
});
export { get };
