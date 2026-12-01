// Order builder & live customer lookup used by orders/add.php and orders/edit.php.
document.addEventListener('DOMContentLoaded', () => {
  const CD = window.CD;
  if (!CD) return;
  const $ = (s) => document.querySelector(s);
  const peso = (n) => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  const lines = new Map((CD.lines || []).map((l) => [l.code, Number(l.qty)]));
  const list = $('#lines');
  const form = $('#orderForm');

  const typeInputs = document.querySelectorAll('input[name=order_type]');
  const currentType = () => {
    const picked = document.querySelector('input[name=order_type]:checked');
    return picked ? picked.value : CD.type;
  };

  // Optional controls (customer_id <select> on edit.php; text-field autocomplete on add.php)
  const customerSel   = $('#customer_id');
  const nameInput     = $('#customer_name');
  const phoneInput    = $('#contact_number');
  const streetInput   = $('#street');
  const zoneSelect    = $('#zone_id');
  const selectedIdInp = $('#selected_customer_id');
  const matchList     = $('#customerMatches');
  const deliveryBox   = $('#deliveryFields');
  const walkinHint    = $('#walkinDefaultHint');
  const matchedHint   = $('#matchedHint');
  const matchedName   = $('#matchedNameText');
  const unlinkBtn     = $('#unlinkCustomerBtn');
  const registerBox   = $('#registerBox');

  function subtotal() {
    let s = 0;
    lines.forEach((qty, code) => {
      if (CD.services[code]) s += qty * CD.services[code].price;
    });
    return s;
  }

  function fee() {
    if (currentType() !== 'Delivery') return 0;
    if (zoneSelect) {
      const z = zoneSelect.value;
      return z && CD.zones && CD.zones[z] !== undefined ? Number(CD.zones[z]) : 0;
    }
    if (customerSel) {
      const c = CD.customers[customerSel.value];
      return c && c.fee ? Number(c.fee) : 0;
    }
    return CD.fee ? Number(CD.fee) : 0;
  }

  function syncCustomerMode() {
    if (!nameInput || !selectedIdInp) return;
    const isDeliv = currentType() === 'Delivery';
    const selId   = parseInt(selectedIdInp.value || '0', 10);
    const typed   = nameInput.value.trim();

    if (deliveryBox) deliveryBox.hidden = !isDeliv;
    nameInput.placeholder = isDeliv ? 'Full name (required)' : 'Search or type name';

    if (selId > 0 && CD.customers[selId]) {
      if (walkinHint) walkinHint.hidden = true;
      if (registerBox) registerBox.hidden = true;
      if (matchedHint) {
        matchedHint.hidden = false;
        if (matchedName) matchedName.textContent = CD.customers[selId].name;
      }
    } else if (typed !== '') {
      if (walkinHint) walkinHint.hidden = true;
      if (matchedHint) matchedHint.hidden = true;
      if (registerBox) registerBox.hidden = false;
    } else {
      if (matchedHint) matchedHint.hidden = true;
      if (registerBox) registerBox.hidden = true;
      if (walkinHint) walkinHint.hidden = isDeliv;
    }
  }

  function renderSuggestions() {
    if (!nameInput || !matchList || !CD.directory) return;
    const q = nameInput.value.trim().toLowerCase();
    const selId = parseInt(selectedIdInp.value || '0', 10);
    if (selId > 0) {
      matchList.hidden = true;
      return;
    }
    const matches = CD.directory.filter((c) => {
      if (!q) return true;
      return (
        c.name.toLowerCase().includes(q) ||
        c.phone.toLowerCase().includes(q) ||
        c.barangay.toLowerCase().includes(q)
      );
    }).slice(0, 6);

    if (!matches.length) {
      matchList.hidden = true;
      return;
    }
    matchList.replaceChildren();
    matches.forEach((c) => {
      const li = document.createElement('li');
      const btn = document.createElement('button');
      btn.type = 'button';
      const meta = [c.phone || 'No phone', c.barangay ? `Brgy. ${c.barangay} (+${peso(c.fee)})` : 'Walk-in'].join(' · ');
      btn.innerHTML = `<b></b><small></small>`;
      btn.querySelector('b').textContent = c.name;
      btn.querySelector('small').textContent = meta;
      btn.addEventListener('mousedown', (ev) => {
        ev.preventDefault();
        pickCustomer(c);
      });
      li.append(btn);
      matchList.append(li);
    });
    matchList.hidden = false;
  }

  function pickCustomer(c) {
    selectedIdInp.value = String(c.id);
    nameInput.value = c.name;
    if (phoneInput) phoneInput.value = c.phone || '';
    if (streetInput) streetInput.value = c.street || '';
    if (zoneSelect) zoneSelect.value = c.zone_id || '';
    if (matchList) matchList.hidden = true;
    syncCustomerMode();
    totals();
  }

  if (nameInput && selectedIdInp) {
    nameInput.addEventListener('focus', renderSuggestions);
    nameInput.addEventListener('input', () => {
      const selId = parseInt(selectedIdInp.value || '0', 10);
      if (selId > 0 && CD.customers[selId] && nameInput.value.trim() !== CD.customers[selId].name) {
        selectedIdInp.value = '';
      }
      syncCustomerMode();
      renderSuggestions();
    });
    nameInput.addEventListener('blur', () => {
      setTimeout(() => { if (matchList) matchList.hidden = true; }, 120);
    });
    nameInput.addEventListener('keydown', (ev) => {
      if (ev.key === 'Escape' && matchList) matchList.hidden = true;
    });
  }

  if (unlinkBtn && selectedIdInp) {
    unlinkBtn.addEventListener('click', () => {
      selectedIdInp.value = '';
      syncCustomerMode();
      if (nameInput) nameInput.focus();
    });
  }

  function render() {
    list.replaceChildren();
    form.querySelectorAll('input.item-hidden').forEach((n) => n.remove());

    lines.forEach((qty, code) => {
      const s = CD.services[code];
      if (!s) return;
      const li = document.createElement('li');
      li.className = 'line';
      li.innerHTML = `<div><b></b><small class="muted"></small></div>
        <div class="ctl">
          <button type="button" class="step" data-act="minus" aria-label="Decrease quantity">−</button>
          <button type="button" class="step" data-act="plus" aria-label="Increase quantity">+</button>
          <span class="amt"></span>
          <button type="button" class="secondary outline btn-xs" data-act="rm" title="Remove item">✕</button>
        </div>`;
      li.querySelector('b').textContent = s.name;
      li.querySelector('small').textContent = `${qty} × ${peso(s.price)}`;
      li.querySelector('.amt').textContent = peso(qty * s.price);
      li.querySelector('[data-act=minus]').onclick = () => { if (qty > 1) lines.set(code, qty - 1); else if (lines.size > 1) lines.delete(code); render(); };
      li.querySelector('[data-act=plus]').onclick = () => { lines.set(code, Math.min(999, qty + 1)); render(); };
      li.querySelector('[data-act=rm]').onclick = () => { if (lines.size > 1) { lines.delete(code); render(); } };
      list.append(li);

      const h = document.createElement('input');
      h.type = 'hidden'; h.className = 'item-hidden'; h.name = `items[${code}]`; h.value = qty;
      form.append(h);
    });
    totals();
  }

  function totals() {
    const sub = subtotal();
    const f = fee();
    $('#subtotalText').textContent = peso(sub);
    $('#feeRow').hidden = currentType() !== 'Delivery';
    $('#feeText').textContent = peso(f);
    $('#grandText').textContent = peso(sub + f);

    const warn = $('#deliveryWarn');
    if (warn && customerSel) {
      const c = CD.customers[customerSel.value];
      warn.hidden = !(currentType() === 'Delivery' && c && !c.ready);
    }

    syncCustomerMode();

    const opt = $('#payOption');
    if (opt) {
      $('#partialBox').hidden = opt.value !== 'partial';
      const amt = parseFloat(($('#amount') || {}).value) || 0;
      const paid = opt.value === 'full' ? sub + f : opt.value === 'partial' ? Math.min(amt, sub + f) : 0;
      $('#balanceText').textContent = peso(Math.max(sub + f - paid, 0));
    }
  }

  $('#addItem').onclick = () => {
    const code = $('#service').value;
    const qty = Math.max(1, Math.min(999, parseInt($('#addQty').value, 10) || 1));
    lines.set(code, Math.min(999, (lines.get(code) || 0) + qty));
    $('#addQty').value = 1;
    render();
  };

  typeInputs.forEach((r) => r.addEventListener('change', totals));
  if (customerSel) customerSel.addEventListener('change', totals);
  if (zoneSelect) zoneSelect.addEventListener('change', totals);
  ['#payOption', '#amount'].forEach((s) => { const n = $(s); if (n) { n.addEventListener('input', totals); n.addEventListener('change', totals); } });

  form.addEventListener('submit', (ev) => {
    if (lines.size === 0) { ev.preventDefault(); alert('Add at least one item.'); }
  });

  if (lines.size === 0 && $('#service')) lines.set($('#service').value, 1);
  render();
});
