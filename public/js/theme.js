// Theme: light / dark / system. Stored in user_preferences; applied before first paint by an inline script.
import { post } from './api.js';

export function applyTheme(pref) {
  const dark = pref === 'dark' || (pref === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme-pref', pref);
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
  document.dispatchEvent(new CustomEvent('theme:changed'));
}

export async function cycleTheme() {
  const order = ['light', 'dark', 'system'];
  const cur = document.documentElement.getAttribute('data-theme-pref') || 'system';
  const next = order[(order.indexOf(cur) + 1) % order.length];
  applyTheme(next);
  await post('/api/preferences', { theme: next });
  return next;
}

window.matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change', () => {
  if ((document.documentElement.getAttribute('data-theme-pref') || 'system') === 'system') applyTheme('system');
});
