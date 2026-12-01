<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/order_builder.php';

$customers = all_customers();
$services  = all_services();
$allZones  = zones();

$old = [
    'order_type'           => 'Walk-in',
    'selected_customer_id' => '',
    'customer_name'        => '',
    'contact_number'       => '',
    'street'               => '',
    'zone_id'              => '',
    'register_customer'    => 1,
    'pay_option'           => 'unpaid',
    'amount'               => '',
];
if (!is_post() && !empty($_GET['customer_id'])) {
    $pre = q_one('SELECT * FROM customers WHERE customer_id = ?', [(int)$_GET['customer_id']]);
    if ($pre && !is_walkin_customer((int)$pre['customer_id'])) {
        $old['selected_customer_id'] = (string)$pre['customer_id'];
        $old['customer_name']        = (string)$pre['full_name'];
        $old['contact_number']       = (string)($pre['contact_number'] ?? '');
        $old['street']               = (string)($pre['street'] ?? '');
        $old['zone_id']              = $pre['zone_id'] !== null ? (string)$pre['zone_id'] : '';
    }
}
$lines = [];
$error = null;

if (is_post()) {
    $old = [
        'order_type'           => post('order_type', 'Walk-in'),
        'selected_customer_id' => post('selected_customer_id'),
        'customer_name'        => post('customer_name'),
        'contact_number'       => post('contact_number'),
        'street'               => post('street'),
        'zone_id'              => post('zone_id'),
        'register_customer'    => isset($_POST['register_customer']) ? 1 : 0,
        'pay_option'           => post('pay_option', 'unpaid'),
        'amount'               => post('amount'),
    ];

    $valid = array_column($services, 'service_code');
    foreach ((array)($_POST['items'] ?? []) as $code => $qty) {
        $qty = (int)$qty;
        if (in_array($code, $valid, true) && $qty >= 1 && $qty <= 999) $lines[] = ['code' => $code, 'qty' => $qty];
    }

    $phoneErr = null;
    $cleanPhone = clean_phone($old['contact_number'], $phoneErr);
    $zoneId = $old['zone_id'] !== '' ? (int)$old['zone_id'] : null;
    $isDelivery = $old['order_type'] === 'Delivery';

    if (!in_array($old['order_type'], ['Walk-in', 'Delivery'], true)) {
        $error = 'Choose Walk-in or Delivery.';
    } elseif ($phoneErr) {
        $error = $phoneErr;
    } elseif ($isDelivery && $old['customer_name'] === '') {
        $error = 'Enter the customer name for a delivery order.';
    } elseif ($isDelivery && ($cleanPhone === null || $old['street'] === '' || $zoneId === null)) {
        $error = 'Delivery orders require a contact number, street, and barangay.';
    } elseif ($zoneId !== null && !q_val('SELECT 1 FROM delivery_zones WHERE zone_id = ?', [$zoneId])) {
        $error = 'Choose a valid barangay.';
    } elseif (!$lines) {
        $error = 'Add at least one item.';
    } elseif (!in_array($old['pay_option'], ['unpaid', 'full', 'partial'], true)) {
        $error = 'Invalid payment option.';
    } elseif ($old['pay_option'] === 'partial' && !((float)$old['amount'] > 0)) {
        $error = 'Enter the amount received for a partial payment.';
    }

    if (!$error) {
        try {
            db()->beginTransaction();

            $selId = (int)$old['selected_customer_id'];
            $existingCust = ($selId > 0 && !is_walkin_customer($selId))
                ? q_one('SELECT * FROM customers WHERE customer_id = ?', [$selId])
                : null;

            if ($existingCust) {
                // Linked regular customer: persist any updated phone / delivery address details
                if ($isDelivery) {
                    q('UPDATE customers SET contact_number = ?, street = ?, zone_id = ? WHERE customer_id = ?',
                      [$cleanPhone, $old['street'], $zoneId, $selId]);
                } elseif ($cleanPhone !== null || $old['contact_number'] === '') {
                    q('UPDATE customers SET contact_number = ? WHERE customer_id = ?', [$cleanPhone, $selId]);
                }
                $customerId = $selId;
            } elseif ($old['customer_name'] === '') {
                // Blank Walk-in -> built-in anonymous Walk-in Customer
                $customerId = WALKIN_CUSTOMER_ID;
            } else {
                // New customer: is_registered = 1 (Directory) or 0 (One-time / Archive only)
                q('INSERT INTO customers (full_name, contact_number, street, zone_id, is_registered) VALUES (?, ?, ?, ?, ?)', [
                    $old['customer_name'],
                    $cleanPhone,
                    $isDelivery && $old['street'] !== '' ? $old['street'] : null,
                    $isDelivery ? $zoneId : null,
                    $old['register_customer'] ? 1 : 0,
                ]);
                $customerId = (int)db()->lastInsertId();
            }

            q('INSERT INTO orders (customer_id, order_type) VALUES (?, ?)', [$customerId, $old['order_type']]);
            $orderNo = (int)db()->lastInsertId();
            foreach ($lines as $l) {
                q('INSERT INTO order_quantity (order_no, service_code, qty, unit_price_charged) VALUES (?, ?, ?, 0)',
                  [$orderNo, $l['code'], $l['qty']]);
            }

            $receipt = null;
            if ($old['pay_option'] !== 'unpaid') {
                $total = (float)q_val('SELECT order_total FROM v_order_summary WHERE order_no = ?', [$orderNo]);
                $amt = $old['pay_option'] === 'full' ? $total : (float)$old['amount'];
                q('CALL sp_record_payment(?, ?, @receipt)', [$orderNo, $amt]);
                $receipt = q_val('SELECT @receipt');
            }

            db()->commit();
            flash('ok', 'Saved ' . order_label($orderNo) . ($receipt ? " · receipt $receipt." : '. Claim stub issued (not proof of payment).'));
            redirect('orders/view.php?order_no=' . $orderNo);
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            $error = db_message($e);
        }
    }
}

$CD = builder_data($customers, $lines, $old['order_type']);
page_start('New Order', 'orders', [
    'sub' => 'Type or search a customer, add services, then record payment or issue an unpaid claim stub.',
    'scripts' => ['assets/js/order-form.js'],
    'actions' => head_link('orders/', '← All orders', 'secondary outline btn-sm'),
]); ?>
<script>window.CD = <?= json_encode($CD, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>

<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<form method="post" id="orderForm" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="selected_customer_id" id="selected_customer_id" value="<?= e($old['selected_customer_id']) ?>">

  <div class="grid-split">
    <article>
      <header><h2>Customer &amp; payment</h2></header>

      <label>Order type</label>
      <div class="segmented" role="radiogroup" aria-label="Order type">
        <label><input type="radio" name="order_type" value="Walk-in" <?= $old['order_type'] === 'Walk-in' ? 'checked' : '' ?>><span>Walk-in</span></label>
        <label><input type="radio" name="order_type" value="Delivery" <?= $old['order_type'] === 'Delivery' ? 'checked' : '' ?>><span>Delivery</span></label>
      </div>

      <div class="grid">
        <div class="autocomplete-wrap">
          <label for="customer_name">Customer name</label>
          <input name="customer_name" id="customer_name" maxlength="100" autocomplete="off"
                 placeholder="Search or type name"
                 value="<?= e($old['customer_name']) ?>">
          <ul class="autocomplete-list" id="customerMatches" hidden></ul>
        </div>
        <div>
          <label for="contact_number">Contact number</label>
          <input name="contact_number" id="contact_number" maxlength="20"
                 placeholder="09XX XXX XXXX"
                 value="<?= e($old['contact_number']) ?>">
        </div>
      </div>

      <div class="customer-mode-bar" id="walkinDefaultHint">
        <span>Leave name blank for an anonymous <b>Walk-in Customer</b> order, or type a name to search regulars / enter a customer.</span>
      </div>

      <div class="customer-mode-bar is-matched" id="matchedHint" hidden>
        <span>Linked to registered record <b id="matchedNameText"></b>. Editing phone or address here updates their saved details.</span>
        <button type="button" class="secondary outline btn-xs" id="unlinkCustomerBtn">Enter as new</button>
      </div>

      <label class="register-switch-card" id="registerBox" hidden>
        <input type="checkbox" role="switch" name="register_customer" id="register_customer" value="1" <?= $old['register_customer'] ? 'checked' : '' ?>>
        <span>
          <strong>Register to Customer Directory</strong>
          <small class="muted">Keep on for regular customers. Turn off for a <b>one-time customer</b> (saved under One-time / Archive only).</small>
        </span>
      </label>

      <div class="grid" id="deliveryFields" <?= $old['order_type'] === 'Delivery' ? '' : 'hidden' ?>>
        <label>
          <span class="req">House no. / Street / Purok</span>
          <input name="street" id="street" maxlength="100" placeholder="Purok 3, Rizal St." value="<?= e($old['street']) ?>">
        </label>
        <label>
          <span class="req">Barangay <small class="muted">(sets fee)</small></span>
          <select name="zone_id" id="zone_id">
            <option value="">— Select barangay —</option>
            <?php foreach ($allZones as $z): ?>
              <option value="<?= (int)$z['zone_id'] ?>" <?= (string)$old['zone_id'] === (string)$z['zone_id'] ? 'selected' : '' ?>>
                <?= e($z['barangay']) ?> (+<?= peso($z['delivery_fee']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <hr>

      <label>
        <span>Payment status</span>
        <select name="pay_option" id="payOption">
          <option value="unpaid"  <?= $old['pay_option'] === 'unpaid'  ? 'selected' : '' ?>>Unpaid — issue claim stub</option>
          <option value="full"    <?= $old['pay_option'] === 'full'    ? 'selected' : '' ?>>Paid in full</option>
          <option value="partial" <?= $old['pay_option'] === 'partial' ? 'selected' : '' ?>>Partial payment</option>
        </select>
      </label>

      <div class="grid" id="partialBox" hidden>
        <label>
          <span>Amount received (₱)</span>
          <input type="number" step="0.01" min="0.01" name="amount" id="amount" value="<?= e($old['amount']) ?>">
        </label>
        <div>
          <span class="small muted" style="display:block;margin-bottom:0.35rem">Remaining balance</span>
          <strong id="balanceText" style="font-size:1.25rem;font-variant-numeric:tabular-nums">₱0.00</strong>
        </div>
      </div>

      <p class="muted small" id="balanceLine" style="margin-bottom:0">
        An unpaid order prints a claim stub marked <b>“not proof of payment”</b>.
      </p>
    </article>

    <article>
      <header><h2>Order items</h2></header>
      <?php render_item_builder($services); ?>
      <div class="form-actions" style="margin-top:1rem">
        <button type="submit">Save order &amp; issue slip</button>
        <a role="button" class="secondary outline" href="<?= e(url('orders/')) ?>">Cancel</a>
      </div>
    </article>
  </div>
</form>
<?php page_end();
