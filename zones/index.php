<?php
require_once __DIR__ . '/../includes/layout.php';

$rows = q_all('SELECT z.*, (SELECT COUNT(*) FROM customers c WHERE c.zone_id = z.zone_id) AS customers
               FROM delivery_zones z ORDER BY z.barangay');
page_start('Barangay Fees', 'zones', [
    'sub' => 'Flat delivery fee schedule per barangay',
    'actions' => head_link('zones/add.php', '+ Add Barangay'),
]); ?>

<article class="table-card">
  <div class="overflow-auto">
    <table>
      <thead>
        <tr>
          <th>Barangay</th>
          <th class="num">Delivery fee</th>
          <th class="num">Customers</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $z): ?>
        <tr>
          <td><b><?= e($z['barangay']) ?></b></td>
          <td class="num"><?= peso($z['delivery_fee']) ?></td>
          <td class="num"><?= (int)$z['customers'] ?></td>
          <td class="num">
            <div class="row-actions" style="justify-content:flex-end">
              <a role="button" class="secondary outline btn-xs" href="<?= e(url('zones/edit.php?zone_id=' . $z['zone_id'])) ?>">Edit</a>
              <?php if ((int)$z['customers'] === 0): ?>
                <?= action_form('actions/delete.php', ['entity' => 'zones', 'id' => $z['zone_id'], 'return' => 'zones/'], 'Delete', 'outline btn-danger-outline btn-xs', 'Delete Brgy. ' . $z['barangay'] . '?') ?>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="4" class="empty">No barangays configured yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>
<p class="muted small" style="margin-top:0.75rem">Changing a barangay fee only affects <b>new</b> orders; existing orders retain <code>delivery_fee_charged</code>.</p>
<?php page_end();
