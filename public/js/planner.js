// Campaign Planner: live scenario preview and the reverse-forecast (target planner). Preview only — the server recalculates on save.
import { post } from './api.js';

const debounce = (fn, ms = 300) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
const num = (v, d = 0) => (v === null || v === undefined || !isFinite(v) ? 'N/A' : Number(v).toLocaleString(undefined, { minimumFractionDigits: d, maximumFractionDigits: d }));
const meet = (v) => (v === null || v === undefined || !isFinite(v) ? 'N/A' : '≈' + Math.round(v).toLocaleString() + ' (' + Number(v).toFixed(1) + ')');

function setFieldError(input, msg) {
  input.classList.toggle('has-error', !!msg);
  if (msg) input.title = msg; else input.removeAttribute('title');
}

// ---------------------------------------------------------------- forward forecast
const form = document.getElementById('forecast-form');
if (form) {
  const scenarios = ['conservative', 'realistic', 'optimistic'];
  const state = form.closest('main')?.querySelector('[data-preview-state]');

  const collect = () => {
    const out = {};
    scenarios.forEach((sc) => { out[sc] = {}; });
    form.querySelectorAll('input[data-sc]').forEach((i) => { out[i.dataset.sc][i.dataset.f] = i.value.trim(); });
    return out;
  };

  const render = (results, errors) => {
    form.querySelectorAll('input[data-sc]').forEach((i) => setFieldError(i, errors?.[i.dataset.sc]?.[i.dataset.f]));
    let anyLimited = false;
    scenarios.forEach((sc) => {
      const r = results?.[sc];
      form.querySelectorAll(`[data-out^="${sc}."]`).forEach((td) => {
        const f = td.dataset.out.split('.')[1];
        if (!r) { td.textContent = errors?.[sc] ? 'Fix inputs' : 'N/A'; return; }
        const k = td.dataset.kind;
        td.textContent = k === 'meet' ? meet(r[f]) : k === 'dec' ? num(r[f], 1) : num(r[f]);
      });
      const cap = form.querySelector(`[data-cap="${sc}"]`);
      if (cap) {
        cap.innerHTML = '';
        const p = document.createElement('span');
        p.className = 'pill ' + (r ? (r.capacity_limited ? 'amber' : 'green') : 'gray');
        p.textContent = r ? (r.capacity_limited ? 'Capacity-limited' : 'Enough capacity') : 'N/A';
        cap.appendChild(p);
        if (r?.capacity_limited) anyLimited = true;
      }
    });
    const warn = document.querySelector('[data-cap-warning]');
    if (warn) warn.hidden = !anyLimited;
  };

  const preview = debounce(async () => {
    if (state) state.textContent = 'Calculating…';
    const res = await post('/api/forecast/preview', { commitment_type: form.dataset.commitmentType || 'booked', scenarios: collect() });
    if (!res.ok) { if (state) state.textContent = 'Preview unavailable'; return; }
    render(res.data.results, res.data.errors);
    if (state) state.textContent = 'Live preview (unsaved)';
  });

  form.addEventListener('input', (e) => {
    if (e.target.matches('input[data-sc]')) preview();
    if (e.target.matches('[data-milestone]')) {
      const regen = form.querySelector('[data-regenerate]');
      if (regen) regen.checked = false;
    }
  });

  document.querySelector('[data-copy-volume]')?.addEventListener('click', () => {
    form.querySelectorAll('input[data-sc="realistic"][data-group="volume"]').forEach((src) => {
      ['conservative', 'optimistic'].forEach((sc) => {
        const t = form.querySelector(`input[data-sc="${sc}"][data-f="${CSS.escape(src.dataset.f)}"]`);
        if (t) t.value = src.value;
      });
    });
    preview();
  });

  // Unsaved changes guard.
  let dirty = false;
  form.addEventListener('input', () => { dirty = true; });
  document.addEventListener('form:saved', () => { dirty = false; });
  window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
}

// ---------------------------------------------------------------- reverse forecast
const rform = document.getElementById('reverse-form');
if (rform) {
  const results = rform.querySelector('[data-r-results]');
  const message = rform.querySelector('[data-r-message]');
  const fields = ['required_meetings', 'target_type', 'reply_rate', 'positive_ratio', 'booking_rate', 'attendance_rate', 'qualification_rate',
    'lead_bounce_rate', 'avg_touches', 'daily_emails_per_account', 'available_sending_days', 'utilisation', 'available_leads', 'available_accounts'];

  const calc = debounce(async () => {
    const body = {};
    fields.forEach((f) => { const el = rform.elements[f]; if (el) body[f] = el.value.trim(); });
    if (!body.required_meetings) { results.hidden = true; message.hidden = false; message.textContent = 'Enter the required meetings to see the plan.'; return; }
    const res = await post('/api/forecast/reverse', body);
    if (!res.ok) { message.hidden = false; message.textContent = res.data.error || 'Could not calculate.'; return; }
    fields.forEach((f) => { const el = rform.elements[f]; if (el) setFieldError(el, res.data.errors?.[f]); });
    if (!res.data.valid) {
      results.hidden = true;
      message.hidden = false;
      message.textContent = 'Fix the highlighted inputs: ' + Object.values(res.data.errors).join(' ');
      return;
    }
    const r = res.data.result;
    const show = {
      required_booked: num(r.required_booked, 1), required_positive: num(r.required_positive, 1), required_replies: num(r.required_replies, 1),
      required_reachable_ceil: num(r.required_reachable_ceil), required_unique_ceil: num(r.required_unique_ceil), required_emails_ceil: num(r.required_emails_ceil),
      required_daily_capacity_ceil: num(r.required_daily_capacity_ceil) + ' emails/day', required_accounts: num(r.required_accounts),
      account_shortfall: r.account_shortfall > 0 ? num(r.account_shortfall) + ' more accounts' : 'None',
      lead_shortfall: r.lead_shortfall > 0 ? num(r.lead_shortfall) + ' more leads' : 'None',
      est_duration_days: r.est_duration_days === null ? 'N/A (no available accounts)' : num(r.est_duration_days) + ' sending days' + (r.fits_in_available_days ? '' : ' — longer than available'),
    };
    Object.entries(show).forEach(([k, v]) => {
      const dd = results.querySelector(`[data-r="${k}"]`);
      if (!dd) return;
      dd.textContent = v;
      dd.classList.toggle('bad', (k === 'account_shortfall' && r.account_shortfall > 0) || (k === 'lead_shortfall' && r.lead_shortfall > 0) || (k === 'est_duration_days' && r.est_duration_days !== null && !r.fits_in_available_days));
    });
    results.hidden = false;
    message.hidden = true;
  });

  rform.addEventListener('input', (e) => { if (fields.includes(e.target.name)) calc(); });
  rform.addEventListener('change', (e) => { if (fields.includes(e.target.name)) calc(); });
}
