<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/order_builder.php';

$orderNo = (int)($_GET['order_no'] ?? $_POST['order_no'] ?? 0);
$o = q_one('SELECT v.*, od.delivery_date FROM v_order_summary v JOIN orders od ON od.order_no = v.order_no WHERE v.order_no = ?', [$orderNo]);
if (!$o || $o['is_deleted']) { flash('error', 'Order not found.'); redirect('orders/'); }
if (in_array($o['order_status'], STATUS_FINAL, true)) {
    flash('error', order_label($orderNo) . ' is already ' . $o['order_status'] . ', so it can no longer be edited.');
    redirect('orders/view.php?order_no=' . $orderNo);
}

$customers = active_customers();
if (!in_array($o['customer_id'], array_column($customers, 'customer_id'))) {
    $customers[] = q_one('SELECT c.*, z.barangay, z.delivery_fee FROM customers c LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id WHERE customer_id = ?', [$o['customer_id']]);
}
$products = active_products();
$existing = [];
foreach (q_all('SELECT product_code, qty, unit_price_charged, is_removed FROM order_items WHERE order_no = ?', [$orderNo]) as $r) $existing[$r['product_code']] = $r;

$lines = [];
foreach ($existing as $code => $r) if (!$r['is_removed']) $lines[] = ['code' => $code, 'qty' => $r['qty'], 'price' => $r['unit_price_charged']];
$error = null;
$cur = q_one('SELECT * FROM customers WHERE customer_id = ?', [$o['customer_id']]);
$form = ['customer_id' => $o['customer_id'], 'contact_number' => (string)$cur['contact_number'], 'street' => (string)$cur['street'],
         'zone_id' => (string)$cur['zone_id'], 'delivery_date' => (string)$o['delivery_date'], 'notes' => (string)$o['notes']];

if (is_post()) {
    $form = ['customer_id' => (int)post('customer_id'), 'contact_number' => post('contact_number'), 'street' => post('street'),
             'zone_id' => post('zone_id'), 'delivery_date' => post('delivery_date'), 'notes' => post('notes')];
    $submitted = [];
    $validCodes = array_column(q_all('SELECT product_code FROM products'), 'product_code');
    foreach ((array)($_POST['items'] ?? []) as $code => $qty) {
        $qty = (int)$qty;
        if (in_array($code, $validCodes, true) && $qty >= 1 && $qty <= 999) $submitted[$code] = $qty;
    }
    $cust = q_one('SELECT * FROM customers WHERE customer_id = ? AND is_deleted = 0', [$form['customer_id']]);
    if (!$submitted) $error = 'An order must contain at least one item.';
    elseif (!$cust) $error = 'Choose a customer.';
    else {
        [$custUpdate, $error] = check_customer_details($cust, $o['order_type'], $form);
        // keep an old delivery date as is; only a newly typed date must be today or later
        if (!$error) [$deliveryDate, $error] = check_delivery_date($o['order_type'], $form['delivery_date'], $form['delivery_date'] !== (string)$o['delivery_date']);
    }

    if (!$error) {
        try {
            db()->beginTransaction();
            apply_customer_details($form['customer_id'], $custUpdate);
            $fee = null;
            if ($o['order_type'] === 'Delivery') $fee = (float)q_val('SELECT z.delivery_fee FROM customers c JOIN delivery_zones z ON z.zone_id = c.zone_id WHERE c.customer_id = ?', [$form['customer_id']]);
            q('UPDATE orders SET customer_id = ?, notes = ?, delivery_date = ?, delivery_fee_charged = COALESCE(?, delivery_fee_charged) WHERE order_no = ?',
              [$form['customer_id'], $form['notes'] !== '' ? $form['notes'] : null, $deliveryDate, $fee, $orderNo]);
            foreach ($submitted as $code => $qty) {          // add / change first …
                if (isset($existing[$code])) {
                    if ($existing[$code]['is_removed'] || (int)$existing[$code]['qty'] !== $qty) {
                        q('UPDATE order_items SET qty = ?, is_removed = 0 WHERE order_no = ? AND product_code = ?', [$qty, $orderNo, $code]);
                    }
                } else {
                    q('INSERT INTO order_items (order_no, product_code, qty, unit_price_charged) VALUES (?, ?, ?, 0)', [$orderNo, $code, $qty]);
                }
            }
            foreach ($existing as $code => $r) {              // … then soft-remove what was taken out
                if (!$r['is_removed'] && !isset($submitted[$code])) {
                    q('UPDATE order_items SET is_removed = 1 WHERE order_no = ? AND product_code = ?', [$orderNo, $code]);
                }
            }
            $now = q_one('SELECT order_total, total_paid FROM v_order_summary WHERE order_no = ?', [$orderNo]);
            if ((float)$now['total_paid'] > (float)$now['order_total']) {
                throw new RuntimeException('The new total (' . peso($now['order_total']) . ') is lower than what was already paid (' . peso($now['total_paid']) . ').');
            }
            db()->commit();
            flash('ok', 'Saved changes to ' . order_label($orderNo) . '.');
            redirect('orders/view.php?order_no=' . $orderNo);
        } catch (PDOException $e) {
            if (db()->inTransaction()) db()->rollBack();
            $error = db_message($e);
        } catch (RuntimeException $e) {
            if (db()->inTransaction()) db()->rollBack();
            $error = $e->getMessage();
        }
    }
    if ($error && !empty($submitted)) $lines = array_map(fn($c, $q) => ['code' => $c, 'qty' => $q], array_keys($submitted), $submitted);
}

$CD = builder_data($customers, $lines, $o['order_type']);
page_start('Edit ' . order_label($orderNo), 'orders', [
    'sub' => $o['order_type'] . ' order · Queue #' . $o['queue_no'] . ' · Status: ' . $o['order_status'],
    'scripts' => ['assets/js/order-form.js'],
    'actions' => head_link('orders/view.php?order_no=' . $orderNo, '← Back to receipt', 'btn btn-light'),
]); ?>
<script>window.CD = <?= json_encode($CD, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<form method="post" id="orderForm" novalidate>
  <?= csrf_field() ?><input type="hidden" name="order_no" value="<?= $orderNo ?>">
  <div class="grid g2">
    <section class="card">
      <h2>Customer &amp; delivery details</h2>
      <div class="card-body">
        <div class="note-box">Order type: <b><?= e($o['order_type']) ?></b> (cannot be changed). Payments are recorded on the <b>Pay</b> page.
          Removed gallons stay in the database, marked as removed.</div>
        <?php render_customer_block($customers, $form, $o['order_type']); ?>
        <dl class="facts" style="margin-top:8px"><dt>Already paid</dt><dd><?= peso($o['total_paid']) ?></dd><dt>Stub</dt><dd><?= e(stub_label($o['stub_no'])) ?></dd></dl>
      </div>
    </section>
    <section class="card">
      <h2>Order items (gallon type &amp; quantity)</h2>
      <div class="card-body">
        <?php render_item_builder($products); ?>
        <div class="form-actions">
          <button class="btn btn-primary">Save changes</button>
          <a class="btn btn-light" href="<?= e(url('orders/view.php?order_no=' . $orderNo)) ?>">Cancel</a>
        </div>
      </div>
    </section>
  </div>
</form>
<?php page_end();
