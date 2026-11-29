<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/order_builder.php';

$customers = active_customers();
$products  = active_products();
$walkinId  = (int)(q_val('SELECT customer_id FROM customers WHERE is_system = 1 AND is_deleted = 0 LIMIT 1') ?? 0);

$old = ['order_type' => 'Walk-in', 'customer_id' => (int)($_GET['customer_id'] ?? $walkinId), 'contact_number' => '', 'street' => '', 'zone_id' => '',
        'delivery_date' => '', 'notes' => '', 'pay_option' => 'unpaid', 'mode' => 'Cash', 'amount' => ''];
if (!is_post()) {   // pre-fill from the chosen customer (e.g. coming from the customer list)
    foreach ($customers as $c) if ((int)$c['customer_id'] === $old['customer_id'] && !$c['is_system']) {
        $old['contact_number'] = (string)$c['contact_number']; $old['street'] = (string)$c['street']; $old['zone_id'] = (string)$c['zone_id'];
    }
}
$lines = [];
$error = null;

if (is_post()) {
    $old = array_merge($old, [
        'order_type' => post('order_type'), 'customer_id' => (int)post('customer_id'), 'contact_number' => post('contact_number'),
        'street' => post('street'), 'zone_id' => post('zone_id'), 'delivery_date' => post('delivery_date'), 'notes' => post('notes'),
        'pay_option' => post('pay_option', 'unpaid'), 'mode' => post('mode', 'Cash'), 'amount' => post('amount'),
    ]);
    $valid = array_column($products, 'product_code');
    foreach ((array)($_POST['items'] ?? []) as $code => $qty) {
        $qty = (int)$qty;
        if (in_array($code, $valid, true) && $qty >= 1 && $qty <= 999) $lines[] = ['code' => $code, 'qty' => $qty];
    }
    $cust = q_one('SELECT * FROM customers WHERE customer_id = ? AND is_deleted = 0', [$old['customer_id']]);

    if (!in_array($old['order_type'], ['Walk-in', 'Delivery'], true)) $error = 'Choose Walk-in or Delivery.';
    elseif (!$cust) $error = 'Choose a customer.';
    elseif (!$lines) $error = 'Add at least one gallon type.';
    elseif (!in_array($old['pay_option'], ['unpaid', 'full', 'partial'], true) || !in_array($old['mode'], ['Cash', 'GCash'], true)) $error = 'Invalid payment option.';
    elseif ($old['pay_option'] === 'partial' && !((float)$old['amount'] > 0)) $error = 'Enter the amount received for a partial payment.';
    else {
        [$custUpdate, $error] = check_customer_details($cust, $old['order_type'], $old);
        if (!$error) [$deliveryDate, $error] = check_delivery_date($old['order_type'], $old['delivery_date'], true);
    }

    if (!$error) {
        try {
            db()->beginTransaction();
            apply_customer_details($old['customer_id'], $custUpdate);     // phone / address typed on this form
            q('INSERT INTO orders (customer_id, order_type, notes, delivery_date) VALUES (?, ?, ?, ?)',
              [$old['customer_id'], $old['order_type'], $old['notes'] !== '' ? $old['notes'] : null, $deliveryDate]);
            $orderNo = (int)db()->lastInsertId();
            foreach ($lines as $l) {
                // price is copied from PRODUCTS by trigger trg_items_bi (0 is just a placeholder)
                q('INSERT INTO order_items (order_no, product_code, qty, unit_price_charged) VALUES (?, ?, ?, 0)', [$orderNo, $l['code'], $l['qty']]);
            }
            $receipt = null;
            if ($old['pay_option'] !== 'unpaid') {
                $total = (float)q_val('SELECT order_total FROM v_order_summary WHERE order_no = ?', [$orderNo]);
                $amt = $old['pay_option'] === 'full' ? $total : (float)$old['amount'];
                q('CALL sp_record_payment(?, ?, ?, @receipt)', [$orderNo, $amt, $old['mode']]);
                $receipt = q_val('SELECT @receipt');
            }
            db()->commit();
            flash('ok', 'Order ' . order_label($orderNo) . ' recorded' . ($receipt ? " · receipt $receipt." : '. Claim stub issued (not proof of payment).'));
            redirect('orders/view.php?order_no=' . $orderNo);
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            $error = db_message($e);
        }
    }
}

$CD = builder_data($customers, $lines, $old['order_type']);
page_start('New Order', 'orders', ['sub' => 'Pick the customer, add the gallons, then take payment or issue an unpaid claim stub.',
    'scripts' => ['assets/js/order-form.js'], 'actions' => head_link('orders/', '← Order list', 'btn btn-light')]); ?>
<script>window.CD = <?= json_encode($CD, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<form method="post" id="orderForm" novalidate>
  <?= csrf_field() ?>
  <div class="grid g2">
    <section class="card">
      <h2>Customer &amp; delivery details</h2>
      <div class="card-body">
        <div class="frow"><span class="lbl b">Order type</span>
          <div class="choice">
            <label><input type="radio" name="order_type" value="Walk-in" <?= $old['order_type'] === 'Walk-in' ? 'checked' : '' ?>><span>Walk-in</span></label>
            <label><input type="radio" name="order_type" value="Delivery" <?= $old['order_type'] === 'Delivery' ? 'checked' : '' ?>><span>Delivery</span></label>
          </div><span></span></div>
        <?php render_customer_block($customers, $old, $old['order_type']); ?>
      </div>
    </section>

    <div>
      <section class="card">
        <h2>Order items (gallon type &amp; quantity)</h2>
        <div class="card-body"><?php render_item_builder($products); ?></div>
      </section>
      <section class="card">
        <h2>Payment</h2>
        <div class="card-body">
          <label class="f"><span>Payment</span>
            <select name="pay_option" id="payOption">
              <option value="unpaid"  <?= $old['pay_option'] === 'unpaid'  ? 'selected' : '' ?>>Unpaid — issue claim stub</option>
              <option value="full"    <?= $old['pay_option'] === 'full'    ? 'selected' : '' ?>>Paid in full</option>
              <option value="partial" <?= $old['pay_option'] === 'partial' ? 'selected' : '' ?>>Partial payment</option>
            </select></label>
          <label class="f" id="modeBox"><span>Payment mode</span>
            <select name="mode"><option <?= $old['mode'] === 'Cash' ? 'selected' : '' ?>>Cash</option><option <?= $old['mode'] === 'GCash' ? 'selected' : '' ?>>GCash</option></select></label>
          <div id="partialBox" hidden>
            <label class="f"><span>Amount received (₱)</span><input type="number" step="0.01" min="0.01" name="amount" id="amount" class="num-in" value="<?= e($old['amount']) ?>"></label>
            <p style="margin:0 0 8px">Remaining balance: <b id="balanceText">₱0.00</b></p>
          </div>
          <p class="muted small" style="margin:0">An unpaid order prints a claim stub that says <b>“not proof of payment”</b>.</p>
          <div class="form-actions">
            <button class="btn btn-primary">Record order &amp; issue receipt</button>
            <a class="btn btn-light" href="<?= e(url('orders/')) ?>">Cancel</a>
          </div>
        </div>
      </section>
    </div>
  </div>
</form>
<?php page_end();
