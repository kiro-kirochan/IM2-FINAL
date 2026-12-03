<?php
require_once __DIR__ . '/includes/layout.php';

$today = q_one("SELECT
    (SELECT COUNT(*) FROM orders WHERE DATE(order_date) = CURDATE() AND order_status <> 'Cancelled') AS orders_today,
    (SELECT COUNT(*) FROM orders WHERE DATE(order_date) = CURDATE() AND order_status <> 'Cancelled' AND order_type = 'Walk-in') AS walkin_today,
    (SELECT COUNT(*) FROM orders WHERE DATE(order_date) = CURDATE() AND order_status <> 'Cancelled' AND order_type = 'Delivery') AS delivery_today,
    (SELECT COUNT(*) FROM orders WHERE order_status NOT IN ('Released','Delivered','Delivery Unsuccessful','Cancelled')) AS active,
    (SELECT COUNT(*) FROM orders WHERE order_status NOT IN ('Released','Delivered','Delivery Unsuccessful','Cancelled') AND order_type = 'Walk-in') AS queue_walkin,
    (SELECT COUNT(*) FROM orders WHERE order_status NOT IN ('Released','Delivered','Delivery Unsuccessful','Cancelled') AND order_type = 'Delivery') AS queue_delivery,
    (SELECT COALESCE(SUM(amount_paid),0) FROM payment WHERE DATE(payment_date) = CURDATE()) AS collected,
    (SELECT COUNT(*) FROM payment WHERE DATE(payment_date) = CURDATE()) AS payments_today,
    (SELECT COALESCE(SUM(balance),0) FROM v_order_summary WHERE order_status <> 'Cancelled') AS unpaid,
    (SELECT COUNT(*) FROM v_order_summary WHERE order_status <> 'Cancelled' AND balance > 0) AS unpaid_count,
    (SELECT COUNT(*) FROM delivery WHERE delivery_status = 'Dispatched') AS on_road,
    (SELECT COUNT(*) FROM orders WHERE order_type = 'Delivery' AND order_status IN ('Received','Preparing','To be Delivered')) AS waiting_dispatch,
    (SELECT COUNT(*) FROM riders) AS riders_count,
    (SELECT COUNT(*) FROM services) AS services_count");

$queue = q_all("SELECT * FROM v_order_summary
                WHERE order_status NOT IN ('Released','Delivered','Delivery Unsuccessful','Cancelled')
                ORDER BY queue_date, queue_no LIMIT 12");
$recent = q_all("SELECT p.*, c.full_name FROM payment p
                 JOIN orders o ON o.order_no = p.order_no JOIN customers c ON c.customer_id = o.customer_id
                 ORDER BY p.payment_date DESC, p.payment_id DESC LIMIT 6");

$hasUnpaid = (float)$today['unpaid'] > 0;
$payCount  = (int)$today['payments_today'];

page_start('Dashboard', 'dashboard', [
    'sub' => 'Today at the counter · ' . date('l, F j'),
    'actions' => head_link('orders/add.php', '+ New Order') . head_link('deliveries/', 'Delivery Board', 'secondary outline btn-sm'),
]); ?>

<section class="kpi-grid">
  <a class="stat-card accent-slate" href="<?= e(url('orders/?show=today')) ?>">
    <span class="stat-label">Orders today</span>
    <strong class="stat-value"><?= (int)$today['orders_today'] ?></strong>
    <span class="stat-meta"><?= (int)$today['walkin_today'] ?> walk-in · <?= (int)$today['delivery_today'] ?> delivery</span>
  </a>
  <a class="stat-card accent-info" href="<?= e(url('orders/?show=active')) ?>">
    <span class="stat-label">In the queue</span>
    <strong class="stat-value"><?= (int)$today['active'] ?></strong>
    <span class="stat-meta"><?= (int)$today['queue_walkin'] ?> pickup · <?= (int)$today['queue_delivery'] ?> delivery</span>
  </a>
  <a class="stat-card accent-ok" href="<?= e(url('reports/?r=daily')) ?>">
    <span class="stat-label">Collected today</span>
    <strong class="stat-value"><?= peso($today['collected']) ?></strong>
    <span class="stat-meta"><?= $payCount ? 'Across ' . $payCount . ' payment' . ($payCount === 1 ? '' : 's') . ' today' : 'No payments yet today' ?></span>
  </a>
  <a class="stat-card <?= $hasUnpaid ? 'accent-alert' : 'accent-ok' ?>" href="<?= e(url('reports/?r=unpaid')) ?>">
    <span class="stat-label">Unpaid balances</span>
    <strong class="stat-value <?= $hasUnpaid ? 'is-alert' : '' ?>"><?= peso($today['unpaid']) ?></strong>
    <span class="stat-meta"><?= $hasUnpaid ? 'Across ' . (int)$today['unpaid_count'] . ' open order' . ((int)$today['unpaid_count'] === 1 ? '' : 's') : 'All orders settled' ?></span>
  </a>
</section>

<div class="grid-main-aside">
  <article class="table-card">
    <header>
      <h2>Now serving <small class="muted">· oldest first</small></h2>
    </header>
    <div class="overflow-auto">
      <table>
        <thead>
          <tr>
            <th>Queue</th>
            <th>Customer &amp; order</th>
            <th>Status</th>
            <th class="num">Payment</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($queue as $o): ?>
          <tr>
            <td style="white-space:nowrap">
              <span class="ticket ticket-lg">#<?= (int)$o['queue_no'] ?></span><br>
              <span class="muted small"><?= e(fdate($o['queue_date'])) ?></span>
            </td>
            <td>
              <a class="row-primary-link" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>"><?= e($o['customer_name']) ?></a>
              <span class="muted small" style="white-space:nowrap">· <?= e(order_label($o['order_no'])) ?></span><br>
              <span class="muted small"><?= e($o['order_type']) ?><?= $o['barangay'] && $o['order_type'] === 'Delivery' ? ' · ' . e($o['barangay']) : '' ?><?= !empty($o['rider_name']) && $o['order_status'] === 'Out for Delivery' ? ' · Rider: ' . e($o['rider_name']) : '' ?></span>
            </td>
            <td><?= status_badge($o['order_status']) ?></td>
            <td class="num"><?= pay_badge($o['payment_status'], $o['balance']) ?></td>
            <td class="num">
              <div class="row-actions" style="justify-content:flex-end">
                <?php if ($o['balance'] > 0): ?>
                  <a role="button" class="btn-xs" href="<?= e(url('orders/pay.php?order_no=' . $o['order_no'])) ?>">Pay</a>
                <?php endif; ?>
                <a role="button" class="secondary outline btn-xs" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>">Slip</a>
              </div>
            </td>
          </tr>
        <?php endforeach; if (!$queue): ?>
          <tr><td colspan="5" class="empty">Queue is clear — no active orders right now.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </article>

  <div>
    <article>
      <header><h2>Operations overview</h2></header>
      <dl class="facts">
        <dt>Deliveries out now</dt>
        <dd><a href="<?= e(url('deliveries/')) ?>"><?= (int)$today['on_road'] ?> active</a></dd>
        <dt>Waiting for dispatch</dt>
        <dd><a href="<?= e(url('deliveries/')) ?>"><?= (int)$today['waiting_dispatch'] ?> queued</a></dd>
        <dt>Delivery riders</dt>
        <dd><a href="<?= e(url('riders/')) ?>"><?= (int)$today['riders_count'] ?> registered</a></dd>
        <dt>Services catalog</dt>
        <dd><a href="<?= e(url('services/')) ?>"><?= (int)$today['services_count'] ?> configured</a></dd>
      </dl>
    </article>

    <article>
      <header><h2>Latest payments</h2></header>
      <?php foreach ($recent as $p): ?>
        <div class="payment-row">
          <div>
            <a class="row-subtle-link" href="<?= e(url('orders/view.php?order_no=' . $p['order_no'])) ?>"><?= e($p['full_name']) ?></a><br>
            <span class="muted small"><?= e($p['receipt_no']) ?> · <?= e(order_label($p['order_no'])) ?> · <?= e(ftime($p['payment_date'])) ?></span>
          </div>
          <b><?= peso($p['amount_paid']) ?></b>
        </div>
      <?php endforeach; if (!$recent): ?>
        <p class="muted" style="margin-bottom:0">No payments recorded yet.</p>
      <?php endif; ?>
    </article>
  </div>
</div>

<?php page_end();
