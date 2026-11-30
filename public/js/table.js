// Data tables: debounced server-side search, filter auto-submit, loading skeleton, clickable rows.
export function initTables(root = document) {
  root.querySelectorAll('form[data-table-filters]').forEach((form) => {
    if (form.dataset.bound) return;
    form.dataset.bound = '1';
    let t = null;
    form.querySelectorAll('input[type=search]').forEach((input) => {
      input.addEventListener('input', () => {
        clearTimeout(t);
        t = setTimeout(() => submitWithSkeleton(form), 400);
      });
    });
    form.querySelectorAll('select, input[type=date], input[type=checkbox]').forEach((el) => {
      el.addEventListener('change', () => submitWithSkeleton(form));
    });
  });
  root.querySelectorAll('tr[data-href]').forEach((tr) => {
    if (tr.dataset.bound) return;
    tr.dataset.bound = '1';
    tr.classList.add('clickable');
    tr.addEventListener('click', (e) => {
      if (e.target.closest('a,button,input,select,label,form,.dropdown')) return;
      window.location.href = tr.dataset.href;
    });
  });
}

function submitWithSkeleton(form) {
  const table = document.querySelector(form.dataset.tableFilters || 'table.table');
  if (table && table.tBodies[0]) {
    const cols = table.tHead ? table.tHead.rows[table.tHead.rows.length - 1].cells.length : 4;
    const rows = Array.from({ length: 5 }, () => '<tr>' + '<td><span class="skeleton"></span></td>'.repeat(cols) + '</tr>').join('');
    table.tBodies[0].innerHTML = rows;
  }
  form.requestSubmit ? form.requestSubmit() : form.submit();
}
