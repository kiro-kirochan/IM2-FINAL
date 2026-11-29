<?php
// Operations: one day's orders at a glance (mirrors the reference screen).
require_once __DIR__ . '/includes/layout.php';

$d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['d'] ?? '') ? $_GET['d'] : date('Y-m-d');
$orders = q_all("SELECT * FROM v_order_summary WHERE is_deleted = 0 AND queue_date = ? ORDER BY queue_no", [$d]);
$live = array_filter($orders, fn($o) => $o['order_status'] !== 'Cancelled');

$sum = ['orders' => count($live), 'walkin' => 0, 'delivery' => 0, 'due' => 0, 'paid' => 0, 'bal' => 0, 'active' => 0];
foreach ($live as $o) {
    $sum[$o['order_type'] === 'Delivery' ? 'delivery' : 'walkin']++;
    $sum['due'] += $o['order_total']; $sum['paid'] += $o['total_paid']; $sum['bal'] += $o['balance'];
    if (!in_array($o['order_status'], STATUS_FINAL, true)) $sum['active']++;
}
$collected = (float)q_val('SELECT COALESCE(SUM(amount_paid),0) FROM payments WHERE DATE(payment_date) = ?', [$d]);
$allUnpaid = (float)q_val("SELECT COALESCE(SUM(balance),0) FROM v_order_summary WHERE is_deleted = 0 AND order_status <> 'Cancelled'");

// deliveries due on this date, or still pending from earlier
$deliveries = q_all("SELECT v.*, o.delivery_date FROM v_order_summary v JOIN orders o ON o.order_no = v.order_no
                     WHERE v.is_deleted = 0 AND v.order_type = 'Delivery'
                       AND v.order_status NOT IN ('Delivered','Delivery Unsuccessful','Cancelled')
                       AND (o.delivery_date = ? OR o.delivery_date IS NULL OR o.delivery_date < ?)
                     ORDER BY o.delivery_date IS NULL, o.delivery_date, v.queue_no", [$d, $d]);

page_start('Operations', 'operations', ['actions' => head_link('orders/add.php', '+ New Order', 'btn btn-primary')]); ?>

<form method="get" class="datebox">
  <label for="d"><b>Transaction Date:</b></label>
  <input type="date" id="d" name="d" value="<?= e($d) ?>" onchange="this.form.submit()">
  <button class="btn btn-sm btn-light">Go</button>
  <?php if ($d !== date('Y-m-d')): ?><a class="btn btn-sm btn-light" href="<?= e(url('index.php')) ?>">Today</a><?php endif; ?>
</form>

<div class="table-wrap"><table class="dt">
  <thead><tr><th>Order No.</th><th>Customer Name</th><th>Type</th><th>Status</th><th class="num">Total Amount Due</th><th class="num">Amount Paid</th><th class="num">Ending Balance</th></tr></thead>
  <tbody>
  <?php foreach ($orders as $o): ?>
    <tr>
      <td><a href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>"><b><?= e(order_label($o['order_no'])) ?></b></a> <span class="ticket">Q<?= (int)$o['queue_no'] ?></span></td>
      <td><?= e($o['customer_name']) ?></td>
      <td><?= e($o['order_type']) ?></td>
      <td><?= status_badge($o['order_status']) ?></td>
      <td class="num"><?= number_format($o['order_total'], 2) ?></td>
      <td class="num"><?= number_format($o['total_paid'], 2) ?></td>
      <td class="num"><?= number_format($o['balance'], 2) ?></td>
    </tr>
  <?php endforeach; if (!$orders): ?><tr><td colspan="7" class="empty">No orders on this date.</td></tr><?php endif; ?>
  </tbody></table></div>

<div class="tabs">
  <nav>
    <button type="button" data-tab="t-sum" class="on">Order Summary</button>
    <button type="button" data-tab="t-del">For Delivery (<?= count($deliveries) ?>)</button>
  </nav>

  <div class="tab-panel" id="t-sum">
    <div class="frow"><label>Total Orders:</label><input class="num-in" readonly value="<?= (int)$sum['orders'] ?>"><span></span></div>
    <div class="frow"><label>Walk-in Orders:</label><input class="num-in" readonly value="<?= (int)$sum['walkin'] ?>"><span></span></div>
    <div class="frow"><label>Delivery Orders:</label><input class="num-in" readonly value="<?= (int)$sum['delivery'] ?>"><span></span></div>
    <div class="frow"><label>Still in progress:</label><input class="num-in" readonly value="<?= (int)$sum['active'] ?>"><span></span></div>
    <div class="frow"><label class="b">TOTAL AMOUNT DUE:</label><input class="num-in" readonly value="<?= number_format($sum['due'], 2) ?>"><span></span></div>
    <div class="frow"><label>Amount Paid:</label><input class="num-in" readonly value="<?= number_format($sum['paid'], 2) ?>"><span></span></div>
    <div class="frow"><label>Collected on this date:</label><input class="num-in" readonly value="<?= number_format($collected, 2) ?>"><span class="hint">payments received that day</span></div>
    <div class="frow"><label class="b">Ending Balance:</label><input class="num-in" readonly value="<?= number_format($sum['bal'], 2) ?>"><span></span></div>
    <div class="frow"><label>All unpaid balances:</label><input class="num-in" readonly value="<?= number_format($allUnpaid, 2) ?>"><span class="hint">every order, every date</span></div>
  </div>

  <div class="tab-panel" id="t-del">
    <div class="table-wrap"><table class="dt" data-page="5">
      <thead><tr><th>Delivery Date</th><th>Order No.</th><th>Customer Name</th><th>Address</th><th>Status</th><th class="num">Balance</th></tr></thead>
      <tbody>
      <?php foreach ($deliveries as $o):
          $addr = q_one('SELECT c.street, z.barangay FROM customers c LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id WHERE c.customer_id = ?', [$o['customer_id']]); ?>
        <tr><td><?= $o['delivery_date'] ? e(fdate($o['delivery_date'])) : '<span class="muted">not set</span>' ?></td>
            <td><a href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>"><b><?= e(order_label($o['order_no'])) ?></b></a></td>
            <td><?= e($o['customer_name']) ?><br><span class="muted small"><?= e($o['contact_number']) ?></span></td>
            <td class="small"><?= e($addr['street']) ?>, Brgy. <?= e($addr['barangay']) ?></td>
            <td><?= status_badge($o['order_status']) ?></td><td class="num"><?= number_format($o['balance'], 2) ?></td></tr>
      <?php endforeach; if (!$deliveries): ?><tr><td colspan="6" class="empty">No pending deliveries for this date.</td></tr><?php endif; ?>
      </tbody></table></div>
  </div>
</div>
<?php page_end();
