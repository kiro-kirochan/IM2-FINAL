<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/order_builder.php';

$orderNo = (int)($_GET['order_no'] ?? $_POST['order_no'] ?? 0);
$o = q_one('SELECT * FROM v_order_summary WHERE order_no = ?', [$orderNo]);
if (!$o) { flash('error', 'Order not found.'); redirect('orders/'); }
if (!in_array($o['order_status'], ['Received', 'Preparing'], true)) {
    flash('error', order_label($orderNo) . ' is already ' . $o['order_status'] . ' and can no longer be edited.');
    redirect('orders/view.php?order_no=' . $orderNo);
}

$customers = q_all('SELECT c.*, z.barangay, z.delivery_fee FROM customers c
                    LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id
                    WHERE c.is_registered = 1 OR c.customer_id = ?
                    ORDER BY (c.customer_id = ' . WALKIN_CUSTOMER_ID . ') DESC, c.full_name', [(int)$o['customer_id']]);
$services  = all_services();

$existing = [];
foreach (q_all('SELECT service_code, qty, unit_price_charged FROM order_quantity WHERE order_no = ?', [$orderNo]) as $r) {
    $existing[$r['service_code']] = $r;
}

$lines = [];
foreach ($existing as $code => $r) {
    $lines[] = ['code' => $code, 'qty' => $r['qty'], 'price' => $r['unit_price_charged']];
}
$error = null;
$form = ['customer_id' => $o['customer_id']];

if (is_post()) {
    $form = ['customer_id' => (int)post('customer_id')];
    $submitted = [];
    $validCodes = array_column($services, 'service_code');
    foreach ((array)($_POST['items'] ?? []) as $code => $qty) {
        $qty = (int)$qty;
        if (in_array($code, $validCodes, true) && $qty >= 1 && $qty <= 999) $submitted[$code] = $qty;
    }
    if (!$submitted) $error = 'An order must contain at least one item.';

    if (!$error) {
        try {
            db()->beginTransaction();
            q('UPDATE orders SET customer_id = ? WHERE order_no = ?', [$form['customer_id'], $orderNo]);

            // Insert / update kept items first so the order always retains >= 1 item
            foreach ($submitted as $code => $qty) {
                if (isset($existing[$code])) {
                    if ((int)$existing[$code]['qty'] !== $qty) {
                        q('UPDATE order_quantity SET qty = ? WHERE order_no = ? AND service_code = ?', [$qty, $orderNo, $code]);
                    }
                } else {
                    q('INSERT INTO order_quantity (order_no, service_code, qty, unit_price_charged) VALUES (?, ?, ?, 0)', [$orderNo, $code, $qty]);
                }
            }
            // Then delete removed lines
            foreach ($existing as $code => $r) {
                if (!isset($submitted[$code])) {
                    q('DELETE FROM order_quantity WHERE order_no = ? AND service_code = ?', [$orderNo, $code]);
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
        $lines = array_map(fn($c, $q) => ['code' => $c, 'qty' => $q], array_keys($submitted), $submitted);
    }
}

$CD = builder_data($customers, $lines, $o['order_type'], (float)$o['delivery_fee_charged']);
page_start('Edit ' . order_label($orderNo), 'orders', [
    'sub' => $o['order_type'] . ' order · Queue #' . $o['queue_no'] . ' · ' . $o['order_status'],
    'scripts' => ['assets/js/order-form.js'],
    'actions' => head_link('orders/view.php?order_no=' . $orderNo, '← Back to slip', 'secondary outline btn-sm'),
]); ?>
<script>window.CD = <?= json_encode($CD, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<form method="post" id="orderForm" novalidate>
  <?= csrf_field() ?><input type="hidden" name="order_no" value="<?= $orderNo ?>">
  <div class="grid-split">
    <article>
      <header><h2>Order details</h2></header>
      <div class="callout">
        Order type (<b><?= e($o['order_type']) ?></b>) and recorded payments cannot be modified here. Record additional payments from the <b>Pay</b> page.
      </div>
      <label>
        <span class="req">Customer</span>
        <select name="customer_id" id="customer_id">
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int)$c['customer_id'] ?>" <?= (int)$form['customer_id'] === (int)$c['customer_id'] ? 'selected' : '' ?>>
              <?= e($c['full_name']) ?><?= empty($c['is_registered']) ? ' (One-time)' : '' ?><?= $c['barangay'] ? ' — ' . e($c['barangay']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="callout callout-warn" id="deliveryWarn" hidden>
        This customer lacks a contact number, street, or barangay, which delivery requires.
      </div>
      <dl class="facts">
        <dt>Already paid</dt><dd><?= peso($o['total_paid']) ?></dd>
        <dt>Claim stub</dt><dd><?= e(stub_label($o['stub_no'])) ?></dd>
      </dl>
    </article>

    <article>
      <header><h2>Order items</h2></header>
      <?php render_item_builder($services); ?>
      <div class="form-actions" style="margin-top:1rem">
        <button type="submit">Save changes</button>
        <a role="button" class="secondary outline" href="<?= e(url('orders/view.php?order_no=' . $orderNo)) ?>">Cancel</a>
      </div>
    </article>
  </div>
</form>
<?php page_end();
