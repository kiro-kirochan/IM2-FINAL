<?php
require_once __DIR__ . '/../includes/layout.php';

$allRiders = riders();
$ready = q_all("SELECT v.* FROM v_order_summary v
                WHERE v.order_type = 'Delivery'
                  AND v.order_status IN ('Received','Preparing','To be Delivered','Delivery Unsuccessful')
                ORDER BY v.queue_date, v.queue_no");
$onRoad = q_all("SELECT d.*, r.rider_name, r.vehicle, r.rider_contact_number,
                        v.queue_no, v.order_date, v.customer_id, v.customer_name, v.contact_number, v.street, v.barangay, v.balance, v.order_total
                 FROM delivery d
                 JOIN riders r          ON r.rider_id = d.rider_id
                 JOIN v_order_summary v ON v.order_no = d.order_no
                 WHERE d.delivery_status = 'Dispatched' ORDER BY v.order_date");
$history = q_all("SELECT d.*, r.rider_name, r.vehicle,
                         v.queue_no, v.order_date, v.customer_id, v.customer_name, v.street, v.barangay, v.order_total
                  FROM delivery d
                  JOIN riders r          ON r.rider_id = d.rider_id
                  JOIN v_order_summary v ON v.order_no = d.order_no
                  WHERE d.delivery_status <> 'Dispatched' ORDER BY d.delivery_id DESC LIMIT 15");

page_start('Delivery Board', 'deliveries', [
    'sub' => count($onRoad) . ' out for delivery · ' . count($ready) . ' waiting to be dispatched',
    'actions' => head_link('riders/', 'Manage riders', 'secondary outline btn-sm'),
]); ?>

<article>
  <header>
    <h2>Out for delivery</h2>
    <span class="badge b-info"><?= count($onRoad) ?> active</span>
  </header>
  <?php if ($onRoad): ?>
    <div class="delivery-grid">
      <?php foreach ($onRoad as $d): ?>
        <article class="delivery-card">
          <h3>
            <span class="ticket ticket-lg">#<?= (int)$d['queue_no'] ?></span>
            <a class="row-primary-link" href="<?= e(url('orders/view.php?order_no=' . $d['order_no'])) ?>"><?= e($d['customer_name']) ?></a>
          </h3>
          <p class="muted">
            <?= e($d['street']) ?>, Brgy. <?= e($d['barangay']) ?><br>
            <?= e($d['contact_number']) ?> · <a class="row-subtle-link" href="<?= e(url('orders/view.php?order_no=' . $d['order_no'])) ?>"><?= e(order_label($d['order_no'])) ?></a>
          </p>
          <p class="rider-tag">
            <b>Rider:</b> <?= e($d['rider_name']) ?> <span class="muted">· <?= e($d['vehicle']) ?> · <?= e($d['rider_contact_number']) ?></span>
          </p>
          <?php if ($d['balance'] > 0): ?>
            <p>Collect on arrival: <span class="cod-amount"><?= peso($d['balance']) ?></span></p>
          <?php else: ?>
            <p><span class="badge b-ok">Already paid</span></p>
          <?php endif; ?>
          <div class="row-actions" style="margin-top:0.65rem">
            <?= action_form('deliveries/update.php', ['delivery_id' => $d['delivery_id'], 'result' => 'Delivered'], 'Mark delivered', 'btn-xs', 'Mark ' . $d['customer_name'] . "'s order as delivered?") ?>
            <?php if ($d['balance'] > 0): ?>
              <a role="button" class="secondary outline btn-xs" href="<?= e(url('orders/pay.php?order_no=' . $d['order_no'])) ?>">Collect</a>
            <?php endif; ?>
            <a role="button" class="secondary outline btn-xs" href="<?= e(url('orders/view.php?order_no=' . $d['order_no'])) ?>">Slip</a>
            <?= action_form('deliveries/update.php', ['delivery_id' => $d['delivery_id'], 'result' => 'Failed'], 'Failed', 'outline btn-danger-outline btn-xs', 'Mark this delivery as unsuccessful?') ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <p class="muted" style="margin-bottom:0">No orders are out for delivery right now.</p>
  <?php endif; ?>
</article>

<article class="table-card">
  <header>
    <h2>Waiting to be dispatched</h2>
    <span class="badge"><?= count($ready) ?></span>
  </header>
  <?php if (!$allRiders && $ready): ?>
    <div style="padding:0.75rem 1.25rem 0">
      <div class="callout callout-warn" style="margin-bottom:0">
        No delivery riders are configured yet. <a href="<?= e(url('riders/add.php')) ?>">Add a rider</a> before dispatching orders.
      </div>
    </div>
  <?php endif; ?>
  <div class="overflow-auto">
    <table>
      <thead>
        <tr>
          <th>Queue</th>
          <th>Customer &amp; address</th>
          <th>Status</th>
          <th class="num">Payment</th>
          <th class="num">Assign rider &amp; dispatch</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($ready as $o): ?>
        <tr>
          <td style="white-space:nowrap">
            <span class="ticket ticket-lg">#<?= (int)$o['queue_no'] ?></span><br>
            <span class="muted small"><?= e(fdate($o['queue_date'])) ?></span>
          </td>
          <td>
            <a class="row-primary-link" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>"><?= e($o['customer_name']) ?></a>
            <span class="muted small" style="white-space:nowrap">· <?= e(order_label($o['order_no'])) ?></span><br>
            <span class="small muted"><?= e($o['street']) ?>, Brgy. <?= e($o['barangay']) ?></span>
          </td>
          <td><?= status_badge($o['order_status']) ?></td>
          <td class="num"><?= pay_badge($o['payment_status'], $o['balance']) ?></td>
          <td class="num">
            <div class="row-actions" style="justify-content:flex-end">
              <?php if ($allRiders): ?>
                <form method="post" action="<?= e(url('deliveries/dispatch.php')) ?>" class="dispatch-inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="order_no" value="<?= (int)$o['order_no'] ?>">
                  <select name="rider_id" class="select-xs" aria-label="Assign rider for <?= e(order_label($o['order_no'])) ?>">
                    <?php foreach ($allRiders as $r): ?>
                      <option value="<?= (int)$r['rider_id'] ?>" <?= (int)($o['rider_id'] ?? 0) === (int)$r['rider_id'] ? 'selected' : '' ?>>
                        <?= e($r['rider_name']) ?> (<?= e($r['vehicle']) ?>)
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="btn-xs"><?= $o['order_status'] === 'Delivery Unsuccessful' ? 'Re-dispatch' : 'Send out' ?></button>
                </form>
              <?php endif; ?>
              <a role="button" class="secondary outline btn-xs" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>">Slip</a>
            </div>
          </td>
        </tr>
      <?php endforeach; if (!$ready): ?>
        <tr><td colspan="5" class="empty">No delivery orders are waiting to be dispatched.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>

<article class="table-card">
  <header><h2>Completed &amp; failed deliveries</h2></header>
  <div class="overflow-auto">
    <table>
      <thead>
        <tr>
          <th>Customer &amp; order</th>
          <th>Address</th>
          <th>Rider</th>
          <th>Order date</th>
          <th class="num">Order total</th>
          <th>Result</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr>
          <td>
            <span class="ticket">#<?= (int)$h['queue_no'] ?></span>
            <a class="row-primary-link" href="<?= e(url('orders/view.php?order_no=' . $h['order_no'])) ?>" style="margin-left:0.2rem"><?= e(order_label($h['order_no'])) ?></a>
            <span class="muted small">·</span>
            <a class="row-subtle-link" href="<?= e(url('customers/view.php?customer_id=' . $h['customer_id'])) ?>"><?= e($h['customer_name']) ?></a>
          </td>
          <td class="small"><?= e($h['street']) ?>, Brgy. <?= e($h['barangay']) ?></td>
          <td class="small">
            <b><?= e($h['rider_name']) ?></b><br>
            <span class="muted"><?= e($h['vehicle']) ?></span>
          </td>
          <td class="small"><?= e(fdatetime($h['order_date'])) ?></td>
          <td class="num"><?= peso($h['order_total']) ?></td>
          <td><?= $h['delivery_status'] === 'Delivered' ? '<span class="badge b-ok">Delivered</span>' : '<span class="badge b-bad">Failed</span>' ?></td>
        </tr>
      <?php endforeach; if (!$history): ?>
        <tr><td colspan="6" class="empty">No completed deliveries yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>
<?php page_end();
