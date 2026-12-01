<?php
require_once __DIR__ . '/../includes/layout.php';

$counts = q_one("SELECT
    SUM(is_registered = 1) AS reg_count,
    SUM(is_registered = 0) AS onetime_count,
    COUNT(*)               AS total_count
  FROM customers");

$filters = [
    'registered' => ['Registered (' . (int)$counts['reg_count'] . ')',         'c.is_registered = 1'],
    'archive'    => ['One-time / Archive (' . (int)$counts['onetime_count'] . ')', 'c.is_registered = 0'],
    'all'        => ['All (' . (int)$counts['total_count'] . ')',               '1=1'],
];
$show = $_GET['show'] ?? 'registered';
if (!isset($filters[$show])) $show = 'registered';

$rows = q_all("SELECT c.*, z.barangay,
    (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.customer_id) AS orders_count,
    (SELECT COALESCE(SUM(v.balance), 0) FROM v_order_summary v WHERE v.customer_id = c.customer_id AND v.order_status <> 'Cancelled') AS owes
  FROM customers c LEFT JOIN delivery_zones z ON z.zone_id = c.zone_id
  WHERE {$filters[$show][1]}
  ORDER BY (c.customer_id = " . WALKIN_CUSTOMER_ID . ") DESC, c.full_name");

$subText = $show === 'archive'
    ? count($rows) . ' one-time / archived customer record(s)'
    : count($rows) . ' customer(s) shown';

page_start('Customers', 'customers', [
    'sub' => $subText,
    'actions' => head_link('customers/add.php', '+ Add Customer'),
]); ?>

<div class="toolbar">
  <input type="search" placeholder="Search name, phone, street, barangay…" data-filter="#custTable" autofocus>
  <div class="filter-pills" role="navigation" aria-label="Customer directory filter">
    <?php foreach ($filters as $k => [$label]): ?>
      <a class="<?= $show === $k ? 'on' : '' ?>" href="<?= e(url('customers/?show=' . $k)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<article class="table-card has-row-menu">
  <div class="overflow-auto">
    <table id="custTable">
      <thead>
        <tr>
          <th>Name</th>
          <th>Contact</th>
          <th>Address</th>
          <th class="num">Orders</th>
          <th class="num">Balance due</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $c):
          $builtIn = is_walkin_customer((int)$c['customer_id']);
          $isReg   = !empty($c['is_registered']); ?>
        <tr data-search="<?= e(strtolower($c['full_name'] . ' ' . $c['contact_number'] . ' ' . $c['street'] . ' ' . $c['barangay'])) ?>">
          <td>
            <a class="row-primary-link" href="<?= e(url('customers/view.php?customer_id=' . $c['customer_id'])) ?>"><?= e($c['full_name']) ?></a>
            <?php if ($builtIn): ?>
              <span class="badge">Built-in</span>
            <?php elseif (!$isReg): ?>
              <span class="badge b-warn">One-time</span>
            <?php endif; ?>
          </td>
          <td><?= e($c['contact_number'] ?: '—') ?></td>
          <td><?= $c['street'] ? e($c['street']) . ', Brgy. ' . e($c['barangay']) : '<span class="muted">—</span>' ?></td>
          <td class="num"><?= (int)$c['orders_count'] ?></td>
          <td class="num"><?= $c['owes'] > 0 ? '<span class="badge b-bad">' . peso($c['owes']) . '</span>' : '<span class="muted">—</span>' ?></td>
          <td class="num">
            <div class="row-actions" style="justify-content:flex-end">
              <?php if (!$isReg && !$builtIn): ?>
                <?= action_form('actions/delete.php', ['entity' => 'register_customer', 'id' => $c['customer_id'], 'return' => 'customers/?show=' . $show], 'Register', 'btn-xs') ?>
              <?php endif; ?>
              <a role="button" class="secondary outline btn-xs" href="<?= e(url('customers/view.php?customer_id=' . $c['customer_id'])) ?>">View</a>
              <?php if (!$builtIn): ?>
                <details class="dropdown row-menu">
                  <summary aria-label="More actions for <?= e($c['full_name']) ?>">⋯</summary>
                  <ul>
                    <li><a href="<?= e(url('customers/edit.php?customer_id=' . $c['customer_id'])) ?>">Edit customer</a></li>
                    <?php if ($isReg): ?>
                      <li>
                        <?= menu_action_form('actions/delete.php', ['entity' => 'archive_customer', 'id' => $c['customer_id'], 'return' => 'customers/?show=' . $show], 'Move to Archive', 'dropdown-danger',
                            'Move ' . $c['full_name'] . ' out of the active directory to One-time / Archive?') ?>
                      </li>
                    <?php endif; ?>
                    <?php if ((int)$c['orders_count'] === 0): ?>
                      <li class="menu-sep" role="separator"></li>
                      <li>
                        <?= menu_action_form('actions/delete.php', ['entity' => 'customers', 'id' => $c['customer_id'], 'return' => 'customers/?show=' . $show], 'Delete record', 'dropdown-danger',
                            'Permanently delete ' . $c['full_name'] . '?') ?>
                      </li>
                    <?php endif; ?>
                  </ul>
                </details>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="6" class="empty">No customer records in this view.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>
<?php page_end();
