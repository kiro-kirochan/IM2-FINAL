<?php
// Shared pieces of the Add / Edit order screens: the item builder box and the
// JavaScript data it needs.

function builder_data(array $customers, array $lines, string $type, float $fee = 0): array
{
    $services = [];
    foreach (q_all('SELECT service_code, service_name, unit_price FROM services') as $s) {
        $services[$s['service_code']] = ['name' => $s['service_name'], 'price' => (float)$s['unit_price']];
    }
    foreach ($lines as $l) {
        if (isset($l['price'], $services[$l['code']])) $services[$l['code']]['price'] = (float)$l['price'];
    }

    $custsById = [];
    $directory = [];
    foreach ($customers as $c) {
        $id = (int)$c['customer_id'];
        $entry = [
            'id'       => $id,
            'name'     => $c['full_name'],
            'phone'    => (string)($c['contact_number'] ?? ''),
            'street'   => (string)($c['street'] ?? ''),
            'zone_id'  => $c['zone_id'] !== null ? (string)$c['zone_id'] : '',
            'barangay' => (string)($c['barangay'] ?? ''),
            'fee'      => $c['delivery_fee'] !== null ? (float)$c['delivery_fee'] : 0,
            'ready'    => !empty($c['contact_number']) && !empty($c['street']) && !empty($c['zone_id']),
        ];
        $custsById[$id] = $entry;
        if (!empty($c['is_registered']) && !is_walkin_customer($id)) {
            $directory[] = $entry;
        }
    }

    $zoneFees = [];
    foreach (zones() as $z) {
        $zoneFees[(int)$z['zone_id']] = (float)$z['delivery_fee'];
    }

    return [
        'services'  => $services,
        'customers' => $custsById,
        'directory' => $directory,
        'zones'     => $zoneFees,
        'type'      => $type,
        'fee'       => $fee,
        'lines'     => array_map(fn($l) => ['code' => $l['code'], 'qty' => (int)$l['qty']], $lines),
    ];
}

function render_item_builder(array $services): void
{ ?>
  <label for="service">Add service / item</label>
  <fieldset role="group" class="order-adder">
    <select id="service" aria-label="Service">
      <?php foreach ($services as $s): ?>
        <option value="<?= e($s['service_code']) ?>"><?= e($s['service_name']) ?> — <?= peso($s['unit_price']) ?></option>
      <?php endforeach; ?>
    </select>
    <input id="addQty" type="number" min="1" max="999" value="1" aria-label="Quantity">
    <button type="button" id="addItem" class="secondary">+ Add</button>
  </fieldset>

  <ul class="lines" id="lines"></ul>

  <div class="totals">
    <div><span>Items subtotal</span><span id="subtotalText">₱0.00</span></div>
    <div id="feeRow" hidden><span>Delivery fee</span><span id="feeText">₱0.00</span></div>
    <div class="grand"><span>Order total</span><span id="grandText">₱0.00</span></div>
  </div>
<?php }
