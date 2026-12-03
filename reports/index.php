<?php
require_once __DIR__ . '/../includes/layout.php';

$tabs = [
    'daily'    => 'Daily sales',
    'services' => 'Service sales',
    'unpaid'   => 'Unpaid balances',
    'zones'    => 'Deliveries by barangay',
    'riders'   => 'Deliveries by rider',
];
$r = $_GET['r'] ?? 'daily';
if (!isset($tabs[$r])) $r = 'daily';
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-30 days'));
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');

page_start('Reports', 'reports', [
    'sub' => 'Live figures computed directly from the normalized database',
    'actions' => '<button type="button" class="secondary outline btn-sm no-print" data-print>Print report</button>',
]); ?>

<div class="toolbar no-print">
  <div class="filter-pills" role="navigation" aria-label="Report type">
    <?php foreach ($tabs as $k => $label): ?>
      <a class="<?= $r === $k ? 'on' : '' ?>" href="?r=<?= e($k) ?>&from=<?= e($from) ?>&to=<?= e($to) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($r !== 'unpaid'): ?>
    <form method="get" class="row-actions" style="margin-bottom:0">
      <input type="hidden" name="r" value="<?= e($r) ?>">
      <input type="date" name="from" value="<?= e($from) ?>" style="width:auto;margin-bottom:0;font-size:0.8125rem;padding-top:0.25rem;padding-bottom:0.25rem">
      <span class="muted small">to</span>
      <input type="date" name="to" value="<?= e($to) ?>" style="width:auto;margin-bottom:0;font-size:0.8125rem;padding-top:0.25rem;padding-bottom:0.25rem">
      <button type="submit" class="secondary outline btn-sm">Apply</button>
    </form>
  <?php endif; ?>
</div>

<?php if ($r === 'daily'):
    $rows = q_all('SELECT * FROM v_daily_sales WHERE sales_date BETWEEN ? AND ? ORDER BY sales_date DESC', [$from, $to]);
    $sum  = array_sum(array_column($rows, 'total_collected')); ?>
  <article class="table-card">
    <header>
      <h2>Collections per day</h2>
      <span class="badge b-ok"><?= peso($sum) ?> total</span>
    </header>
    <div class="overflow-auto">
      <table>
        <thead>
          <tr>
            <th>Date</th>
            <th class="num">Payments recorded</th>
            <th class="num">Total collected</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $d): ?>
          <tr>
            <td><b><?= e(fdate($d['sales_date'])) ?></b></td>
            <td class="num"><?= (int)$d['payments_count'] ?></td>
            <td class="num"><b><?= peso($d['total_collected']) ?></b></td>
          </tr>
        <?php endforeach; if (!$rows): ?>
          <tr><td colspan="3" class="empty">No payments recorded in this period.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php elseif ($r === 'services'):
    $rows = q_all("SELECT s.service_code, s.service_name, s.container_type, s.service_type,
                          SUM(oq.qty) AS units, SUM(oq.qty * oq.unit_price_charged) AS amount
                   FROM order_quantity oq
                   JOIN services s ON s.service_code = oq.service_code
                   JOIN orders o   ON o.order_no = oq.order_no
                   WHERE o.order_status <> 'Cancelled' AND DATE(o.order_date) BETWEEN ? AND ?
                   GROUP BY s.service_code, s.service_name, s.container_type, s.service_type
                   ORDER BY amount DESC", [$from, $to]); ?>
  <article class="table-card">
    <header><h2>Units &amp; sales per service</h2></header>
    <div class="overflow-auto">
      <table>
        <thead>
          <tr>
            <th>Code</th>
            <th>Service</th>
            <th>Container / Type</th>
            <th class="num">Units sold</th>
            <th class="num">Sales (ordered)</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $s): ?>
          <tr>
            <td><span class="ticket"><?= e($s['service_code']) ?></span></td>
            <td><b><?= e($s['service_name']) ?></b></td>
            <td class="muted small"><?= e($s['container_type']) ?> · <?= e($s['service_type']) ?></td>
            <td class="num"><?= (int)$s['units'] ?></td>
            <td class="num"><b><?= peso($s['amount']) ?></b></td>
          </tr>
        <?php endforeach; if (!$rows): ?>
          <tr><td colspan="5" class="empty">No orders in this period.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php elseif ($r === 'unpaid'):
    $rows = q_all("SELECT * FROM v_order_summary WHERE balance > 0 AND order_status <> 'Cancelled' ORDER BY balance DESC");
    $sum  = array_sum(array_column($rows, 'balance')); ?>
  <article class="table-card">
    <header>
      <h2>Orders with unpaid balances</h2>
      <span class="badge b-bad"><?= peso($sum) ?> outstanding</span>
    </header>
    <div class="overflow-auto">
      <table>
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer</th>
            <th>Contact</th>
            <th class="num">Total</th>
            <th class="num">Paid</th>
            <th class="num">Balance</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $o): ?>
          <tr>
            <td>
              <span class="ticket">#<?= (int)$o['queue_no'] ?></span>
              <a class="row-primary-link" href="<?= e(url('orders/view.php?order_no=' . $o['order_no'])) ?>" style="margin-left:0.2rem"><?= e(order_label($o['order_no'])) ?></a><br>
              <span class="muted small"><?= e(fdate($o['order_date'])) ?></span>
            </td>
            <td><a class="row-subtle-link" href="<?= e(url('customers/view.php?customer_id=' . $o['customer_id'])) ?>"><?= e($o['customer_name']) ?></a></td>
            <td><?= e($o['contact_number'] ?: '—') ?></td>
            <td class="num"><?= peso($o['order_total']) ?></td>
            <td class="num"><?= peso($o['total_paid']) ?></td>
            <td class="num"><b><?= peso($o['balance']) ?></b></td>
            <td class="num"><a role="button" class="btn-xs no-print" href="<?= e(url('orders/pay.php?order_no=' . $o['order_no'])) ?>">Pay</a></td>
          </tr>
        <?php endforeach; if (!$rows): ?>
          <tr><td colspan="7" class="empty">All active orders are settled in full.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php elseif ($r === 'zones'):
    $rows = q_all("SELECT z.barangay, z.delivery_fee,
                          COUNT(o.order_no) AS delivery_orders,
                          COALESCE(SUM(d.delivery_status = 'Delivered'), 0) AS ok,
                          COALESCE(SUM(d.delivery_status = 'Failed'), 0) AS failed,
                          COALESCE(SUM(d.delivery_status = 'Dispatched'), 0) AS out_now,
                          COALESCE(SUM(o.delivery_fee_charged), 0) AS fee_total
                   FROM delivery_zones z
                   LEFT JOIN customers c ON c.zone_id = z.zone_id
                   LEFT JOIN orders o    ON o.customer_id = c.customer_id
                                        AND o.order_type = 'Delivery'
                                        AND o.order_status <> 'Cancelled'
                                        AND DATE(o.order_date) BETWEEN ? AND ?
                   LEFT JOIN delivery d  ON d.order_no = o.order_no
                   GROUP BY z.zone_id, z.barangay, z.delivery_fee
                   ORDER BY delivery_orders DESC, z.barangay", [$from, $to]); ?>
  <article class="table-card">
    <header><h2>Deliveries &amp; fees by barangay</h2></header>
    <div class="overflow-auto">
      <table>
        <thead>
          <tr>
            <th>Barangay</th>
            <th class="num">Current fee</th>
            <th class="num">Delivery orders</th>
            <th class="num">Delivered</th>
            <th class="num">Failed</th>
            <th class="num">Out now</th>
            <th class="num">Fees charged</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $x): ?>
          <tr>
            <td><b><?= e($x['barangay']) ?></b></td>
            <td class="num"><?= peso($x['delivery_fee']) ?></td>
            <td class="num"><?= (int)$x['delivery_orders'] ?></td>
            <td class="num"><?= (int)$x['ok'] ?></td>
            <td class="num"><?= (int)$x['failed'] ?></td>
            <td class="num"><?= (int)$x['out_now'] ?></td>
            <td class="num"><b><?= peso($x['fee_total']) ?></b></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php else:
    $rows = q_all("SELECT r.rider_name, r.vehicle, r.rider_contact_number,
                          COUNT(o.order_no) AS dispatches,
                          COALESCE(SUM(d.delivery_status = 'Delivered'), 0) AS ok,
                          COALESCE(SUM(d.delivery_status = 'Failed'), 0) AS failed,
                          COALESCE(SUM(d.delivery_status = 'Dispatched'), 0) AS out_now
                   FROM riders r
                   LEFT JOIN delivery d ON d.rider_id = r.rider_id
                   LEFT JOIN orders o   ON o.order_no = d.order_no
                                       AND o.order_status <> 'Cancelled'
                                       AND DATE(o.order_date) BETWEEN ? AND ?
                   GROUP BY r.rider_id, r.rider_name, r.vehicle, r.rider_contact_number
                   ORDER BY dispatches DESC, r.rider_name", [$from, $to]); ?>
  <article class="table-card">
    <header><h2>Deliveries by rider</h2></header>
    <div class="overflow-auto">
      <table>
        <thead>
          <tr>
            <th>Rider</th>
            <th>Vehicle</th>
            <th>Contact</th>
            <th class="num">Dispatches</th>
            <th class="num">Delivered</th>
            <th class="num">Failed</th>
            <th class="num">Out now</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $x): ?>
          <tr>
            <td><b><?= e($x['rider_name']) ?></b></td>
            <td><?= e($x['vehicle']) ?></td>
            <td><?= e($x['rider_contact_number']) ?></td>
            <td class="num"><?= (int)$x['dispatches'] ?></td>
            <td class="num"><?= (int)$x['ok'] ?></td>
            <td class="num"><?= (int)$x['failed'] ?></td>
            <td class="num"><?= (int)$x['out_now'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>
<?php endif; ?>
<?php page_end();
