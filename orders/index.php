<?php
require_once __DIR__ . '/../includes/layout.php';

$show = $_GET['show'] ?? 'all';
$where = ['v.is_deleted = 0'];
switch ($show) {
    case 'today':    $where[] = 'v.queue_date = CURDATE()'; break;
    case 'active':   $where[] = "v.order_status NOT IN ('Released','Delivered','Delivery Unsuccessful','Cancelled')"; break;
    case 'unpaid':   $where[] = "v.balance > 0 AND v.order_status <> 'Cancelled'"; break;
    case 'delivery': $where[] = "v.order_type = 'Delivery'"; break;
    case 'walkin':   $where[] = "v.order_type = 'Walk-in'"; break;
}
$orders = q_all('SELECT v.*, o.delivery_date FROM v_order_summary v JOIN orders o ON o.order_no = v.order_no
                 WHERE ' . implode(' AND ', $where) . ' ORDER BY v.order_date DESC, v.order_no DESC LIMIT 500');

$itemRows = q_all('SELECT oi.order_no, oi.qty, p.product_name FROM order_items oi
                   JOIN products p ON p.product_code = oi.product_code WHERE oi.is_removed = 0');
$items = [];
foreach ($itemRows as $r) $items[$r['order_no']][] = $r['qty'] . '× ' . $r['product_name'];

$filters = ['all' => 'All', 'today' => 'Today', 'active' => 'Active', 'unpaid' => 'Unpaid', 'delivery' => 'Delivery', 'walkin' => 'Walk-in'];

page_start('Order List', 'orders', [
    'sub' => 'View, edit, update the status of, or archive orders.',
    'actions' => head_link('orders/add.php', '+ New Order', 'btn btn-primary'),
]); ?>

<div class="toolbar">
  <div class="pills">
    <?php foreach ($filters as $k => $label): ?>
      <a class="pill <?= $show === $k ? 'on' : '' ?>" href="?show=<?= e($k) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="table-wrap"><table class="dt">
  <thead><tr><th>Queue</th><th>Order No.</th><th>Customer Name</th><th>Type</th><th>Items</th><th>Delivery Date</th><th>Status</th><th class="num">Total</th><th>Payment</th><th data-nosort>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($orders as $o): $final = in_array($o['order_status'], STATUS_FINAL, true); ?>
    <tr>
      <td><span class="ticket">#<?= (int)$o['queue_no'] ?></span></td>
      <td><a href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>"><b><?= e(order_label($o['order_no'])) ?></b></a><br><span class="muted small"><?= e(fdate($o['order_date'])) ?></span></td>
      <td><b><?= e($o['customer_name']) ?></b><br><span class="muted small"><?= e($o['contact_number']) ?></span></td>
      <td><?= e($o['order_type']) ?><?= $o['order_type'] === 'Delivery' && $o['barangay'] ? '<br><span class="muted small">' . e($o['barangay']) . '</span>' : '' ?></td>
      <td class="small"><?= e(implode(', ', $items[$o['order_no']] ?? [])) ?></td>
      <td><?= $o['delivery_date'] ? e(fdate($o['delivery_date'])) : '<span class="muted">—</span>' ?></td>
      <td><?= status_badge($o['order_status']) ?></td>
      <td class="num"><b><?= peso($o['order_total']) ?></b></td>
      <td><?= pay_badge($o['payment_status'], $o['balance']) ?></td>
      <td><div class="row-actions">
        <a class="btn btn-sm" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>">Receipt</a>
        <?php if (!$final): ?><a class="btn btn-sm btn-light" href="<?= e(url('orders/edit.php?order_no=' . $o['order_no'])) ?>">Edit</a><?php endif; ?>
        <a class="btn btn-sm btn-light" href="<?= e(url('orders/status.php?order_no=' . $o['order_no'])) ?>">Status</a>
        <?php if ($o['balance'] > 0 && $o['order_status'] !== 'Cancelled'): ?><a class="btn btn-sm btn-light" href="<?= e(url('orders/pay.php?order_no=' . $o['order_no'])) ?>">Pay</a><?php endif; ?>
        <?php if ($final): ?>
          <?= action_form('actions/archive.php', ['entity' => 'orders', 'id' => $o['order_no'], 'return' => 'orders/'], 'Archive', 'btn btn-sm btn-danger',
                'Move ' . order_label($o['order_no']) . ' to the archive? It is kept in the database and can be restored.') ?>
        <?php endif; ?>
      </div></td>
    </tr>
  <?php endforeach; if (!$orders): ?>
    <tr><td colspan="10" class="empty">No orders match this filter.</td></tr>
  <?php endif; ?>
  </tbody></table></div>
<p class="muted small">An order can be archived once it is finished (Released, Delivered, Delivery Unsuccessful or Cancelled). Archiving never deletes it from the database.</p>
<?php page_end();
