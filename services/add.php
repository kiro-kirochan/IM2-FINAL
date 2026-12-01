<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/service_form.php';

$v = ['service_code' => '', 'service_name' => '', 'container_type' => 'Slim', 'service_type' => 'Refill Only', 'unit_price' => ''];
$err = [];

if (is_post()) {
    $v = $_POST;
    [$clean, $err] = service_validate($v, true);
    if (!$err) {
        try {
            q('INSERT INTO services (service_code, service_name, container_type, service_type, unit_price)
               VALUES (:service_code, :service_name, :container_type, :service_type, :unit_price)', $clean);
            flash('ok', $clean['service_name'] . ' added.');
            redirect('services/');
        } catch (PDOException $e) {
            flash('error', db_message($e));
        }
    }
}

page_start('Add Service', 'services', [
    'actions' => head_link('services/', '← All services', 'secondary outline btn-sm'),
]); ?>
<article class="card-medium">
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <?php render_service_fields($v, $err, true); ?>
    <div class="form-actions">
      <button type="submit">Save service</button>
      <a role="button" class="secondary outline" href="<?= e(url('services/')) ?>">Cancel</a>
    </div>
  </form>
</article>
<?php page_end();
