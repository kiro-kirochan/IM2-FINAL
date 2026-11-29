<?php
// Shared pieces of the Add / Edit order screens.

function builder_data(array $customers, array $lines, string $type): array
{
    $products = [];
    foreach (q_all('SELECT product_code, product_name, current_unit_price FROM products') as $p) {
        $products[$p['product_code']] = ['name' => $p['product_name'], 'price' => (float)$p['current_unit_price']];
    }
    // On an existing order keep the price that was charged at the time.
    foreach ($lines as $l) {
        if (isset($l['price'], $products[$l['code']])) $products[$l['code']]['price'] = (float)$l['price'];
    }
    $custs = [];
    foreach ($customers as $c) {
        $custs[$c['customer_id']] = [
            'name' => $c['full_name'], 'system' => (bool)$c['is_system'],
            'phone' => (string)$c['contact_number'], 'street' => (string)$c['street'], 'zone' => $c['zone_id'] ? (string)$c['zone_id'] : '',
        ];
    }
    $zones = [];
    foreach (zones() as $z) $zones[$z['zone_id']] = (float)$z['delivery_fee'];
    return ['products' => $products, 'customers' => $custs, 'zones' => $zones, 'type' => $type,
            'lines' => array_map(fn($l) => ['code' => $l['code'], 'qty' => (int)$l['qty']], $lines)];
}

// Phone / address / delivery date rows (step 3 of the workflow).
// $v keys: customer_id, contact_number, street, zone_id, delivery_date, notes
function render_customer_block(array $customers, array $v, string $type): void
{
    $isSystem = false;
    foreach ($customers as $c) if ((int)$c['customer_id'] === (int)$v['customer_id']) $isSystem = (bool)$c['is_system'];
    ?>
  <div class="frow"><label class="b req" for="customer_id">Customer</label>
    <select name="customer_id" id="customer_id">
      <?php foreach ($customers as $c): ?>
        <option value="<?= (int)$c['customer_id'] ?>" <?= (int)$v['customer_id'] === (int)$c['customer_id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?><?= $c['contact_number'] ? ' — ' . e($c['contact_number']) : '' ?></option>
      <?php endforeach; ?>
    </select>
    <a class="small" href="<?= e(url('customers/add.php')) ?>" target="_blank">+ Register new</a></div>

  <div class="note-box" id="deliveryWarn" hidden>⚠ The built-in <b>Walk-in Customer</b> cannot be used for delivery. Register the customer first, then reload this page.</div>

  <div class="frow"><label for="contact_number">Contact number</label>
    <input name="contact_number" id="contact_number" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($v['contact_number']) ?>" <?= $isSystem ? 'disabled' : '' ?>>
    <span class="hint">Required for delivery</span></div>

  <div id="addrRows" <?= $type === 'Delivery' ? '' : 'hidden' ?>>
    <div class="frow"><label for="street" class="req">House no. / Street / Purok</label>
      <input name="street" id="street" maxlength="100" placeholder="e.g., Purok 3, Rizal St." value="<?= e($v['street']) ?>" <?= $isSystem ? 'disabled' : '' ?>><span></span></div>
    <div class="frow"><label for="zone_id" class="req">Barangay</label>
      <select name="zone_id" id="zone_id" <?= $isSystem ? 'disabled' : '' ?>>
        <option value="">— choose —</option>
        <?php foreach (zones() as $z): ?>
          <option value="<?= (int)$z['zone_id'] ?>" <?= (string)$v['zone_id'] === (string)$z['zone_id'] ? 'selected' : '' ?>><?= e($z['barangay']) ?> (+<?= peso($z['delivery_fee']) ?>)</option>
        <?php endforeach; ?>
      </select><span class="hint">Sets the delivery fee</span></div>
    <div class="frow"><label for="delivery_date">Delivery date</label>
      <input type="date" name="delivery_date" id="delivery_date" value="<?= e($v['delivery_date']) ?>"><span class="hint">When the customer wants it</span></div>
  </div>

  <div class="frow"><label for="notes">Notes</label>
    <input name="notes" id="notes" maxlength="255" placeholder="landmark, gate color, special request" value="<?= e($v['notes']) ?>"><span></span></div>
<?php }

// Validates the customer details typed on the order form. Returns [updates|null, error|null].
// updates = columns to save on the customer record (null = nothing to save).
function check_customer_details(array $cust, string $type, array $in): array
{
    if ($cust['is_system']) {
        return $type === 'Delivery'
            ? [null, 'The Walk-in Customer cannot be used for delivery. Register the customer first.']
            : [null, null];
    }
    $phoneErr = null;
    $phone = clean_phone($in['contact_number'], $phoneErr);
    if ($phoneErr) return [null, $phoneErr];
    $up = ['contact_number' => $phone ?? $cust['contact_number']];
    if ($type === 'Delivery') {
        if (!$up['contact_number']) return [null, 'Enter the customer\'s contact number for a delivery order.'];
        if ($in['street'] === '') return [null, 'Enter the house number / street for a delivery order.'];
        if (!$in['zone_id'] || !q_val('SELECT 1 FROM delivery_zones WHERE zone_id = ? AND is_deleted = 0', [(int)$in['zone_id']])) return [null, 'Choose the customer\'s barangay.'];
        $up['street'] = $in['street'];
        $up['zone_id'] = (int)$in['zone_id'];
    }
    return [$up, null];
}

function apply_customer_details(int $customerId, ?array $up): void
{
    if (!$up) return;
    $sets = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($up)));
    q("UPDATE customers SET $sets WHERE customer_id = :id", $up + ['id' => $customerId]);
}

// Returns [Y-m-d|null, error|null]
function check_delivery_date(string $type, string $raw, bool $mustBeFuture): array
{
    if ($type !== 'Delivery' || $raw === '') return [null, null];
    $d = DateTime::createFromFormat('Y-m-d', $raw);
    if (!$d || $d->format('Y-m-d') !== $raw) return [null, 'Enter a valid delivery date.'];
    if ($mustBeFuture && $raw < date('Y-m-d')) return [null, 'The delivery date cannot be in the past.'];
    return [$raw, null];
}

function render_item_builder(array $activeProducts): void
{ ?>
  <div class="adder">
    <select id="product" aria-label="Gallon type">
      <?php foreach ($activeProducts as $p): ?>
        <option value="<?= e($p['product_code']) ?>"><?= e($p['product_name']) ?> — <?= peso($p['current_unit_price']) ?></option>
      <?php endforeach; ?>
    </select>
    <input id="addQty" type="number" min="1" max="999" value="1" aria-label="Number of gallons">
    <button type="button" id="addItem" class="btn">+ Add</button>
  </div>
  <ul class="lines" id="lines"></ul>
  <div class="totals">
    <div><span>Items subtotal</span><span id="subtotalText">₱0.00</span></div>
    <div id="feeRow" hidden><span>Delivery fee</span><span id="feeText">₱0.00</span></div>
    <div class="grand"><span>Order total</span><span id="grandText">₱0.00</span></div>
  </div>
<?php }
