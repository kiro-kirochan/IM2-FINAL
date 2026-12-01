<?php
require_once __DIR__ . '/../includes/layout.php';

$id = (int)($_GET['customer_id'] ?? 0);
$c = q_one('SELECT c.*, z.barangay, z.delivery_fee FROM customers c LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id WHERE customer_id = ?', [$id]);
if (!$c) { flash('error', 'Customer not found.'); redirect('customers/'); }

$builtIn = is_walkin_customer($id);
$isReg   = !empty($c['is_registered']);
$orders  = q_all('SELECT * FROM v_order_summary WHERE customer_id = ? ORDER BY order_date DESC, order_no DESC', [$id]);
$owes    = array_sum(array_map(fn($o) => $o['order_status'] === 'Cancelled' ? 0 : $o['balance'], $orders));
$spent   = array_sum(array_map(fn($o) => $o['order_status'] === 'Cancelled' ? 0 : $o['total_paid'], $orders));

$headerActions = head_link('customers/' . ($isReg ? '' : '?show=archive'), '← Customers', 'secondary outline btn-sm');
if (!$builtIn && !$isReg) {
    $headerActions .= action_form('actions/delete.php', ['entity' => 'register_customer', 'id' => $id, 'return' => 'customers/view.php?customer_id=' . $id], 'Register to directory', 'secondary outline btn-sm');
}
if (!$builtIn) {
    $headerActions .= head_link('customers/edit.php?customer_id=' . $id, 'Edit', 'secondary outline btn-sm');
}
$headerActions .= head_link('orders/add.php', '+ New order', 'btn-sm');

page_start($c['full_name'], 'customers', [
    'sub' => $isReg ? 'Registered customer profile & order history' : 'One-time / Archive customer record',
    'actions' => $headerActions,
]); ?>

<div class="grid-split">
  <article>
    <header><h2>Contact &amp; address details</h2></header>
    <dl class="facts">
      <dt>Directory status</dt>
      <dd><?= $builtIn ? '<span class="badge">Built-in</span>' : ($isReg ? '<span class="badge b-ok">Registered</span>' : '<span class="badge b-warn">One-time / Archive</span>') ?></dd>
      <dt>Contact</dt><dd><?= e($c['contact_number'] ?: '—') ?></dd>
      <dt>Street</dt><dd><?= e($c['street'] ?: '—') ?></dd>
      <dt>Barangay</dt><dd><?= e($c['barangay'] ?: '—') ?></dd>
      <dt>Zone delivery fee</dt><dd><?= $c['delivery_fee'] !== null ? peso($c['delivery_fee']) : '—' ?></dd>
    </dl>
  </article>

  <article>
    <header><h2>Account summary</h2></header>
    <dl class="facts">
      <dt>Total orders</dt><dd><?= count($orders) ?></dd>
      <dt>Total paid</dt><dd><?= peso($spent) ?></dd>
      <dt>Unpaid balance</dt><dd><?= $owes > 0 ? '<span class="badge b-bad">' . peso($owes) . '</span>' : '<span class="muted">None</span>' ?></dd>
    </dl>
  </article>
</div>

<article class="table-card">
  <header><h2>Order history</h2></header>
  <div class="overflow-auto">
    <table>
      <thead>
        <tr>
          <th>Order</th>
          <th>Type</th>
          <th>Status</th>
          <th class="num">Total</th>
          <th>Payment</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td>
            <span class="ticket">#<?= (int)$o['queue_no'] ?></span>
            <a class="row-primary-link" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>" style="margin-left:0.2rem"><?= e(order_label($o['order_no'])) ?></a>
            <span class="muted small">· <?= e(fdate($o['order_date'])) ?></span>
          </td>
          <td><?= e($o['order_type']) ?></td>
          <td><?= status_badge($o['order_status']) ?></td>
          <td class="num"><?= peso($o['order_total']) ?></td>
          <td><?= pay_badge($o['payment_status'], $o['balance']) ?></td>
          <td class="num"><a role="button" class="secondary outline btn-xs" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>">Slip</a></td>
        </tr>
      <?php endforeach; if (!$orders): ?>
        <tr><td colspan="6" class="empty">No orders yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>
<?php page_end();
