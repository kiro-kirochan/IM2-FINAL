<?php
require_once __DIR__ . '/../includes/layout.php';

$filters = [
    'all'      => ['All',      '1=1'],
    'today'    => ['Today',    'queue_date = CURDATE()'],
    'active'   => ['Active',   "order_status NOT IN ('Released','Delivered','Delivery Unsuccessful','Cancelled')"],
    'unpaid'   => ['Unpaid',   "balance > 0 AND order_status <> 'Cancelled'"],
    'delivery' => ['Delivery', "order_type = 'Delivery'"],
    'walkin'   => ['Walk-in',  "order_type = 'Walk-in'"],
];
$show = $_GET['show'] ?? 'all';
if (!isset($filters[$show])) $show = 'all';

$orders = q_all("SELECT * FROM v_order_summary WHERE {$filters[$show][1]} ORDER BY order_date DESC, order_no DESC");

$items = [];
if ($orders) {
    $in = implode(',', array_map('intval', array_column($orders, 'order_no')));
    foreach (q_all("SELECT oq.order_no, oq.qty, s.service_name
                    FROM order_quantity oq JOIN services s ON s.service_code = oq.service_code
                    WHERE oq.order_no IN ($in) ORDER BY s.service_name") as $r) {
        $items[$r['order_no']][] = $r['qty'] . '× ' . $r['service_name'];
    }
}

page_start('Orders', 'orders', [
    'sub' => count($orders) . ' order(s) shown',
    'actions' => head_link('orders/add.php', '+ New Order'),
]); ?>

<div class="toolbar">
  <input type="search" placeholder="Search order #, queue #, name, phone, barangay…" data-filter="#ordersTable" autofocus>
  <div class="filter-pills" role="navigation" aria-label="Order filter">
    <?php foreach ($filters as $k => [$label]): ?>
      <a class="<?= $show === $k ? 'on' : '' ?>" href="<?= e(url('orders/?show=' . $k)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<article class="table-card has-row-menu">
  <div class="overflow-auto">
    <table id="ordersTable">
      <thead>
        <tr>
          <th>Queue / Order</th>
          <th>Customer</th>
          <th>Services / Items</th>
          <th>Status</th>
          <th class="num">Total</th>
          <th>Payment</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($orders as $o):
          $isActive    = !in_array($o['order_status'], STATUS_FINAL, true);
          $locked      = in_array($o['order_status'], ['Released', 'Delivered', 'Cancelled'], true);
          $cancellable = in_array($o['order_status'], ['Received', 'Preparing', 'Ready for Pickup', 'To be Delivered', 'Delivery Unsuccessful'], true);
          $search      = strtolower(implode(' ', [order_label($o['order_no']), 'q' . $o['queue_no'], $o['customer_name'], $o['contact_number'], $o['barangay'], $o['order_type']])); ?>
        <tr data-search="<?= e($search) ?>">
          <td style="white-space:nowrap">
            <span class="ticket <?= $isActive ? 'ticket-lg' : '' ?>">#<?= (int)$o['queue_no'] ?></span>
            <a class="row-primary-link" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>" style="margin-left:0.2rem"><?= e(order_label($o['order_no'])) ?></a><br>
            <span class="muted small"><?= e(fdatetime($o['order_date'])) ?></span>
          </td>
          <td>
            <a class="row-subtle-link" href="<?= e(url('customers/view.php?customer_id=' . $o['customer_id'])) ?>"><?= e($o['customer_name']) ?></a><br>
            <span class="badge"><?= e($o['order_type']) ?><?= $o['order_type'] === 'Delivery' ? ' · ' . e($o['barangay']) : '' ?></span>
            <?php if ($o['contact_number']): ?><span class="muted small"><?= e($o['contact_number']) ?></span><?php endif; ?>
          </td>
          <td class="small"><?= e(implode(', ', $items[$o['order_no']] ?? [])) ?></td>
          <td><?= status_badge($o['order_status']) ?></td>
          <td class="num"><b><?= peso($o['order_total']) ?></b></td>
          <td><?= pay_badge($o['payment_status'], $o['balance']) ?></td>
          <td class="num">
            <div class="row-actions" style="justify-content:flex-end">
              <?php if ($o['balance'] > 0 && $o['order_status'] !== 'Cancelled'): ?>
                <a role="button" class="btn-xs" href="<?= e(url('orders/pay.php?order_no=' . $o['order_no'])) ?>">Pay</a>
              <?php endif; ?>
              <a role="button" class="secondary outline btn-xs" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>">View</a>
              <details class="dropdown row-menu">
                <summary aria-label="More actions for <?= e(order_label($o['order_no'])) ?>">⋯</summary>
                <ul>
                  <?php if (in_array($o['order_status'], ['Received', 'Preparing'], true)): ?>
                    <li><a href="<?= e(url('orders/edit.php?order_no=' . $o['order_no'])) ?>">Edit order</a></li>
                  <?php endif; ?>
                  <?php if (!$locked): ?>
                    <li><a href="<?= e(url('orders/status.php?order_no=' . $o['order_no'])) ?>">Change status</a></li>
                  <?php endif; ?>
                  <li><a href="<?= e(url('orders/view.php?order_no=' . $o['order_no'] . '&slip=stub')) ?>">Claim stub only</a></li>
                  <?php if ($cancellable): ?>
                    <li class="menu-sep" role="separator"></li>
                    <li>
                      <?= menu_action_form('actions/delete.php', ['entity' => 'cancel_order', 'id' => $o['order_no'], 'return' => 'orders/'], 'Cancel order', 'dropdown-danger',
                          'Cancel ' . order_label($o['order_no']) . '? Cancelled orders stop further payments and cannot be reopened.') ?>
                    </li>
                  <?php endif; ?>
                </ul>
              </details>
            </div>
          </td>
        </tr>
      <?php endforeach; if (!$orders): ?>
        <tr><td colspan="7" class="empty">No orders match this filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>

<?php page_end();
