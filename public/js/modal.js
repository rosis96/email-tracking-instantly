// Side panel, confirmation modal and toasts.
import { get } from './api.js';

const overlay = () => document.getElementById('overlay');
let lastFocus = null;

export function toast(message, type = 'success') {
  const box = document.getElementById('toasts');
  if (!box || !message) return;
  const t = document.createElement('div');
  t.className = 'toast' + (type === 'error' ? ' error' : '');
  t.setAttribute('role', type === 'error' ? 'alert' : 'status');
  t.textContent = message;
  box.appendChild(t);
  setTimeout(() => t.remove(), type === 'error' ? 8000 : 4000);
}

export async function openPanel(href, title) {
  const panel = document.getElementById('side-panel');
  const body = document.getElementById('panel-body');
  if (!panel || !body) { window.location.href = href; return; }
  lastFocus = document.activeElement;
  document.getElementById('panel-title').textContent = title || 'Details';
  body.innerHTML = '<span class="skeleton" style="width:60%"></span><span class="skeleton mt-8"></span><span class="skeleton mt-8" style="width:80%"></span>';
  panel.classList.add('open');
  overlay().classList.add('open');
  const sep = href.includes('?') ? '&' : '?';
  const res = await get(href + sep + 'partial=1');
  if (!res.ok && !res.data.html) {
    body.innerHTML = '';
    const p = document.createElement('p');
    p.className = 'field-error';
    p.textContent = res.data.error || 'Could not load this panel.';
    body.appendChild(p);
    return;
  }
  body.innerHTML = res.data.html || '';
  body.querySelectorAll('script').forEach((s) => s.remove());
  document.dispatchEvent(new CustomEvent('panel:loaded', { detail: { body } }));
  const first = body.querySelector('input:not([type=hidden]),select,textarea,button');
  if (first) first.focus();
}

export function closePanel() {
  document.getElementById('side-panel')?.classList.remove('open');
  closeOverlayIfIdle();
  if (lastFocus) lastFocus.focus();
}

function closeOverlayIfIdle() {
  const anyOpen = document.querySelector('.side-panel.open, .modal.open, .shell.drawer-open');
  if (!anyOpen) overlay()?.classList.remove('open');
}

/** Confirmation dialog. Returns a promise of {ok, reason}. */
export function confirmDialog({ title = 'Confirm', text = '', okLabel = 'Confirm', danger = false, reason = false, reasonLabel = 'Reason' } = {}) {
  return new Promise((resolve) => {
    const m = document.getElementById('modal');
    if (!m) { resolve({ ok: window.confirm(text), reason: '' }); return; }
    lastFocus = document.activeElement;
    m.querySelector('#modal-title').textContent = title;
    m.querySelector('#modal-text').textContent = text;
    const extra = m.querySelector('#modal-extra');
    extra.innerHTML = '';
    let input = null;
    if (reason) {
      const wrap = document.createElement('div');
      wrap.className = 'field mt-8';
      const l = document.createElement('label');
      l.textContent = reasonLabel;
      l.htmlFor = 'modal-reason';
      input = document.createElement('textarea');
      input.id = 'modal-reason';
      input.required = true;
      wrap.append(l, input);
      extra.appendChild(wrap);
    }
    const ok = m.querySelector('[data-action="modal-ok"]');
    const cancel = m.querySelector('[data-action="modal-cancel"]');
    ok.textContent = okLabel;
    ok.className = 'btn ' + (danger ? 'danger' : 'primary');
    m.classList.add('open');
    overlay().classList.add('open');
    (input || ok).focus();
    const done = (result) => {
      m.classList.remove('open');
      closeOverlayIfIdle();
      ok.removeEventListener('click', onOk);
      cancel.removeEventListener('click', onCancel);
      document.removeEventListener('keydown', onKey);
      if (lastFocus) lastFocus.focus();
      resolve(result);
    };
    const onOk = () => {
      if (input && input.value.trim() === '') { input.classList.add('has-error'); input.focus(); return; }
      done({ ok: true, reason: input ? input.value.trim() : '' });
    };
    const onCancel = () => done({ ok: false, reason: '' });
    const onKey = (e) => { if (e.key === 'Escape') onCancel(); };
    ok.addEventListener('click', onOk);
    cancel.addEventListener('click', onCancel);
    document.addEventListener('keydown', onKey);
  });
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && document.getElementById('side-panel')?.classList.contains('open') && !document.getElementById('modal')?.classList.contains('open')) {
    closePanel();
  }
});
