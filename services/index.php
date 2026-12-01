<?php
require_once __DIR__ . '/../includes/layout.php';

$rows = q_all('SELECT s.*, (SELECT COALESCE(SUM(oq.qty), 0) FROM order_quantity oq WHERE oq.service_code = s.service_code) AS sold
               FROM services s ORDER BY s.service_type, s.service_name');

page_start('Services & Prices', 'services', [
    'sub' => 'Refills and container services. Price updates never alter historical orders.',
    'actions' => head_link('services/add.php', '+ Add Service'),
]); ?>

<article class="table-card has-row-menu">
  <div class="overflow-auto">
    <table>
      <thead>
        <tr>
          <th>Code</th>
          <th>Service name</th>
          <th>Container</th>
          <th>Service type</th>
          <th class="num">Unit price</th>
          <th class="num">Units ordered</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $s): ?>
        <tr>
          <td><span class="ticket"><?= e($s['service_code']) ?></span></td>
          <td><b><?= e($s['service_name']) ?></b></td>
          <td><?= e($s['container_type']) ?></td>
          <td><?= e($s['service_type']) ?></td>
          <td class="num"><b><?= peso($s['unit_price']) ?></b></td>
          <td class="num"><?= (int)$s['sold'] ?></td>
          <td class="num">
            <div class="row-actions" style="justify-content:flex-end">
              <a role="button" class="secondary outline btn-xs" href="<?= e(url('services/edit.php?code=' . urlencode($s['service_code']))) ?>">Edit</a>
              <?php if ((int)$s['sold'] === 0): ?>
                <?= action_form('actions/delete.php', ['entity' => 'services', 'id' => $s['service_code'], 'return' => 'services/'], 'Delete', 'outline btn-danger-outline btn-xs',
                    'Delete ' . $s['service_name'] . '?') ?>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="7" class="empty">No services configured.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</article>
<p class="muted small" style="margin-top:0.75rem">Services that have already been ordered are kept permanently so historical receipts remain intact.</p>
<?php page_end();
