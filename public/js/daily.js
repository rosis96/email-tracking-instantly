// Daily Updates grid: dirty tracking, keyboard movement, collapsible groups, bulk save, snapshot review.
import { post } from './api.js';
import { toast } from './modal.js';

const grid = document.getElementById('daily-grid');

if (grid) {
  const date = grid.dataset.date;
  const snapshot = grid.dataset.mode === 'snapshot';
  const saveBtn = document.querySelector('[data-daily-save]');
  const dirtyLabel = document.querySelector('[data-dirty-count]');
  const rows = () => Array.from(grid.tBodies[0].rows);
  const inputsOf = (tr) => Array.from(tr.querySelectorAll('input[data-field]'));

  const isDirtyRow = (tr) => inputsOf(tr).some((i) => i.value.trim() !== i.dataset.orig);

  function refreshRow(tr) {
    const dirty = isDirtyRow(tr);
    tr.classList.toggle('row-dirty', dirty);
    const reason = tr.querySelector('[data-reason]');
    if (reason && !snapshot) {
      const needs = tr.dataset.existing === '1';
      reason.disabled = !needs;
      reason.required = needs && dirty;
      reason.classList.toggle('needed', needs && dirty);
    }
  }

  function refreshCount() {
    const n = rows().filter(isDirtyRow).length;
    dirtyLabel.textContent = n ? `${n} row(s) with unsaved changes` : 'No unsaved changes';
  }

  grid.addEventListener('input', (e) => {
    const i = e.target.closest('input[data-field]');
    if (!i) return;
    i.classList.toggle('blank', i.value.trim() === '');
    i.classList.toggle('changed', i.value.trim() !== i.dataset.orig);
    i.classList.remove('cell-error');
    i.removeAttribute('title');
    refreshRow(i.closest('tr'));
    refreshCount();
  });

  // Enter moves down (Shift+Enter up); Tab moves across natively.
  grid.addEventListener('keydown', (e) => {
    const i = e.target.closest('input[data-field]');
    if (!i || e.key !== 'Enter') return;
    e.preventDefault();
    const tr = i.closest('tr');
    const all = rows();
    const idx = all.indexOf(tr);
    const next = all[idx + (e.shiftKey ? -1 : 1)];
    const target = next?.querySelector(`input[data-field="${CSS.escape(i.dataset.field)}"]`);
    if (target) { target.focus(); target.select(); } else { saveBtn?.focus(); }
  });

  // Collapsible column groups.
  document.querySelectorAll('[data-collapse]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const g = btn.dataset.collapse;
      const collapsed = btn.getAttribute('aria-expanded') === 'true';
      btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      grid.querySelectorAll(`[data-group="${CSS.escape(g)}"]:not([data-gfirst])`).forEach((c) => c.classList.toggle('collapsed-col', collapsed));
      const head = grid.querySelector(`[data-group-head="${CSS.escape(g)}"]`);
      if (head) {
        head.dataset.span = head.dataset.span || head.colSpan;
        head.colSpan = collapsed ? 1 : Number(head.dataset.span);
        head.classList.toggle('is-collapsed', collapsed);
      }
    });
  });

  window.addEventListener('beforeunload', (e) => {
    if (rows().some(isDirtyRow)) { e.preventDefault(); e.returnValue = ''; }
  });

  function collect() {
    return rows().filter(isDirtyRow).map((tr) => {
      const values = {};
      inputsOf(tr).forEach((i) => {
        // Send changed cells; in snapshot mode send every filled total.
        if (snapshot ? i.value.trim() !== '' : i.value.trim() !== i.dataset.orig) values[i.dataset.field] = i.value.trim();
      });
      return { campaign_id: Number(tr.dataset.cid), values, reason: tr.querySelector('[data-reason]')?.value.trim() || null };
    });
  }

  function markFailures(failed) {
    Object.entries(failed || {}).forEach(([cid, f]) => {
      const tr = grid.querySelector(`tr[data-cid="${CSS.escape(cid)}"]`);
      if (!tr) return;
      let placed = false;
      Object.entries(f.errors || {}).forEach(([field, msg]) => {
        const target = field === 'reason' ? tr.querySelector('[data-reason]') : tr.querySelector(`input[data-field="${CSS.escape(field)}"]`);
        if (target) { target.classList.add('cell-error'); target.title = msg; placed = true; }
      });
      const status = tr.querySelector('[data-row-status]');
      if (status) {
        status.querySelector('.row-error')?.remove();
        const d = document.createElement('div');
        d.className = 'field-error row-error';
        d.textContent = f.message + (placed ? '' : ' ' + Object.values(f.errors || {}).join(' '));
        status.appendChild(d);
      }
    });
  }

  function markSaved(cid) {
    const tr = grid.querySelector(`tr[data-cid="${CSS.escape(String(cid))}"]`);
    if (!tr) return;
    inputsOf(tr).forEach((i) => {
      i.dataset.orig = snapshot ? '' : i.value.trim();
      if (snapshot) { i.placeholder = i.value.trim() ? 'was ' + Number(i.value.trim()).toLocaleString() : i.placeholder; i.value = ''; i.classList.add('blank'); }
      i.classList.remove('changed', 'cell-error');
    });
    const reason = tr.querySelector('[data-reason]');
    if (reason) reason.value = '';
    tr.querySelector('.row-error')?.remove();
    if (!snapshot && tr.dataset.existing !== '1') {
      tr.dataset.existing = '1';
      if (reason) reason.placeholder = 'Required to change this record';
      const status = tr.querySelector('[data-row-status]');
      if (status && !status.querySelector('.pill.blue')) {
        const p = document.createElement('span');
        p.className = 'pill blue';
        p.textContent = 'Recorded';
        status.prepend(p);
      }
    }
    refreshRow(tr);
  }

  async function saveDaily() {
    const payload = collect();
    if (!payload.length) { toast('Nothing to save.'); return; }
    // Client-side reminder; the server enforces it.
    const missing = payload.filter((r) => grid.querySelector(`tr[data-cid="${r.campaign_id}"]`).dataset.existing === '1' && !r.reason);
    if (missing.length) {
      missing.forEach((r) => grid.querySelector(`tr[data-cid="${r.campaign_id}"] [data-reason]`)?.classList.add('cell-error'));
      toast(`${missing.length} existing record(s) need a correction reason.`, 'error');
      return;
    }
    saveBtn.classList.add('loading');
    const res = await post('/daily/save', { date, rows: payload });
    saveBtn.classList.remove('loading');
    if (!res.ok) { toast(res.data.error || 'Could not save.', 'error'); return; }
    Object.keys(res.data.saved || {}).forEach(markSaved);
    markFailures(res.data.failed);
    toast(res.data.message, Object.keys(res.data.failed || {}).length ? 'error' : 'success');
    refreshCount();
  }

  // ---------- Snapshot review ----------
  const review = document.getElementById('snapshot-review');
  let pending = [];

  function cell(tag, text, cls) {
    const el = document.createElement(tag);
    el.textContent = text;
    if (cls) el.className = cls;
    return el;
  }
  const fmt = (n) => (n === null || n === undefined ? '—' : Number(n).toLocaleString());
  const signed = (n) => (n === null || n === undefined ? '—' : (n > 0 ? '+' : n < 0 ? '−' : '') + Math.abs(n).toLocaleString());

  async function previewSnapshot() {
    pending = collect();
    if (!pending.length) { toast('Enter at least one cumulative total.'); return; }
    saveBtn.classList.add('loading');
    const res = await post('/daily/snapshot/preview', { date, rows: pending });
    saveBtn.classList.remove('loading');
    if (!res.ok) { toast(res.data.error || 'Could not compute deltas.', 'error'); return; }
    const body = review.querySelector('[data-snapshot-body]');
    body.innerHTML = '';
    res.data.campaigns.forEach((c) => {
      const box = document.createElement('div');
      box.className = 'snapshot-campaign';
      box.dataset.cid = c.campaign_id;
      box.appendChild(cell('h3', c.name || ('Campaign #' + c.campaign_id)));
      if (c.error) {
        box.appendChild(cell('p', c.error, 'field-error'));
        body.appendChild(box);
        return;
      }
      box.appendChild(cell('p', c.baseline_date ? `Previous snapshot ${c.baseline_date}; previous totals are the sum of all daily rows up to ${date}.` : `No earlier snapshot; previous totals are the sum of existing daily rows up to ${date}.`, 'muted small'));
      const t = document.createElement('table');
      t.className = 'table';
      const head = t.createTHead().insertRow();
      ['Metric', 'Previous', 'New total', 'Delta (this day)'].forEach((h, i) => { const th = cell('th', h); if (i) th.className = 'num'; head.appendChild(th); });
      const tb = t.createTBody();
      c.fields.forEach((f) => {
        const r = tb.insertRow();
        if (f.negative) r.className = 'neg';
        r.appendChild(cell('td', f.label + (f.point_in_time ? ' (point in time)' : '')));
        r.appendChild(cell('td', fmt(f.previous), 'num'));
        r.appendChild(cell('td', fmt(f.new), 'num'));
        r.appendChild(cell('td', f.point_in_time ? 'replaced' : signed(f.delta), 'num'));
      });
      const wrap = document.createElement('div');
      wrap.className = 'table-wrap';
      wrap.appendChild(t);
      box.appendChild(wrap);
      if (c.has_negative) {
        const fieldWrap = document.createElement('div');
        fieldWrap.className = 'field mt-8';
        const l = cell('label', 'Correction reason (required: a total went down)');
        const ta = document.createElement('textarea');
        ta.dataset.snapReason = '1';
        ta.rows = 2;
        const rowReason = grid.querySelector(`tr[data-cid="${c.campaign_id}"] [data-reason]`)?.value || '';
        ta.value = rowReason;
        l.htmlFor = ta.id = 'snap-reason-' + c.campaign_id;
        fieldWrap.append(l, ta);
        box.appendChild(fieldWrap);
      }
      if (!c.fields.length) box.appendChild(cell('p', 'No totals entered.', 'muted'));
      body.appendChild(box);
    });
    review.hidden = false;
    review.scrollIntoView({ behavior: 'auto', block: 'start' });
    review.querySelector('[data-snapshot-confirm]').focus();
  }

  async function confirmSnapshot() {
    const body = review.querySelector('[data-snapshot-body]');
    let missing = false;
    const rowsOut = pending.map((r) => {
      const box = body.querySelector(`.snapshot-campaign[data-cid="${r.campaign_id}"]`);
      const ta = box?.querySelector('[data-snap-reason]');
      if (ta && ta.value.trim() === '') { ta.classList.add('has-error'); missing = true; }
      return { ...r, reason: ta ? ta.value.trim() : r.reason };
    });
    if (missing) { toast('Give a correction reason for every negative delta.', 'error'); return; }
    const btn = review.querySelector('[data-snapshot-confirm]');
    btn.classList.add('loading');
    const res = await post('/daily/snapshot/save', { date, rows: rowsOut });
    btn.classList.remove('loading');
    if (!res.ok) { toast(res.data.error || 'Could not save snapshots.', 'error'); return; }
    Object.keys(res.data.saved || {}).forEach(markSaved);
    markFailures(res.data.failed);
    toast(res.data.message, Object.keys(res.data.failed || {}).length ? 'error' : 'success');
    if (!Object.keys(res.data.failed || {}).length) review.hidden = true;
    refreshCount();
  }

  saveBtn?.addEventListener('click', () => (snapshot ? previewSnapshot() : saveDaily()));
  review?.querySelector('[data-snapshot-cancel]')?.addEventListener('click', () => { review.hidden = true; });
  review?.querySelector('[data-snapshot-confirm]')?.addEventListener('click', confirmSnapshot);

  rows().forEach(refreshRow);
}
