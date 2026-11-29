// Order builder used by orders/add.php and orders/edit.php.
// window.CD = { products, customers, zones, lines, type }
document.addEventListener('DOMContentLoaded', () => {
  const CD = window.CD;
  if (!CD) return;
  const $ = (s) => document.querySelector(s);
  const peso = (n) => '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  const lines = new Map((CD.lines || []).map((l) => [l.code, Number(l.qty)]));
  const list = $('#lines');
  const form = $('#orderForm');
  const customerSel = $('#customer_id');
  const zoneSel = $('#zone_id');
  const phone = $('#contact_number');
  const street = $('#street');

  const currentType = () => {
    const picked = document.querySelector('input[name=order_type]:checked');
    return picked ? picked.value : CD.type;
  };
  const subtotal = () => { let s = 0; lines.forEach((q, c) => (s += q * CD.products[c].price)); return s; };
  const fee = () => (currentType() === 'Delivery' && zoneSel && zoneSel.value && CD.zones[zoneSel.value]) || 0;

  function render() {
    list.replaceChildren();
    form.querySelectorAll('input.item-hidden').forEach((n) => n.remove());
    lines.forEach((qty, code) => {
      const p = CD.products[code];
      const li = document.createElement('li');
      li.className = 'line';
      li.innerHTML = `<div><b></b><small class="muted"></small></div>
        <div class="ctl">
          <button type="button" class="step" data-act="minus" aria-label="less">−</button>
          <button type="button" class="step" data-act="plus" aria-label="more">+</button>
          <span class="amt"></span>
          <button type="button" class="btn btn-sm btn-light" data-act="rm" title="Remove">✕</button>
        </div>`;
      li.querySelector('b').textContent = p.name;
      li.querySelector('small').textContent = `${qty} × ${peso(p.price)}`;
      li.querySelector('.amt').textContent = peso(qty * p.price);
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
    const isDelivery = currentType() === 'Delivery';
    const sub = subtotal(), f = fee();
    $('#subtotalText').textContent = peso(sub);
    $('#feeRow').hidden = !isDelivery;
    $('#feeText').textContent = peso(f);
    $('#grandText').textContent = peso(sub + f);
    $('#addrRows').hidden = !isDelivery;
    const c = CD.customers[customerSel.value];
    $('#deliveryWarn').hidden = !(isDelivery && c && c.system);

    const opt = $('#payOption');
    if (opt) {
      $('#partialBox').hidden = opt.value !== 'partial';
      $('#modeBox').hidden = opt.value === 'unpaid';
      const amt = parseFloat(($('#amount') || {}).value) || 0;
      const paid = opt.value === 'full' ? sub + f : opt.value === 'partial' ? Math.min(amt, sub + f) : 0;
      $('#balanceText').textContent = peso(Math.max(sub + f - paid, 0));
    }
  }

  // choosing another customer fills in their saved phone / address
  customerSel.addEventListener('change', () => {
    const c = CD.customers[customerSel.value];
    if (!c) return;
    phone.value = c.phone; street.value = c.street; zoneSel.value = c.zone;
    [phone, street, zoneSel].forEach((n) => (n.disabled = c.system));
    totals();
  });

  $('#addItem').onclick = () => {
    const code = $('#product').value;
    const qty = Math.max(1, Math.min(999, parseInt($('#addQty').value, 10) || 1));
    lines.set(code, Math.min(999, (lines.get(code) || 0) + qty));
    $('#addQty').value = 1;
    render();
  };

  document.querySelectorAll('input[name=order_type]').forEach((r) => r.addEventListener('change', totals));
  if (zoneSel) zoneSel.addEventListener('change', totals);
  ['#payOption', '#amount'].forEach((s) => { const n = $(s); if (n) { n.addEventListener('input', totals); n.addEventListener('change', totals); } });

  form.addEventListener('submit', (ev) => {
    if (lines.size === 0) { ev.preventDefault(); alert('Add at least one item.'); }
  });

  if (lines.size === 0 && $('#product')) lines.set($('#product').value, 1);
  render();
});
