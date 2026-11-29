<?php
// The Archive: orders and customers that were "deleted" in the app.
// Nothing is removed from MySQL; Restore brings the record back.
require_once __DIR__ . '/../includes/layout.php';

$tab = ($_GET['t'] ?? 'orders') === 'customers' ? 'customers' : 'orders';

$orders = q_all("SELECT v.order_no, v.queue_no, v.order_date, v.customer_name, v.order_type, v.order_status, v.order_total, v.balance, v.deleted_at
                 FROM v_order_summary v WHERE v.is_deleted = 1 ORDER BY v.deleted_at DESC");
$customers = q_all("SELECT c.customer_id, c.full_name, c.contact_number, c.street, z.barangay, c.deleted_at
                    FROM customers c LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id WHERE c.is_deleted = 1 ORDER BY c.deleted_at DESC");

page_start('Archive', 'archive', ['sub' => 'Archived records are hidden from the app but kept in the database. Restore brings them back.']); ?>

<div class="tabs">
  <nav>
    <button type="button" data-tab="t-orders" class="<?= $tab === 'orders' ? 'on' : '' ?>">Orders (<?= count($orders) ?>)</button>
    <button type="button" data-tab="t-customers" class="<?= $tab === 'customers' ? 'on' : '' ?>">Customers (<?= count($customers) ?>)</button>
  </nav>

  <div class="tab-panel" id="t-orders">
    <div class="table-wrap"><table class="dt">
      <thead><tr><th>Order No.</th><th>Customer Name</th><th>Type</th><th>Status</th><th class="num">Total</th><th>Archived On</th><th data-nosort>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr><td><b><?= e(order_label($o['order_no'])) ?></b><br><span class="muted small"><?= e(fdate($o['order_date'])) ?></span></td>
            <td><?= e($o['customer_name']) ?></td><td><?= e($o['order_type']) ?></td><td><?= status_badge($o['order_status']) ?></td>
            <td class="num"><?= peso($o['order_total']) ?></td><td class="small"><?= e(fdatetime($o['deleted_at'])) ?></td>
            <td><div class="row-actions">
              <a class="btn btn-sm btn-light" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>">Receipt</a>
              <?= action_form('actions/restore.php', ['entity' => 'orders', 'id' => $o['order_no'], 'return' => 'archive/?t=orders'], 'Restore', 'btn btn-sm') ?>
            </div></td></tr>
      <?php endforeach; if (!$orders): ?><tr><td colspan="7" class="empty">No archived orders.</td></tr><?php endif; ?>
      </tbody></table></div>
  </div>

  <div class="tab-panel" id="t-customers">
    <div class="table-wrap"><table class="dt">
      <thead><tr><th>Customer Name</th><th>Contact Number</th><th>Address</th><th>Archived On</th><th data-nosort>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($customers as $c): ?>
        <tr><td><b><?= e($c['full_name']) ?></b></td><td><?= e($c['contact_number'] ?: '—') ?></td>
            <td><?= $c['street'] ? e($c['street']) . ', Brgy. ' . e($c['barangay']) : '—' ?></td><td class="small"><?= e(fdatetime($c['deleted_at'])) ?></td>
            <td><div class="row-actions">
              <a class="btn btn-sm btn-light" href="<?= e(url('customers/view.php?customer_id=' . $c['customer_id'])) ?>">View</a>
              <?= action_form('actions/restore.php', ['entity' => 'customers', 'id' => $c['customer_id'], 'return' => 'archive/?t=customers'], 'Restore', 'btn btn-sm') ?>
            </div></td></tr>
      <?php endforeach; if (!$customers): ?><tr><td colspan="5" class="empty">No archived customers.</td></tr><?php endif; ?>
      </tbody></table></div>
  </div>
</div>
<?php page_end();
