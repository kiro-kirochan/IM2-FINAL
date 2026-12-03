<?php
require_once __DIR__ . '/../includes/layout.php';

$rows = q_all("SELECT r.*,
    (SELECT COUNT(*) FROM delivery d WHERE d.rider_id = r.rider_id) AS total_deliveries,
    (SELECT COUNT(*) FROM delivery d WHERE d.rider_id = r.rider_id AND d.delivery_status = 'Dispatched') AS active_now,
    (SELECT COUNT(*) FROM delivery d WHERE d.rider_id = r.rider_id AND d.delivery_status = 'Delivered') AS completed
  FROM riders r ORDER BY r.rider_name");

page_start('Delivery Riders', 'riders', [
    'sub' => count($rows) . ' rider(s) configured for delivery dispatch',
    'actions' => head_link('riders/add.php', '+ Add Rider'),
]); ?>

<article class="table-card">
  <div class="overflow-auto">
    <table>
      <thead>
        <tr>
          <th>Rider</th>
          <th>Vehicle</th>
          <th>Contact</th>
          <th class="num">Active now</th>
          <th class="num">Completed</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
          $active = (int)$r['active_now'];
          $total  = (int)$r['total_deliveries']; ?>
        <tr>
          <td><b><?= e($r['rider_name']) ?></b></td>
          <td><?= e($r['vehicle']) ?></td>
          <td><?= e($r['rider_contact_number']) ?></td>
          <td class="num"><?= $active > 0 ? '<span class="badge b-info">' . $active . ' out</span>' : '<span class="muted">—</span>' ?></td>
          <td class="num"><?= (int)$r['completed'] ?></td>
          <td class="num">
            <div class="row-actions" style="justify-content:flex-end">
              <a role="button" class="secondary outline btn-xs" href="<?= e(url('riders/edit.php?rider_id=' . $r['rider_id'])) ?>">Edit</a>
              <?php if ($total === 0): ?>
                <?= action_form('actions/delete.php', ['entity' => 'riders', 'id' => $r['rider_id'], 'return' => 'riders/'], 'Delete', 'outline btn-danger-outline btn-xs', 'Delete rider ' . $r['rider_name'] . '?') ?>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="6" class="empty">No riders configured yet. Add a rider before dispatching delivery orders.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>
<p class="muted small" style="margin-top:0.75rem">Riders with past or active deliveries cannot be deleted so historical delivery records remain intact.</p>
<?php page_end();
