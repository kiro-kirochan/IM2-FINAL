<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/service_form.php';

$code = trim($_GET['code'] ?? $_POST['service_code'] ?? '');
$s = q_one('SELECT * FROM services WHERE service_code = ?', [$code]);
if (!$s) { flash('error', 'Service not found.'); redirect('services/'); }

$v = $s;
$err = [];

if (is_post()) {
    $v = $_POST + ['service_code' => $s['service_code']];
    [$clean, $err] = service_validate($v, false);
    if (!$err) {
        try {
            q('UPDATE services SET service_name = :service_name, container_type = :container_type,
               service_type = :service_type, unit_price = :unit_price WHERE service_code = :code', [
                'service_name'   => $clean['service_name'],
                'container_type' => $clean['container_type'],
                'service_type'   => $clean['service_type'],
                'unit_price'     => $clean['unit_price'],
                'code'           => $s['service_code'],
            ]);
            flash('ok', 'Service updated.');
            redirect('services/');
        } catch (PDOException $e) {
            flash('error', db_message($e));
        }
    }
}

page_start('Edit Service', 'services', [
    'sub' => $s['service_code'] . ' · ' . $s['service_name'],
    'actions' => head_link('services/', '← All services', 'secondary outline btn-sm'),
]); ?>
<article class="card-medium">
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <?php render_service_fields($v, $err, false); ?>
    <div class="callout">
      Updating the unit price only affects <b>new</b> orders — past orders keep the <code>unit_price_charged</code> snapshotted at checkout.
    </div>
    <div class="form-actions">
      <button type="submit">Save changes</button>
      <a role="button" class="secondary outline" href="<?= e(url('services/')) ?>">Cancel</a>
    </div>
  </form>
</article>
<?php page_end();
