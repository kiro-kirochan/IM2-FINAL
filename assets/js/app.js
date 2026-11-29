// Small helpers shared by every page (no libraries needed).
document.addEventListener('DOMContentLoaded', () => {
  // 1. <form data-confirm="Are you sure?"> asks before submitting
  document.querySelectorAll('form[data-confirm]').forEach((f) => {
    f.addEventListener('submit', (ev) => {
      if (!confirm(f.dataset.confirm)) ev.preventDefault();
    });
  });

  // 2. <table class="dt"> becomes a searchable, sortable, paged list
  //    (search box, click a header to sort, "Showing 1 to 10 of 25 entries")
  document.querySelectorAll('table.dt').forEach(initTable);

  function initTable(table) {
    const PAGE = parseInt(table.dataset.page || '10', 10);
    const tbody = table.tBodies[0];
    const heads = [...table.tHead.rows[0].cells];
    const all = [...tbody.rows].filter((r) => !r.querySelector('td.empty'));
    const emptyRow = [...tbody.rows].find((r) => r.querySelector('td.empty'));
    let query = '', page = 1, sortCol = -1, sortDir = 1, view = all.slice();

    const wrap = document.createElement('div');
    wrap.className = 'dt-wrap';
    const top = document.createElement('div');
    top.className = 'dt-top';
    top.innerHTML = '<span>Search:</span><input type="search" aria-label="Search">';
    const bot = document.createElement('div');
    bot.className = 'dt-bot';
    bot.innerHTML = '<span class="info"></span><span class="dt-pager"></span>';
    const holder = table.closest('.table-wrap') || table;
    holder.parentNode.insertBefore(wrap, holder);
    wrap.append(top, holder, bot);
    const search = top.querySelector('input');
    const info = bot.querySelector('.info');
    const pager = bot.querySelector('.dt-pager');

    const text = (r) => r.textContent.toLowerCase().replace(/\s+/g, ' ');
    const cellVal = (r, i) => {
      const t = r.cells[i].textContent.trim();
      const n = parseFloat(t.replace(/[₱,]/g, ''));
      return /^[₱\-\d.,\s]+$/.test(t) && !isNaN(n) ? n : t.toLowerCase();
    };

    heads.forEach((th, i) => {
      if (th.dataset.nosort !== undefined || !th.textContent.trim()) return;
      th.dataset.sort = '1';
      th.addEventListener('click', () => {
        sortDir = sortCol === i ? -sortDir : 1;
        sortCol = i;
        heads.forEach((h) => h.classList.remove('asc', 'desc'));
        th.classList.add(sortDir === 1 ? 'asc' : 'desc');
        apply();
      });
    });

    search.addEventListener('input', () => { query = search.value.trim().toLowerCase(); page = 1; apply(); });

    function apply() {
      view = all.filter((r) => !query || text(r).includes(query));
      if (sortCol >= 0) {
        view.sort((a, b) => {
          const x = cellVal(a, sortCol), y = cellVal(b, sortCol);
          return (x > y ? 1 : x < y ? -1 : 0) * sortDir;
        });
      }
      const pages = Math.max(1, Math.ceil(view.length / PAGE));
      page = Math.min(page, pages);
      const start = (page - 1) * PAGE;
      tbody.replaceChildren(...view.slice(start, start + PAGE));
      if (!view.length && emptyRow) {
        emptyRow.querySelector('td').textContent = all.length ? 'No matching records found.' : emptyRow.querySelector('td').textContent;
        tbody.append(emptyRow);
      }
      info.textContent = view.length
        ? `Showing ${start + 1} to ${Math.min(start + PAGE, view.length)} of ${view.length} entries`
        : `Showing 0 to 0 of 0 entries`;
      drawPager(pages);
    }

    function drawPager(pages) {
      pager.replaceChildren();
      const mk = (label, go, on, dis) => {
        const b = document.createElement('button');
        b.type = 'button'; b.textContent = label; b.disabled = !!dis;
        if (on) b.classList.add('on');
        b.onclick = () => { page = go; apply(); };
        pager.append(b);
      };
      if (pages <= 1) return;
      mk('‹', page - 1, false, page === 1);
      for (let p = 1; p <= pages; p++) if (p === 1 || p === pages || Math.abs(p - page) <= 1) mk(String(p), p, p === page, false);
      mk('›', page + 1, false, page === pages);
    }
    apply();
  }

  // 3. Tabs: <div class="tabs"><nav><button data-tab="a">..</button></nav><div class="tab-panel" id="a">..
  document.querySelectorAll('.tabs').forEach((box) => {
    const btns = [...box.querySelectorAll(':scope > nav button')];
    const panels = [...box.querySelectorAll(':scope > .tab-panel')];
    const show = (id) => {
      btns.forEach((b) => b.classList.toggle('on', b.dataset.tab === id));
      panels.forEach((p) => (p.hidden = p.id !== id));
    };
    btns.forEach((b) => b.addEventListener('click', () => show(b.dataset.tab)));
    show((btns.find((b) => b.classList.contains('on')) || btns[0]).dataset.tab);
  });

  // 4. <button data-print> prints the page
  document.querySelectorAll('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

  // 5. <button data-copy="#id"> copies the text of an element
  document.querySelectorAll('[data-copy]').forEach((b) => {
    b.addEventListener('click', async () => {
      const src = document.querySelector(b.dataset.copy);
      if (!src) return;
      try {
        await navigator.clipboard.writeText(src.value || src.innerText);
        const old = b.textContent;
        b.textContent = 'Copied!';
        setTimeout(() => (b.textContent = old), 1200);
      } catch {
        alert('Clipboard blocked by the browser.');
      }
    });
  });

  // 6. Auto-hide success messages
  document.querySelectorAll('.flash-ok').forEach((f) => setTimeout(() => (f.style.display = 'none'), 6000));
});
