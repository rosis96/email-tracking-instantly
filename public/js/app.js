// App shell behaviour: dropdowns, sidebar, theme, notifications, side panel, AJAX forms, confirmations, tooltips.
import { request, get, post, url } from './api.js';
import { toast, openPanel, closePanel, confirmDialog } from './modal.js';
import { cycleTheme } from './theme.js';
import { initTables } from './table.js';

const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

// ---------- Dropdowns ----------
function closeDropdowns(except = null) {
  $$('[data-dropdown].open').forEach((d) => {
    if (d !== except) {
      d.classList.remove('open');
      d.querySelector('[data-toggle]')?.setAttribute('aria-expanded', 'false');
    }
  });
}
document.addEventListener('click', (e) => {
  const toggle = e.target.closest('[data-toggle]');
  const dd = e.target.closest('[data-dropdown]');
  if (toggle && dd) {
    e.preventDefault();
    const open = !dd.classList.contains('open');
    closeDropdowns(dd);
    dd.classList.toggle('open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      dd.querySelector('[data-filter-list]')?.focus();
      if (dd.hasAttribute('data-notifications')) loadNotifications(dd);
    }
    return;
  }
  if (!dd) closeDropdowns();
});
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    closeDropdowns();
    $('#shell')?.classList.remove('drawer-open');
  }
});
document.addEventListener('input', (e) => {
  const f = e.target.closest('[data-filter-list]');
  if (!f) return;
  const q = f.value.trim().toLowerCase();
  f.parentElement.querySelectorAll('[data-list] [data-text]').forEach((a) => {
    a.style.display = a.dataset.text.includes(q) ? '' : 'none';
  });
});

// ---------- Notifications ----------
async function loadNotifications(dd) {
  const list = dd.querySelector('[data-notification-list]');
  const res = await get('/api/notifications');
  if (!res.ok) { list.textContent = 'Could not load notifications.'; return; }
  list.innerHTML = '';
  if (!res.data.items.length) {
    const p = document.createElement('div');
    p.className = 'muted small';
    p.style.padding = '8px';
    p.textContent = 'No notifications yet.';
    list.appendChild(p);
    return;
  }
  res.data.items.forEach((n) => {
    const a = document.createElement('a');
    a.className = 'notif' + (n.read_at ? '' : ' unread');
    a.href = n.link ? url(n.link) : '#';
    const strong = document.createElement('div');
    strong.textContent = n.title;
    const small = document.createElement('small');
    small.textContent = n.when;
    a.append(strong, small);
    a.addEventListener('click', () => post('/api/notifications/read', { id: n.id }));
    list.appendChild(a);
  });
}

// ---------- Global actions ----------
document.addEventListener('click', async (e) => {
  const el = e.target.closest('[data-action]');
  if (!el) return;
  const action = el.dataset.action;
  if (action === 'toggle-sidebar') {
    const shell = $('#shell');
    shell.classList.toggle('collapsed');
    post('/api/preferences', { sidebar_collapsed: shell.classList.contains('collapsed') ? 1 : 0 });
  } else if (action === 'open-drawer') {
    $('#shell').classList.add('drawer-open');
    $('#overlay').classList.add('open');
  } else if (action === 'toggle-theme') {
    const t = await cycleTheme();
    el.title = 'Theme: ' + t;
    toast('Theme: ' + t);
  } else if (action === 'close-panel') {
    closePanel();
  } else if (action === 'mark-all-read') {
    await post('/api/notifications/read', {});
    window.location.reload();
  }
});
$('#overlay')?.addEventListener('click', () => {
  $('#shell')?.classList.remove('drawer-open');
  if (!$('#modal')?.classList.contains('open')) closePanel();
});

// ---------- Side panel links ----------
document.addEventListener('click', (e) => {
  const a = e.target.closest('a[data-panel], button[data-panel]');
  if (!a) return;
  e.preventDefault();
  closeDropdowns();
  openPanel(a.getAttribute('href') || a.dataset.panel, a.dataset.panelTitle || a.textContent.trim());
});

// ---------- Forms ----------
function clearErrors(form) {
  form.querySelectorAll('.has-error, .cell-error').forEach((x) => x.classList.remove('has-error', 'cell-error'));
  form.querySelectorAll('.field-error[data-js]').forEach((x) => x.remove());
}

function showErrors(form, errors) {
  Object.entries(errors || {}).forEach(([name, msg]) => {
    const input = form.querySelector(`[name="${CSS.escape(name)}"]`) || form.querySelector(`[name="${CSS.escape(name)}[]"]`) || form.querySelector(`[data-field="${CSS.escape(name)}"]`);
    if (!input) return;
    input.classList.add('has-error');
    const d = document.createElement('div');
    d.className = 'field-error';
    d.dataset.js = '1';
    d.setAttribute('role', 'alert');
    d.textContent = msg;
    (input.closest('.field') || input.parentElement).appendChild(d);
  });
}

async function confirmFor(el) {
  if (!el.dataset.confirm) return { ok: true, reason: '' };
  return confirmDialog({
    title: el.dataset.confirmTitle || 'Please confirm',
    text: el.dataset.confirm,
    okLabel: el.dataset.confirmOk || 'Confirm',
    danger: el.dataset.confirmDanger === '1',
    reason: el.dataset.confirmReason === '1',
    reasonLabel: el.dataset.confirmReasonLabel || 'Reason',
  });
}

document.addEventListener('submit', async (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement)) return;
  if (form.method.toLowerCase() === 'get') return;
  if (form.dataset.confirmed === '1') return; // already confirmed, normal submit
  const needsConfirm = !!form.dataset.confirm;
  const ajax = form.hasAttribute('data-ajax');
  if (!needsConfirm && !ajax) return;
  e.preventDefault();
  const c = await confirmFor(form);
  if (!c.ok) return;
  if (c.reason) {
    let r = form.querySelector('input[name="reason"][data-js]');
    if (!r) {
      r = document.createElement('input');
      r.type = 'hidden';
      r.name = 'reason';
      r.dataset.js = '1';
      form.appendChild(r);
    }
    r.value = c.reason;
  }
  if (!ajax) {
    form.dataset.confirmed = '1';
    form.submit();
    return;
  }
  const btn = e.submitter || form.querySelector('[type=submit]');
  btn?.classList.add('loading');
  clearErrors(form);
  const fd = new FormData(form);
  if (e.submitter && e.submitter.name) fd.append(e.submitter.name, e.submitter.value);
  const res = await request('POST', form.getAttribute('action'), fd);
  btn?.classList.remove('loading');
  if (res.ok) {
    toast(res.data.message || 'Saved.');
    document.dispatchEvent(new CustomEvent('form:saved', { detail: { form, data: res.data } }));
    if (res.data.redirect) {
      window.location.href = res.data.redirect;
    } else if (form.dataset.reload !== 'false') {
      setTimeout(() => window.location.reload(), 350);
    }
    if (form.closest('#side-panel') && !res.data.redirect && form.dataset.reload === 'false') closePanel();
  } else {
    showErrors(form, res.data.errors);
    toast(res.data.error || 'Could not save.', 'error');
  }
});

// Buttons that POST without a form: <button data-post="/x" data-body='{"a":1}' data-confirm="…">
document.addEventListener('click', async (e) => {
  const b = e.target.closest('[data-post]');
  if (!b) return;
  e.preventDefault();
  const c = await confirmFor(b);
  if (!c.ok) return;
  let body = {};
  try { body = JSON.parse(b.dataset.body || '{}'); } catch { body = {}; }
  if (c.reason) body.reason = c.reason;
  b.classList.add('loading');
  const res = await post(b.dataset.post, body);
  b.classList.remove('loading');
  if (res.ok) {
    toast(res.data.message || 'Done.');
    if (res.data.redirect) window.location.href = res.data.redirect;
    else if (b.dataset.reload !== 'false') setTimeout(() => window.location.reload(), 350);
  } else {
    toast(res.data.error || 'Action failed.', 'error');
  }
});

// Autosubmit selects (filters outside tables).
document.addEventListener('change', (e) => {
  const el = e.target.closest('[data-autosubmit]');
  if (el && el.form) el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit();
});

// ---------- Tooltips ----------
let tipEl = null;
function showTip(target) {
  const text = target.getAttribute('data-tip');
  if (!text) return;
  tipEl = tipEl || Object.assign(document.createElement('div'), { className: 'tooltip', role: 'tooltip' });
  tipEl.textContent = text;
  document.body.appendChild(tipEl);
  const r = target.getBoundingClientRect();
  const w = tipEl.offsetWidth;
  tipEl.style.left = Math.max(8, Math.min(window.innerWidth - w - 8, r.left + r.width / 2 - w / 2)) + 'px';
  tipEl.style.top = (r.bottom + 6 + tipEl.offsetHeight > window.innerHeight ? r.top - tipEl.offsetHeight - 6 : r.bottom + 6) + 'px';
}
function hideTip() { tipEl?.remove(); }
document.addEventListener('mouseover', (e) => { const t = e.target.closest('[data-tip]'); if (t) showTip(t); });
document.addEventListener('mouseout', (e) => { if (e.target.closest('[data-tip]')) hideTip(); });
document.addEventListener('focusin', (e) => { const t = e.target.closest('[data-tip]'); if (t) showTip(t); });
document.addEventListener('focusout', hideTip);

// ---------- Client-side tabs (data-tabs) ----------
document.addEventListener('click', (e) => {
  const t = e.target.closest('[data-tab]');
  if (!t) return;
  const group = t.closest('[data-tabs]');
  if (!group) return;
  e.preventDefault();
  group.querySelectorAll('[data-tab]').forEach((x) => x.classList.toggle('active', x === t));
  document.querySelectorAll(`[data-tab-panel][data-group="${group.dataset.tabs}"]`).forEach((p) => {
    p.hidden = p.dataset.tabPanel !== t.dataset.tab;
  });
});

initTables();
document.addEventListener('panel:loaded', (e) => initTables(e.detail.body));
