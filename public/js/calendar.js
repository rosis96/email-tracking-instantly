// Campaign Calendar: Month, Week, Timeline (Gantt) and List views. Plain JS + CSS grid, no library.
import { get } from './api.js';

const root = document.getElementById('calendar');
if (root) init();

function init() {
  const body = document.getElementById('cal-body');
  const title = document.getElementById('cal-title');
  const sprite = root.dataset.sprite;
  const params = new URLSearchParams(location.search);
  const state = {
    view: localStorageGet('cal-view') || 'month',
    cursor: params.get('date') && /^\d{4}-\d{2}-\d{2}$/.test(params.get('date')) ? parseDate(params.get('date')) : startOfDay(new Date()),
  };
  const today = fmt(startOfDay(new Date()));

  function localStorageGet(k) { try { return localStorage.getItem(k); } catch { return null; } }
  function localStorageSet(k, v) { try { localStorage.setItem(k, v); } catch { /* ignore */ } }

  function icon(name) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', 'icon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    const use = document.createElementNS(ns, 'use');
    use.setAttribute('href', sprite + '#' + name);
    svg.appendChild(use);
    return svg;
  }

  function el(tag, cls, text) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }

  function eventChip(ev, showWs = true) {
    const a = el(ev.link ? 'a' : 'span', 'cal-ev ev-' + ev.color);
    if (ev.link) a.href = ev.link;
    a.title = `${ev.label}: ${ev.title}${ev.workspace ? ' — ' + ev.workspace : ''}${ev.end && ev.end !== ev.date ? ` (${ev.date} → ${ev.end})` : ''}`;
    a.appendChild(icon(ev.icon));
    a.appendChild(el('span', 'label', ev.title));
    if (showWs && ev.workspace && !root.dataset.workspace) a.appendChild(el('span', 'cal-ws', '· ' + ev.workspace));
    return a;
  }

  function range() {
    const c = state.cursor;
    if (state.view === 'week') {
      const s = addDays(c, -((c.getDay() + 6) % 7));
      return [s, addDays(s, 6)];
    }
    if (state.view === 'gantt') {
      const s = new Date(c.getFullYear(), c.getMonth(), 1);
      return [s, addDays(new Date(c.getFullYear(), c.getMonth() + 3, 1), -1)];
    }
    const first = new Date(c.getFullYear(), c.getMonth(), 1);
    const last = new Date(c.getFullYear(), c.getMonth() + 1, 0);
    if (state.view === 'list') return [first, last];
    return [addDays(first, -((first.getDay() + 6) % 7)), addDays(last, (7 - last.getDay()) % 7)];
  }

  function selectedTypes() {
    return Array.from(document.querySelectorAll('#cal-types input:checked')).map((i) => i.value);
  }

  async function load() {
    document.querySelectorAll('[data-view]').forEach((b) => {
      b.classList.toggle('active', b.dataset.view === state.view);
      b.setAttribute('aria-selected', b.dataset.view === state.view ? 'true' : 'false');
    });
    const [s, e] = range();
    title.textContent = state.view === 'week'
      ? `${s.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })} – ${e.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })}`
      : state.view === 'gantt'
        ? `${s.toLocaleDateString(undefined, { month: 'short', year: 'numeric' })} – ${e.toLocaleDateString(undefined, { month: 'short', year: 'numeric' })}`
        : state.cursor.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    const q = new URLSearchParams({ from: fmt(s), to: fmt(e) });
    if (root.dataset.workspace) q.set('workspace', root.dataset.workspace);
    const camp = document.getElementById('cal-campaign').value;
    const mgr = document.getElementById('cal-manager').value;
    if (camp) q.set('campaign', camp);
    if (mgr) q.set('manager', mgr);
    const types = selectedTypes();
    const allTypes = document.querySelectorAll('#cal-types input').length;
    if (types.length && types.length < allTypes) q.set('types', types.join(','));
    body.replaceChildren(el('span', 'skeleton'));
    const res = await get('/api/calendar?' + q.toString());
    if (!res.ok) {
      body.replaceChildren(el('p', 'field-error', res.data.error || 'Could not load events.'));
      return;
    }
    let events = res.data.events || [];
    if (!types.length) events = [];
    const render = { month: renderMonth, week: renderWeek, gantt: renderGantt, list: renderList }[state.view] || renderMonth;
    body.replaceChildren(render(events, s, e));
  }

  function eventsOn(events, d) {
    return events.filter((ev) => ev.type !== 'campaign_run' && ev.date <= d && (ev.end || ev.date) >= d);
  }

  function emptyNote(events) {
    if (events.length) return null;
    const p = el('p', 'muted small', 'No events in this range. Launches, warm-ups, deadlines, reviews and billing-cycle ends appear automatically once you add campaigns and batches.');
    p.style.marginTop = '8px';
    return p;
  }

  function renderMonth(events, s, e) {
    const wrap = el('div');
    const grid = el('div', 'cal-month');
    ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].forEach((d) => grid.appendChild(el('div', 'dow', d)));
    const month = state.cursor.getMonth();
    for (let d = new Date(s); d <= e; d = addDays(d, 1)) {
      const key = fmt(d);
      const cell = el('div', 'day' + (d.getMonth() !== month ? ' other' : '') + (key === today ? ' today' : ''));
      cell.appendChild(el('span', 'dnum', String(d.getDate())));
      const list = eventsOn(events, key);
      list.slice(0, 3).forEach((ev) => cell.appendChild(eventChip(ev)));
      if (list.length > 3) {
        const more = el('button', 'cal-more', `+${list.length - 3} more`);
        more.type = 'button';
        more.addEventListener('click', () => {
          list.slice(3).forEach((ev) => cell.insertBefore(eventChip(ev), more));
          cell.classList.add('expanded');
          more.remove();
        });
        cell.appendChild(more);
      }
      grid.appendChild(cell);
    }
    wrap.appendChild(grid);
    const n = emptyNote(events.filter((x) => x.type !== 'campaign_run'));
    if (n) wrap.appendChild(n);
    return wrap;
  }

  function renderWeek(events, s) {
    const wrap = el('div');
    const grid = el('div', 'cal-week');
    for (let i = 0; i < 7; i++) {
      const d = addDays(s, i);
      const key = fmt(d);
      const cell = el('div', 'day' + (key === today ? ' today' : ''));
      cell.appendChild(el('div', 'head', d.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' })));
      eventsOn(events, key).forEach((ev) => cell.appendChild(eventChip(ev)));
      grid.appendChild(cell);
    }
    wrap.appendChild(grid);
    const n = emptyNote(events.filter((x) => x.type !== 'campaign_run'));
    if (n) wrap.appendChild(n);
    return wrap;
  }

  function renderGantt(events, s, e) {
    const wrap = el('div', 'gantt-wrap');
    const runs = events.filter((ev) => ev.type === 'campaign_run');
    if (!runs.length) {
      wrap.appendChild(el('p', 'muted', 'No campaigns run in this period. Campaign bars appear once a campaign has a launch date and an end date.'));
      return wrap;
    }
    const total = diffDays(s, e) + 1;
    const pos = (d) => Math.max(0, Math.min(100, (diffDays(s, parseDate(d)) / total) * 100));
    const g = el('div', 'gantt');
    const scale = el('div', 'scale');
    scale.appendChild(el('div', 'lane-label', 'Workspace'));
    const ticks = el('div', 'ticks');
    for (let m = new Date(s); m <= e; m = new Date(m.getFullYear(), m.getMonth() + 1, 1)) {
      const t = el('span', 'tick', m.toLocaleDateString(undefined, { month: 'short', year: '2-digit' }));
      t.style.left = pos(fmt(m)) + '%';
      ticks.appendChild(t);
    }
    scale.appendChild(ticks);
    g.appendChild(scale);
    const lanes = new Map();
    runs.forEach((ev) => {
      const k = ev.workspace || '—';
      if (!lanes.has(k)) lanes.set(k, []);
      lanes.get(k).push(ev);
    });
    Array.from(lanes.keys()).sort().forEach((name) => {
      const lane = el('div', 'lane');
      lane.appendChild(el('div', 'lane-label', name));
      const track = el('div', 'lane-track');
      const rowsEnd = [];
      lanes.get(name).sort((a, b) => a.date.localeCompare(b.date)).forEach((ev) => {
        let row = rowsEnd.findIndex((end) => end < ev.date);
        if (row === -1) { row = rowsEnd.length; rowsEnd.push(''); }
        rowsEnd[row] = ev.end || ev.date;
        const bar = eventChip(ev, false);
        bar.className = 'bar ev-' + (/backup/i.test(ev.title) ? 'purple' : ev.color);
        const left = pos(ev.date < fmt(s) ? fmt(s) : ev.date);
        const right = pos(ev.end && ev.end < fmt(e) ? fmt(addDays(parseDate(ev.end), 1)) : fmt(addDays(e, 1)));
        bar.style.left = left + '%';
        bar.style.width = Math.max(1.5, right - left) + '%';
        bar.style.top = (4 + row * 24) + 'px';
        track.appendChild(bar);
      });
      track.style.minHeight = (8 + rowsEnd.length * 24) + 'px';
      if (today >= fmt(s) && today <= fmt(e)) {
        const line = el('span', 'today-line');
        line.style.left = pos(today) + '%';
        line.title = 'Today';
        track.appendChild(line);
      }
      lane.appendChild(track);
      g.appendChild(lane);
    });
    wrap.appendChild(g);
    return wrap;
  }

  function renderList(events) {
    const list = events.filter((ev) => ev.type !== 'campaign_run').sort((a, b) => a.date.localeCompare(b.date));
    if (!list.length) return emptyNote([]) || el('div');
    const wrap = el('div', 'table-wrap');
    const t = el('table', 'table cal-list');
    const head = el('thead');
    const hr = el('tr');
    ['Date', 'Type', 'Event', 'Workspace', 'Source'].forEach((h) => hr.appendChild(el('th', '', h)));
    head.appendChild(hr);
    t.appendChild(head);
    const tb = el('tbody');
    list.forEach((ev) => {
      const tr = el('tr');
      tr.appendChild(el('td', 'nowrap', ev.end && ev.end !== ev.date ? `${ev.date} → ${ev.end}` : ev.date));
      const typeTd = el('td');
      const chip = el('span', 'cal-ev ev-' + ev.color);
      chip.appendChild(icon(ev.icon));
      chip.appendChild(el('span', '', ev.label));
      typeTd.appendChild(chip);
      tr.appendChild(typeTd);
      const td = el('td');
      if (ev.link) {
        const a = el('a', '', ev.title);
        a.href = ev.link;
        td.appendChild(a);
      } else td.textContent = ev.title;
      tr.appendChild(td);
      tr.appendChild(el('td', '', ev.workspace || '—'));
      tr.appendChild(el('td', 'muted small', ev.source === 'manual' ? 'Manual' : 'Automatic'));
      tb.appendChild(tr);
    });
    t.appendChild(tb);
    wrap.appendChild(t);
    return wrap;
  }

  root.addEventListener('click', (e) => {
    const v = e.target.closest('[data-view]');
    if (v) { state.view = v.dataset.view; localStorageSet('cal-view', state.view); load(); return; }
    const nav = e.target.closest('[data-cal]');
    if (!nav) return;
    const dir = nav.dataset.cal;
    const c = state.cursor;
    if (dir === 'today') state.cursor = startOfDay(new Date());
    else if (state.view === 'week') state.cursor = addDays(c, dir === 'next' ? 7 : -7);
    else state.cursor = new Date(c.getFullYear(), c.getMonth() + (dir === 'next' ? 1 : -1), 1);
    load();
  });
  ['cal-campaign', 'cal-manager'].forEach((id) => document.getElementById(id).addEventListener('change', load));
  document.getElementById('cal-types').addEventListener('change', load);
  load();
}

function startOfDay(d) { return new Date(d.getFullYear(), d.getMonth(), d.getDate()); }
function addDays(d, n) { return new Date(d.getFullYear(), d.getMonth(), d.getDate() + n); }
function parseDate(s) { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); }
function fmt(d) { return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; }
function diffDays(a, b) { return Math.round((startOfDay(b) - startOfDay(a)) / 86400000); }
