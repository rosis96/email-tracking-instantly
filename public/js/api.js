// Fetch wrapper: CSRF header on every write, JSON in/out, friendly errors.
export const base = document.querySelector('meta[name="base-url"]')?.content || '';
export const url = (p) => base + p;
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

export async function request(method, path, body = null) {
  const opts = {
    method,
    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
    credentials: 'same-origin',
  };
  if (method !== 'GET') opts.headers['X-CSRF-Token'] = csrf();
  if (body instanceof FormData) {
    opts.body = body;
  } else if (body !== null) {
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(body);
  }
  const target = /^https?:/.test(path) || path.startsWith(base + '/') ? path : url(path);
  let res;
  try {
    res = await fetch(target, opts);
  } catch (e) {
    return { ok: false, status: 0, data: { error: 'Network error. Check your connection and try again.' } };
  }
  if (res.status === 401) {
    window.location.href = url('/login');
    return { ok: false, status: 401, data: { error: 'Session ended.' } };
  }
  const type = res.headers.get('Content-Type') || '';
  const data = type.includes('application/json') ? await res.json().catch(() => ({})) : { html: await res.text() };
  return { ok: res.ok && data.ok !== false, status: res.status, data };
}

export const get = (p) => request('GET', p);
export const post = (p, b) => request('POST', p, b);
