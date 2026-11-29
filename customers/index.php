<?php
require_once __DIR__ . '/../includes/layout.php';

$rows = q_all("SELECT c.*, z.barangay,
    (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.customer_id AND o.is_deleted = 0) AS orders_count,
    (SELECT COALESCE(SUM(v.balance),0) FROM v_order_summary v WHERE v.customer_id = c.customer_id AND v.is_deleted = 0 AND v.order_status <> 'Cancelled') AS owes
  FROM customers c LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id
  WHERE c.is_deleted = 0 ORDER BY c.is_system DESC, c.full_name");

page_start('Customers', 'customers', ['sub' => 'Register a customer, or find an existing one and start an order.',
    'actions' => head_link('customers/add.php', '+ Register Customer', 'btn btn-primary')]); ?>
<div class="table-wrap"><table class="dt">
  <thead><tr><th>Customer ID</th><th>Customer Name</th><th>Contact Number</th><th>Address</th><th class="num">Orders</th><th class="num">Balance</th><th data-nosort>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $c): ?>
    <tr>
      <td><?= str_pad((string)$c['customer_id'], 6, '0', STR_PAD_LEFT) ?></td>
      <td><b><?= e($c['full_name']) ?></b><?= $c['is_system'] ? ' <span class="badge">built-in</span>' : '' ?></td>
      <td><?= e($c['contact_number'] ?: '—') ?></td>
      <td><?= $c['street'] ? e($c['street']) . ', Brgy. ' . e($c['barangay']) : '<span class="muted">—</span>' ?></td>
      <td class="num"><?= (int)$c['orders_count'] ?></td>
      <td class="num"><?= $c['owes'] > 0 ? '<span class="badge b-bad">' . peso($c['owes']) . '</span>' : peso(0) ?></td>
      <td><div class="row-actions">
        <a class="btn btn-sm" href="<?= e(url('customers/view.php?customer_id=' . $c['customer_id'])) ?>">View</a>
        <a class="btn btn-sm btn-light" href="<?= e(url('orders/add.php?customer_id=' . $c['customer_id'])) ?>">New order</a>
        <?php if (!$c['is_system']): ?>
          <a class="btn btn-sm btn-light" href="<?= e(url('customers/edit.php?customer_id=' . $c['customer_id'])) ?>">Edit</a>
          <?= action_form('actions/archive.php', ['entity' => 'customers', 'id' => $c['customer_id'], 'return' => 'customers/'], 'Archive', 'btn btn-sm btn-danger',
                'Archive ' . $c['full_name'] . '? Their order history stays in the database and you can restore them later.') ?>
        <?php endif; ?>
      </div></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php page_end();
